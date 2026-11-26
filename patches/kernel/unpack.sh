#!/bin/bash

set -e
cd "$(dirname "$0")"

BZFILE="bzfirmware"

sh ../tools/cp_bzfile.sh $BZFILE

mkdir -p ./firmware
docker run -it --rm --name squashfs-tools --network none -v "$PWD":/data squashfs-tools \
    unsquashfs -d /data/firmware /data/$BZFILE

echo "kernel: unpacked successfully"
