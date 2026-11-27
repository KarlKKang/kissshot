#!/bin/bash

set -e
cd "$(dirname "$0")"

cd ./root
find . | cpio -o -H newc | zstd -19 -T0 >../bzroot.part
cd ..
cat ./microcode ./bzroot.part >./bzroot
sha256sum ./bzroot | awk '{print $1}' >./bzroot.sha256

echo "bzroot: files packed successfully"
