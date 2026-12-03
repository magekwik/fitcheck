#!/bin/sh
# Smoke test for the pipe image: a store with an unsupported MariaDB must be Blocked (exit 1),
# and a reporter failure (no Pipelines proxy outside Bitbucket) must not change that.
# Usage: test/test.sh <image>
set -eu
IMAGE="${1:?image}"
DIR="$(cd "$(dirname "$0")" && pwd)/store"

set +e
OUTPUT="$(docker run --rm \
    -e BITBUCKET_BUILD_NUMBER=1 -e BITBUCKET_WORKSPACE=acme -e BITBUCKET_REPO_SLUG=store -e BITBUCKET_COMMIT=0000000 \
    -e BITBUCKET_CLONE_DIR=/build -e COMMAND=scan -e EXTRA_ARGS=--offline -e FITCHECK_BITBUCKET_PROXY=http://127.0.0.1:9 \
    -v "$DIR:/build" "$IMAGE" 2>&1)"
CODE=$?
set -e

echo "$OUTPUT"
[ "$CODE" = "1" ] || { echo "expected exit 1, got $CODE"; exit 1; }
echo "$OUTPUT" | grep -q 'MageKwik FitCheck: Blocked' || { echo "expected a Blocked verdict"; exit 1; }
echo "$OUTPUT" | grep -q 'Could not create the Code Insights report' || { echo "expected a reporter notice"; exit 1; }
echo "Pipe test passed."
