#!/bin/bash

set -e
cd "$(dirname "$0")"

rm -f ./bzfirmware
rm -f ./bzfirmware.sha256
rm -f ./bzimage
rm -f ./bzimage.sha256
rm -rf ./firmware
rm -rf ./lib

echo "kernel: cleanup completed"
