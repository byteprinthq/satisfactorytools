<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Closure;

/** How much of the panel's disk may be written to. */
final class Space
{
    /** What stays free on the panel whatever happens, at least; more when a save here is bigger than this. */
    public const int RESERVE = 500 * 1024 * 1024;

    /** A whole world; more than this is not one. */
    public const int LARGEST = 1_000_000_000;

    /** Only for tests: what stands for the free space of the disk. */
    public static ?Closure $free = null;

    /** Bytes one file may take in this folder. Refused when there is no room at all. */
    public static function room(string $folder, int $biggest = 0): int
    {
        is_dir($folder) || mkdir($folder, 0700, true);
        $free = self::$free === null ? (int) (disk_free_space($folder) ?: 0) : (self::$free)($folder);
        $room = min(self::LARGEST, $free - max(self::RESERVE, $biggest));
        throw_if($room < 1, new Refused('panel_full'));

        return $room;
    }
}
