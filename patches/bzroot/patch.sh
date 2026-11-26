#!/bin/bash

set -e
cd "$(dirname "$0")"

cat ../src/rc.S >./root/etc/rc.d/rc.S

cp /usr/bin/ldd ./root
echo "Please check the dependencies of /sbin/zfs:"
chroot ./root /ldd /sbin/zfs
read -rp "Press Enter to continue..."
echo "Please check the dependencies of /sbin/zpool:"
chroot ./root /ldd /sbin/zpool
read -rp "Press Enter to continue..."
rm ./root/ldd

mkdir -p ./root/etc/modprobe.d
cat ../../boot/config/modprobe.d/zfs.conf >./root/etc/modprobe.d/zfs.conf

rm ./root/init
cat ../src/init >./root/init
chown root:root ./root/init
chmod 755 ./root/init

echo "bzroot: patches applied successfully"
