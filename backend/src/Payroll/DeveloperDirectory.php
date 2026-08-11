<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Record\Developer;

use function is_string;

use Normalizer;

/**
 * The roster, and the single place that decides whether a string names a person
 * on it.
 *
 * The tracker knows people by display name and git knows them by login, so both
 * lookups live here. Stating the matching rules twice is how `ё` gets folded in
 * one lookup and forgotten in the other, and a developer then loses either their
 * tasks or their activity depending on which copy was fixed.
 */
final readonly class DeveloperDirectory
{
    /** @var array<string, Developer> */
    private array $byName;

    /** @var array<string, Developer> */
    private array $byLogin;

    /**
     * @param list<Developer> $developers
     */
    public function __construct(private array $developers)
    {
        $byName = [];
        $byLogin = [];

        foreach ($developers as $developer) {
            $byName[self::normaliseName($developer->name)] = $developer;
            $byLogin[self::normaliseLogin($developer->login)] = $developer;
        }

        $this->byName = $byName;
        $this->byLogin = $byLogin;
    }

    /**
     * @return list<Developer>
     */
    public function all(): array
    {
        return $this->developers;
    }

    public function findByTrackerName(?string $name): ?Developer
    {
        if (null === $name) {
            return null;
        }

        return $this->byName[self::normaliseName($name)] ?? null;
    }

    public function findByGitLogin(?string $login): ?Developer
    {
        if (null === $login) {
            return null;
        }

        return $this->byLogin[self::normaliseLogin($login)] ?? null;
    }

    /**
     * Roster names in normalised form, for reporting near-misses.
     *
     * @return list<string>
     */
    public function normalisedNames(): array
    {
        return array_keys($this->byName);
    }

    /**
     * @return list<string>
     */
    public function normalisedLogins(): array
    {
        return array_keys($this->byLogin);
    }

    /**
     * Folds away the differences a human would not consider differences:
     * surrounding and repeated whitespace, invisible spacing characters that
     * survive a copy-paste out of a spreadsheet, letter case, and `ё` against
     * `е` — which Russian keyboards treat as interchangeable and trackers do not.
     */
    public static function normaliseName(string $name): string
    {
        $cleaned = strtr($name, [
            "\u{00A0}" => ' ',  // no-break space
            "\u{202F}" => ' ',  // narrow no-break space
            "\u{2007}" => ' ',  // figure space
            "\u{200B}" => '',   // zero-width space
            "\u{FEFF}" => '',   // zero-width no-break space
        ]);

        $collapsed = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;

        // Composed form first: "й" written as и + U+0306 is the same letter to a
        // reader and a different string to PHP, and the mismatch costs a payment.
        $composed = Normalizer::normalize($collapsed, Normalizer::FORM_C);
        $folded = is_string($composed) ? $composed : $collapsed;

        return strtr(mb_strtolower(trim($folded)), ['ё' => 'е']);
    }

    /**
     * Logins carry no spaces or diacritics worth folding; case is the one thing
     * git and a tracker export routinely disagree about.
     */
    public static function normaliseLogin(string $login): string
    {
        return mb_strtolower(trim($login));
    }
}
