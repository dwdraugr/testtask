<?php

declare(strict_types=1);

namespace App\Fixtures;

use InvalidArgumentException;

use function sprintf;

/**
 * The six people in the generated dataset.
 *
 * Chosen to make the matching rules do work rather than to look plausible:
 *
 * - Пётр Ковалёв carries `ё`, which tracker exports and keyboards disagree about
 * - Ева Мержанова's surname contains the letters of "merge"
 * - Алексей Абботов's git login is literally `abbot`, which contains "bot"
 * - Динара Юсупова closes nothing and commits nothing all month
 *
 * The two middle entries are traps for the obvious implementation: a merge or
 * bot filter written with str_contains would quietly stop paying real people.
 * The last one checks that a developer with no activity still gets a row and a
 * salary rather than disappearing from the report.
 */
final class Roster
{
    public const string IVAN = 'Иван Петров';
    public const string MARIA = 'Мария Соколова';
    public const string PETR = 'Пётр Ковалёв';
    public const string EVA = 'Ева Мержанова';
    public const string ALEKSEY = 'Алексей Абботов';
    public const string DINARA = 'Динара Юсупова';

    /**
     * @return list<array{name: string, login: string, fixed: float}>
     */
    public static function all(): array
    {
        return [
            ['name' => self::IVAN, 'login' => 'ipetrov', 'fixed' => 4000.0],
            ['name' => self::MARIA, 'login' => 'msokolova', 'fixed' => 4500.0],
            ['name' => self::PETR, 'login' => 'pkovalev', 'fixed' => 3800.0],
            ['name' => self::EVA, 'login' => 'emerzhanova', 'fixed' => 4200.0],
            ['name' => self::ALEKSEY, 'login' => 'abbot', 'fixed' => 3600.0],
            ['name' => self::DINARA, 'login' => 'dyusupova', 'fixed' => 4100.0],
        ];
    }

    /**
     * Everyone who is expected to do something during the month. Динара is
     * excluded on purpose — she is the fixed-salary-only case.
     *
     * @return non-empty-list<string>
     */
    public static function active(): array
    {
        return [self::IVAN, self::MARIA, self::PETR, self::EVA, self::ALEKSEY];
    }

    /**
     * @return non-empty-list<string>
     */
    public static function activeLogins(): array
    {
        return ['ipetrov', 'msokolova', 'pkovalev', 'emerzhanova', 'abbot'];
    }

    public static function loginFor(string $name): string
    {
        foreach (self::all() as $developer) {
            if ($developer['name'] === $name) {
                return $developer['login'];
            }
        }

        throw new InvalidArgumentException(sprintf('No roster entry for "%s".', $name));
    }
}
