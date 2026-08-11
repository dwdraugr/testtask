<?php

declare(strict_types=1);

namespace App\Reader;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

use function in_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function sprintf;
use function strlen;

/**
 * Typed accessors over one decoded record.
 *
 * Every getter either returns the declared type or throws, so a hydrated model
 * can never hold a field the source did not actually provide in the right
 * shape. Values are read leniently — trimmed strings, numeric strings accepted
 * as numbers — because a tracker export writing `"5"` instead of `5` is a
 * formatting quirk, not a reason to withhold someone's pay.
 *
 * Field names come from a FieldMap rather than being hard-coded, and every
 * accommodation the reader makes is announced through ReadObservations.
 */
final readonly class RecordReader
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        private array $data,
        private FieldMap $map,
        private ReadObservations $observations,
    ) {
    }

    /**
     * Records every key in this record that no field of ours consumes.
     *
     * Called once per record by the data source. This is the only thing that
     * notices an export using names we have never heard of, which otherwise
     * produces no error at all — just missing values that look like absent data.
     */
    public function scanUnrecognisedFields(): void
    {
        $known = $this->map->knownNames();

        foreach ($this->data as $name => $value) {
            if (!is_string($name) || in_array($name, $known, true)) {
                continue;
            }

            $this->observations->unrecognisedField($name, $this->describe($value));
        }
    }

    /**
     * Best-effort identifier for error reporting, taken from the first canonical
     * field that holds a usable scalar.
     */
    public function identify(string ...$canonicals): string
    {
        foreach ($canonicals as $canonical) {
            $name = $this->map->resolve($canonical, $this->data);

            if (null === $name) {
                continue;
            }

            $value = $this->data[$name];

            if (is_string($value) && '' !== trim($value)) {
                return trim($value);
            }

            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
        }

        return '(unidentified)';
    }

    /**
     * @throws MalformedRecordException
     */
    public function requiredString(string $canonical): string
    {
        $value = $this->optionalString($canonical);

        if (null === $value) {
            throw new MalformedRecordException(sprintf('field "%s" is required and must be a non-empty string', $canonical));
        }

        return $value;
    }

    /**
     * Returns null when the field is absent, null, or an empty/blank string.
     *
     * @throws MalformedRecordException when present but not a string
     */
    public function optionalString(string $canonical): ?string
    {
        $value = $this->read($canonical);

        if (null === $value) {
            return null;
        }

        if (!is_string($value)) {
            throw new MalformedRecordException(sprintf('field "%s" must be a string, %s given', $canonical, get_debug_type($value)));
        }

        $trimmed = trim($value);

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * Returns null when the field is absent, null, or blank.
     *
     * @throws MalformedRecordException when present but not numeric
     */
    public function optionalFloat(string $canonical): ?float
    {
        $value = $this->read($canonical);

        if (null === $value) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ('' === $trimmed) {
                return null;
            }

            if (is_numeric($trimmed)) {
                return (float) $trimmed;
            }
        }

        throw new MalformedRecordException(sprintf('field "%s" must be a number, %s given', $canonical, get_debug_type($value)));
    }

    /**
     * Like optionalFloat, but collapses anything non-numeric to null instead of
     * rejecting the record — and says so.
     *
     * Used for the story-point estimate, where the spec imputes a median for an
     * unusable value. Losing the whole task over a garbled estimate would
     * withhold pay for work that was demonstrably done; losing only the estimate
     * costs nothing, because there is a rule for that case. The observation is
     * what keeps that from being a silent decision.
     *
     * Fields where a bad number really is a defect — a salary — use the strict
     * accessors above.
     */
    public function numericOrNull(string $canonical, string $recordId): ?float
    {
        try {
            return $this->optionalFloat($canonical);
        } catch (MalformedRecordException $e) {
            $this->observations->coerced($canonical, $e->getMessage(), $recordId);

            return null;
        }
    }

    /**
     * @throws MalformedRecordException
     */
    public function requiredFloat(string $canonical): float
    {
        $value = $this->optionalFloat($canonical);

        if (null === $value) {
            throw new MalformedRecordException(sprintf('field "%s" is required and must be a number', $canonical));
        }

        return $value;
    }

    /**
     * Timestamps must start with an ISO-8601 calendar date. Anything else is
     * rejected rather than interpreted.
     *
     * PHP's parser is far more accommodating than is safe here. "01/07/2026" is
     * read in US order, so a European export silently lands in January.
     * "yesterday" and "now" parse relative to the moment the request runs, which
     * makes the payroll depend on when it was asked for. Both would produce a
     * confident wrong number; a rejected record produces a visible exclusion.
     */
    private const string ISO_DATE = '/^\d{4}-\d{2}-\d{2}([T ]|$)/';

    /**
     * Parses a timestamp and normalises it to UTC, so that an offset written in
     * the source cannot move a record across a period boundary later on.
     *
     * @throws MalformedRecordException when present but unparseable
     */
    public function optionalTimestamp(string $canonical): ?DateTimeImmutable
    {
        $raw = $this->optionalString($canonical);

        if (null === $raw) {
            return null;
        }

        if (1 !== preg_match(self::ISO_DATE, $raw)) {
            throw new MalformedRecordException(sprintf('field "%s" must be an ISO-8601 date, got "%s"', $canonical, $raw));
        }

        try {
            // The UTC argument matters for a timestamp written without an
            // offset: without it PHP anchors the string in the server's own
            // timezone, and the same file would then produce different payrolls
            // on different machines.
            $parsed = new DateTimeImmutable($raw, new DateTimeZone('UTC'));
        } catch (Exception $e) {
            throw new MalformedRecordException(sprintf('field "%s" is not a valid timestamp: "%s"', $canonical, $raw), previous: $e);
        }

        return $parsed->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * @throws MalformedRecordException
     */
    public function requiredTimestamp(string $canonical): DateTimeImmutable
    {
        $value = $this->optionalTimestamp($canonical);

        if (null === $value) {
            throw new MalformedRecordException(sprintf('field "%s" is required and must be a timestamp', $canonical));
        }

        return $value;
    }

    /**
     * Resolves a canonical field to its value, recording which name supplied it
     * and flagging the case where two accepted names disagree.
     */
    private function read(string $canonical): mixed
    {
        $name = $this->map->resolve($canonical, $this->data);

        if (null === $name) {
            return null;
        }

        $this->observations->aliasResolved($canonical, $name);

        $value = $this->data[$name];

        $this->reportDisagreement($canonical, $name, $value);

        return $value;
    }

    /**
     * A record carrying both `estimate` and `story_points` with the same value
     * is harmless duplication. Carrying them with different values means the
     * export is ambiguous, and picking one silently is a coin toss with
     * somebody's salary.
     */
    private function reportDisagreement(string $canonical, string $winner, mixed $winningValue): void
    {
        $disagreeing = [];

        foreach ($this->map->competingNames($canonical, $this->data) as $other) {
            if ($this->data[$other] !== $winningValue) {
                $disagreeing[] = $other;
            }
        }

        if ([] !== $disagreeing) {
            $this->observations->ambiguousField(
                $canonical,
                [$winner, ...$disagreeing],
                $this->identify('key', 'sha', 'name', 'login'),
            );
        }
    }

    private function describe(mixed $value): string
    {
        if (is_string($value)) {
            return strlen($value) > 40 ? substr($value, 0, 37).'...' : $value;
        }

        if (is_int($value) || is_float($value) || is_bool($value)) {
            return var_export($value, true);
        }

        return get_debug_type($value);
    }
}
