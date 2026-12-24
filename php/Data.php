<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

/** Reading what the game answers. The first letter of a field comes big or small (the game's document and its server differ). */
final class Data
{
    public static function get(mixed $from, string $key, mixed $otherwise = null): mixed
    {
        if (! is_array($from)) {
            return $otherwise;
        }
        if (array_key_exists($key, $from)) {
            return $from[$key];
        }
        foreach ($from as $name => $value) {
            if (strcasecmp((string) $name, $key) === 0) {
                return $value;
            }
        }

        return $otherwise;
    }

    /** A word of the answer. A list or an object where words belong counts as not said. */
    public static function text(mixed $from, string $key, string $otherwise = ''): string
    {
        $value = self::get($from, $key);

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : $otherwise;
    }

    /** "2026.12.23-15.00.05" (UTC) as the browser reads it, or null. */
    public static function time(mixed $said): ?string
    {
        return is_string($said) && preg_match('/^(\d{4})\.(\d\d)\.(\d\d)-(\d\d)\.(\d\d)\.(\d\d)$/', $said, $m) === 1
            ? "$m[1]-$m[2]-$m[3]T$m[4]:$m[5]:$m[6]Z" : null;
    }

    /** The name of a save or a session: no path, no line break, nothing hidden. */
    public const string NAME = '/^(?![.\s])[^\\\\\/\x00-\x1F\x7F\p{Cf}"<>|:*?]{1,100}(?<![.\s])$/u';
}
