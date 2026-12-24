<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

/** The settings the game keeps for the server and for a world, as far as we know what they mean. */
final class Options
{
    /** kind: switch, seconds or quality. Only what the server itself reports is offered. */
    public const array SERVER = [
        'FG.DSAutoPause' => 'switch',
        'FG.DSAutoSaveOnDisconnect' => 'switch',
        'FG.AutosaveInterval' => 'seconds',
        'FG.NetworkQuality' => 'quality',
        'FG.EnableSeasonalEvents' => 'switch',
        'FG.DisableSeasonalEvents' => 'switch',
        'FG.SendGameplayData' => 'switch',
    ];

    /** Offered when a server reports no list of its own (names from the game's API description). */
    public const array WORLD = [
        'FG.GameRules.NoPower' => 'False', 'FG.GameRules.NoUnlockCost' => 'False', 'FG.GameRules.DisableArachnidCreatures' => 'False',
        'FG.GameRules.UnlockInstantAltRecipes' => 'False', 'FG.GameRules.UnlockAllResearchSchematics' => 'False',
        'FG.GameRules.UnlockAllResourceSinkSchematics' => 'False', 'FG.PlayerRules.NoBuildCost' => 'False',
        'FG.PlayerRules.GodMode' => 'False', 'FG.PlayerRules.FlightMode' => 'False',
    ];

    public static function on(mixed $value): bool
    {
        return strcasecmp((string) $value, 'True') === 0;
    }

    /** @return string|null the value as the game writes it, or null when it is not allowed */
    public static function server(string $key, mixed $value): ?string
    {
        return match (self::SERVER[$key] ?? null) {
            'switch' => is_bool($value) ? ($value ? 'True' : 'False') : null,
            'seconds' => is_int($value) && $value >= 60 && $value <= 7200 ? (string) $value : null,
            'quality' => is_int($value) && $value >= 0 && $value <= 3 ? (string) $value : null,
            default => null,
        };
    }

    public static function world(string $key, mixed $value): ?string
    {
        if (preg_match('/^FG\.(GameRules|PlayerRules)\.[A-Za-z]{1,60}$/D', $key) !== 1) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 'True' : 'False';
        }

        return $key === 'FG.GameRules.SetGamePhase' && is_int($value) && $value >= 0 && $value <= 5 ? (string) $value : null;
    }

    /** "300.0" and "300" say the same. */
    public static function same(mixed $a, mixed $b): bool
    {
        return is_numeric($a) && is_numeric($b) ? abs((float) $a - (float) $b) < 0.001 : strcasecmp((string) $a, (string) $b) === 0;
    }
}
