#!/bin/sh
# MageKwik FitCheck Bitbucket Pipe. Maps pipe variables onto the image's fitcheck-ci entrypoint,
# which fetches the destination branch, runs check (scan outside a pull request) and reports
# through Code Insights. The access token is only read from the environment, never printed.
set -eu

export FITCHECK_FAIL_ON="${FAIL_ON:-blocked}"
export FITCHECK_WORKING_DIR="${WORKING_DIR:-.}"
export FITCHECK_COMMAND="${COMMAND:-check}"
export FITCHECK_REPORTER=bitbucket
export FITCHECK_ARGS="${EXTRA_ARGS:-}"
if [ "${DEBUG:-false}" = "true" ]; then
    export FITCHECK_ARGS="$FITCHECK_ARGS -v"
fi

# Resolve paths from the clone directory rather than relying on the container's working directory.
cd "${BITBUCKET_CLONE_DIR:-$PWD}"
exec /usr/local/bin/fitcheck-ci
