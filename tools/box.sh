#!/bin/sh
# Runs a pinned Box release (https://github.com/box-project/box). Box 4 needs PHP 8.2+, so it is not
# a Composer dev dependency of this PHP 8.1 project. The download is checked against the release SHA-256.
set -eu

BOX_VERSION="4.7.1"
BOX_SHA256="aedabb38bad96a90868603f118956c3faa662b545c06be66df1b145aba703c0a"
DIR="$(cd "$(dirname "$0")" && pwd)/bin"
BOX="$DIR/box-$BOX_VERSION.phar"

sha256() {
    if command -v sha256sum >/dev/null 2>&1; then sha256sum "$1" | cut -d' ' -f1; else shasum -a 256 "$1" | cut -d' ' -f1; fi
}

if [ ! -f "$BOX" ] || [ "$(sha256 "$BOX")" != "$BOX_SHA256" ]; then
    mkdir -p "$DIR"
    curl -fsSL -o "$BOX.tmp" "https://github.com/box-project/box/releases/download/$BOX_VERSION/box.phar"
    if [ "$(sha256 "$BOX.tmp")" != "$BOX_SHA256" ]; then
        rm -f "$BOX.tmp"
        echo "box.phar checksum mismatch; refusing to run it." >&2
        exit 1
    fi
    mv "$BOX.tmp" "$BOX"
fi

mkdir -p "$(dirname "$0")/../build"
exec php "$BOX" "$@"
