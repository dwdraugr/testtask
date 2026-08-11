<?php

declare(strict_types=1);

namespace App\Json;

use function array_key_exists;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

use function is_float;
use function is_int;
use function is_string;
use function sprintf;

/**
 * Typed accessors over one decoded record.
 *
 * Every getter either returns the declared type or throws, so a hydrated model
 * can never hold a field the source did not actually provide in the right
 * shape. Field names are read leniently — trimmed strings, numeric strings
 * accepted as numbers — because a tracker export writing `"5"` instead of `5`
 * is a formatting quirk, not a reason to withhold someone's pay.
 */
final readonly class RecordReader
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(private array $data)
    {
    }

    /**
     * Best-effort identifier for error reporting, taken from the first key that
     * holds a usable scalar. Used to name a record that failed to hydrate.
     */
    public function identify(string ...$keys): string
    {
        foreach ($keys as $key) {
            $value = $this->data[$key] ?? null;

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
    public function requiredString(string $key): string
    {
        $value = $this->optionalString($key);

        if (null === $value) {
            throw new MalformedRecordException(sprintf('field "%s" is required and must be a non-empty string', $key));
        }

        return $value;
    }

    /**
     * Returns null when the field is absent, null, or an empty/blank string.
     *
     * @throws MalformedRecordException when present but not a string
     */
    public function optionalString(string $key): ?string
    {
        if (!array_key_exists($key, $this->data)) {
            return null;
        }

        $value = $this->data[$key];

        if (null === $value) {
            return null;
        }

        if (!is_string($value)) {
            throw new MalformedRecordException(sprintf('field "%s" must be a string, %s given', $key, get_debug_type($value)));
        }

        $trimmed = trim($value);

        return '' === $trimmed ? null : $trimmed;
    }

    /**
     * Returns null when the field is absent, null, or blank.
     *
     * @throws MalformedRecordException when present but not numeric
     */
    public function optionalFloat(string $key): ?float
    {
        if (!array_key_exists($key, $this->data)) {
            return null;
        }

        $value = $this->data[$key];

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

        throw new MalformedRecordException(sprintf('field "%s" must be a number, %s given', $key, get_debug_type($value)));
    }

    /**
     * Like optionalFloat, but collapses anything non-numeric to null instead of
     * rejecting the record.
     *
     * Used for the story-point estimate, where the spec says an unusable value
     * is imputed from the type's median. Losing the whole task over a garbled
     * estimate would withhold pay for work that was demonstrably done; losing
     * only the estimate costs nothing, because there is a rule for that case.
     *
     * Fields where a bad number really is a defect — a salary, say — use the
     * strict accessors above.
     */
    public function numericOrNull(string $key): ?float
    {
        try {
            return $this->optionalFloat($key);
        } catch (MalformedRecordException) {
            return null;
        }
    }

    /**
     * @throws MalformedRecordException
     */
    public function requiredFloat(string $key): float
    {
        $value = $this->optionalFloat($key);

        if (null === $value) {
            throw new MalformedRecordException(sprintf('field "%s" is required and must be a number', $key));
        }

        return $value;
    }

    /**
     * Parses a timestamp and normalises it to UTC, so that an offset written in
     * the source cannot move a record across a period boundary later on.
     *
     * @throws MalformedRecordException when present but unparseable
     */
    public function optionalTimestamp(string $key): ?DateTimeImmutable
    {
        $raw = $this->optionalString($key);

        if (null === $raw) {
            return null;
        }

        try {
            $parsed = new DateTimeImmutable($raw);
        } catch (Exception $e) {
            throw new MalformedRecordException(sprintf('field "%s" is not a valid timestamp: "%s"', $key, $raw), previous: $e);
        }

        return $parsed->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * @throws MalformedRecordException
     */
    public function requiredTimestamp(string $key): DateTimeImmutable
    {
        $value = $this->optionalTimestamp($key);

        if (null === $value) {
            throw new MalformedRecordException(sprintf('field "%s" is required and must be a timestamp', $key));
        }

        return $value;
    }
}
