<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

/**
 * How long one change may still talk to the game. All its calls together stay inside the budget, and the budget inside the lock
 * (Guards::LOCK) and inside the time a web server waits (300 s), so no second change can start while the first one still works.
 */
final class Deadline
{
    public const int BUDGET = 200;

    /** Smaller only in tests. */
    public static int $budget = self::BUDGET;

    private static ?float $until = null;

    public static function start(): void
    {
        self::$until = microtime(true) + self::$budget;
    }

    public static function stop(): void
    {
        self::$until = null;
    }

    /** Seconds left of the running change; endless when none runs. */
    public static function remaining(): float
    {
        return self::$until === null ? INF : self::$until - microtime(true);
    }

    /** The time-out for one call: what it asks for, but never past the end. */
    public static function left(int $most): int
    {
        $left = self::remaining();
        throw_if($left < 2, new Refused('slow'));

        return (int) min($most, floor($left));
    }
}
