<?php

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/helper.php';

$fstrim_mounts = [];

const RUNTIME_DIR = '/mnt/user/system/trim';
const RUNTIME_FILE = 'lock';

class RuntimeState extends RuntimeStateTemplate
{
    public function __construct()
    {
        parent::__construct(RUNTIME_DIR, RUNTIME_FILE);
    }
}

function recursive_get_trimmable_vdevs(array $vdevs): array
{
    $trimmable_vdevs = [];
    foreach ($vdevs as $vdev) {
        if (!is_array($vdev)) {
            continue;
        }
        if (($vdev['vdev_type'] ?? null) !== 'disk') {
            $trimmable_vdevs = array_merge($trimmable_vdevs, recursive_get_trimmable_vdevs($vdev['vdevs'] ?? []));
            continue;
        }
        $vdev_name = $vdev['name'] ?? null;
        if ($vdev_name === null) {
            continue;
        }
        if (($vdev['trim_notsup'] ?? null) === '0') {
            $trimmable_vdevs[] = $vdev_name;
        }
    }
    return $trimmable_vdevs;
}

function get_zfs_trimmable_devices(): array
{
    $output = [];
    if (!system_command('zpool status -tPj', $output)) {
        return [];
    }
    $pools = json_decode(implode($output), true)['pools'] ?? null;
    if (!is_array($pools)) {
        return [];
    }
    $trimmable_devices = [];
    foreach ($pools as $pool_name => $pool) {
        $trimmable_devices[$pool_name] = [
            ...recursive_get_trimmable_vdevs($pool['vdevs'] ?? []),
            ...recursive_get_trimmable_vdevs($pool['special'] ?? []),
            ...recursive_get_trimmable_vdevs($pool['logs'] ?? []),
            # l2arc and spare devices should not be trimmed
            # Reference: https://github.com/openzfs/zfs/blob/a45cdc032be8e084b31d4a046fa60c179f6870cb/lib/libzfs/libzfs_pool.c#L2637-L2650
            # Or in kernel space: https://github.com/openzfs/zfs/blob/a45cdc032be8e084b31d4a046fa60c179f6870cb/module/zfs/spa.c#L9349, where in `spa_lookup_by_guid()`, the spa_l2cache and spa_spares arrays are only searched when aux is true.
        ];
    }
    return $trimmable_devices;
}

function main(array $fstrim_mounts): void
{
    try {
        $array_lock = new ArrayLock();
    } catch (ArrayLockException) {
        return;
    }
    try {
        $runtime = new RuntimeState();
    } catch (RuntimeStateException) {
        return;
    }
    foreach ($fstrim_mounts as $mountpoint) {
        if (system_command('fstrim -v ' . escapeshellarg($mountpoint))) {
            logger('Trimmed mountpoint: ' . $mountpoint, LOG_LEVEL::INFO);
        } else {
            logger('Cannot run fstrim on mountpoint: ' . $mountpoint, LOG_LEVEL::ERROR);
        }
    }
    $zfs_trimmable_devices = get_zfs_trimmable_devices();
    if (empty($zfs_trimmable_devices)) {
        logger('No trimmable ZFS devices found', LOG_LEVEL::INFO);
    }
    foreach ($zfs_trimmable_devices as $pool_name => $devices) {
        if (empty($devices)) {
            continue;
        }
        $device_args = implode(' ', array_map('escapeshellarg', $devices));
        if (system_command('zpool trim -w ' . escapeshellarg($pool_name) . ' ' . $device_args)) {
            logger('Trimmed ' . count($devices) . ' devices in zpool: ' . $pool_name, LOG_LEVEL::INFO);
        } else {
            logger('Cannot run zpool trim on zpool: ' . $pool_name, LOG_LEVEL::ERROR);
        }
    }
    $runtime->commit();
    $array_lock->release();
}

main($fstrim_mounts);
