<?php

namespace App\Support;

final class UrgentPositionLabel
{
    /**
     * @return array{number: int, suffix: string}|null
     */
    public static function parse(string $label): ?array
    {
        if (! preg_match('/\A(0|[1-9][0-9]*)([a-z]{1,8})\z/i', trim($label), $matches)) {
            return null;
        }

        return [
            'number' => (int) $matches[1],
            'suffix' => $matches[2],
        ];
    }

    public static function suffixIndex(string $suffix): int
    {
        $index = 0;
        foreach (str_split(strtolower($suffix)) as $letter) {
            $index = ($index * 26) + (ord($letter) - ord('a') + 1);
        }

        return $index;
    }

    public static function suffixForIndex(int $index, bool $uppercase = false): string
    {
        $suffix = '';
        while ($index > 0) {
            $index--;
            $suffix = chr(($uppercase ? ord('A') : ord('a')) + ($index % 26)).$suffix;
            $index = intdiv($index, 26);
        }

        return $suffix;
    }

    public static function incrementSuffix(string $suffix, int $offset): string
    {
        if ($offset === 0) {
            return $suffix;
        }

        return self::suffixForIndex(
            self::suffixIndex($suffix) + $offset,
            ctype_upper($suffix),
        );
    }

    /**
     * @param  array<int, string|null>  $suffixes
     */
    public static function nextSuffix(array $suffixes): string
    {
        $reserved = [];
        foreach ($suffixes as $suffix) {
            if ($suffix) {
                $reserved[self::suffixIndex($suffix)] = true;
            }
        }

        $next = 1;
        foreach ($suffixes as $suffix) {
            if ($suffix) {
                $next = max($next, self::suffixIndex($suffix) + 1);
                continue;
            }
            while (isset($reserved[$next])) {
                $next++;
            }
            $next++;
        }

        return self::suffixForIndex($next);
    }
}
