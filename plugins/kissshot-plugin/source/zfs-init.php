<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/helper.php';

const ARC_RESERVE_BYTES = 24576 * 2 * 1024 * 1024;

function get_arcstats(): array|false
{
    $arcstats = file_get_contents('/proc/spl/kstat/zfs/arcstats');
    if ($arcstats === false) {
        logger('Cannot read /proc/spl/kstat/zfs/arcstats', LOG_LEVEL::ERROR);
        return false;
    }

    $memory_all_bytes = null;
    $arc_min = null;
    $arc_max = null;

    $arcstats = explode("\n", $arcstats);
    $arcstats = array_slice($arcstats, 2);
    foreach ($arcstats as $line_str) {
        if ($line_str === '') {
            continue;
        }

        $line = preg_split('/\s+/', $line_str);
        if ($line === false || count($line) !== 3) {
            continue;
        }

        $key = $line[0];
        $value = $line[2];
        if (!ctype_digit($value)) {
            continue;
        }

        if ($key === 'memory_all_bytes') {
            $memory_all_bytes = intval($value);
        } elseif ($key === 'c_min') {
            $arc_min = intval($value);
        } elseif ($key === 'c_max') {
            $arc_max = intval($value);
        }
    }

    if ($memory_all_bytes === null || $arc_min === null || $arc_max === null) {
        logger('Cannot find required ARC stats in /proc/spl/kstat/zfs/arcstats', LOG_LEVEL::ERROR);
        return false;
    }
    if ($memory_all_bytes === 0 || $arc_min === 0 || $arc_max === 0) {
        logger('Invalid ARC stats in /proc/spl/kstat/zfs/arcstats', LOG_LEVEL::ERROR);
        return false;
    }
    return [$memory_all_bytes, $arc_min, $arc_max];
}

function set_zfs_param(string $name, string $val): bool
{
    $written = file_put_contents('/sys/module/zfs/parameters/' . $name, $val);
    if ($written === false || $written !== strlen($val)) {
        logger('Cannot write to /sys/module/zfs/parameters/' . $name, LOG_LEVEL::ERROR);
        return false;
    }
    logger('Set ' . $name . ' to ' . $val);
    return true;
}

function main(): void
{
    $arcstats = get_arcstats();
    if ($arcstats === false) {
        return;
    }
    [$memory_all_bytes, $arc_min, $arc_max] = $arcstats;

    # default: max(5/8 of total RAM, total RAM - 1 GiB, 67108864 B)
    # We will simply offset the default value by reserved bytes, instead of re-calculating it from the new available memory.
    $new_arc_max = intval(max($memory_all_bytes * 5 / 8, $memory_all_bytes - 1024 * 1024 * 1024));
    $new_arc_max -= ARC_RESERVE_BYTES;
    if ($new_arc_max < $arc_min || $new_arc_max < 67108864) {
        logger('New arc_max too low, not applying the change: ' . $new_arc_max, LOG_LEVEL::ERROR);
        return; # We don't want to proceed further to apply arc_min if arc_max is invalid
    }
    if ($new_arc_max === $arc_max) {
        logger('New arc_max is the same as the current value, no change needed: ' . $new_arc_max, LOG_LEVEL::INFO);
    } else {
        if (!set_zfs_param('zfs_arc_max', strval($new_arc_max))) {
            return;
        }
    }

    # default: max(32 MiB, total RAM / 32)
    # Increase to half of (total RAM - reserved bytes)
    $new_arc_min = intval(($memory_all_bytes - ARC_RESERVE_BYTES) / 2);
    if ($new_arc_min < $arc_min || $new_arc_min < 32 * 1024 * 1024) {
        logger('New arc_min too low, not applying the change: ' . $new_arc_min, LOG_LEVEL::ERROR);
        return;
    }
    if ($new_arc_min > $new_arc_max) {
        logger('New arc_min is greater than arc_max, not applying the change: ' . $new_arc_min, LOG_LEVEL::ERROR);
        return;
    }
    if ($new_arc_min === $arc_min) {
        logger('New arc_min is the same as the current value, no change needed: ' . $new_arc_min, LOG_LEVEL::INFO);
    } else {
        set_zfs_param('zfs_arc_min', strval($new_arc_min));
    }
}

main();
