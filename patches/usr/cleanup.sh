#!/bin/bash

set -e
cd "$(dirname "$0")"

rm -f ./bzmodules
rm -f ./bzmodules.sha256
rm -rf ./usr

echo "usr: cleanup completed"
