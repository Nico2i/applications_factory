<?php

namespace App\Generator;

/**
 * Écriture de valeurs dans les fichiers .env lus par symfony/dotenv.
 */
final class EnvFile
{
    private const LINE = '/^([A-Z_][A-Z0-9_]*)=(.*)$/';

    public static function quote(string $value): string
    {
        if (preg_match('#^[A-Za-z0-9_./:@%+,-]*$#', $value)) {
            return $value;
        }

        // Entre apostrophes, Dotenv n'interprète rien.
        if (!str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }

    /** @param array<string, string> $values */
    public static function render(array $values): string
    {
        $out = '';
        foreach ($values as $key => $value) {
            $out .= $key.'='.self::quote($value)."\n";
        }

        return $out;
    }

    /**
     * Lit une saisie « CLE=valeur » par ligne. Les guillemets qui entourent une valeur sont retirés.
     *
     * @return array<string, string>
     */
    public static function parse(?string $text): array
    {
        $values = [];
        foreach (self::lines($text) as $line) {
            if (preg_match(self::LINE, $line, $m)) {
                $values[$m[1]] = preg_match('/^(["\'])(.*)\1$/', $m[2], $q) ? $q[2] : $m[2];
            }
        }

        return $values;
    }

    public static function firstInvalidLine(?string $text): ?string
    {
        foreach (self::lines($text) as $line) {
            if (!preg_match(self::LINE, $line)) {
                return $line;
            }
        }

        return null;
    }

    /** @return list<string> */
    private static function lines(?string $text): array
    {
        $lines = array_map('trim', preg_split('/\R/', (string) $text));

        return array_values(array_filter($lines, static fn (string $l) => '' !== $l && !str_starts_with($l, '#')));
    }
}
