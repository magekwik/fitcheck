#!/bin/sh
# Builds a local demo repository for one host, ready to push:
#   main                   a clean Magento Open Source 2.4.7-p3 store (Safe) with the host's CI config
#   renovate/mariadb-11.x  the one bad change: a Renovate-style bump of MariaDB 10.6 to 11.6 (Blocked)
# Nothing is pushed. See docs/demo-repos.md for the steps after this.
#
# Usage: tools/demo-repo.sh github|gitlab|bitbucket <empty-or-new-directory>
set -eu

HOST="${1:?github, gitlab or bitbucket}"
DIR="${2:?target directory}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STORE="$ROOT/tests/fixtures/stores/os-2.4.7-clean"

case "$HOST" in github|gitlab|bitbucket) ;; *) echo "Unknown host $HOST" >&2; exit 2 ;; esac
if [ -e "$DIR" ] && [ -n "$(ls -A "$DIR" 2>/dev/null)" ]; then
    echo "$DIR is not empty" >&2
    exit 2
fi
mkdir -p "$DIR"
cd "$DIR"

git init -q -b main
cp "$STORE/composer.json" "$STORE/composer.lock" "$STORE/docker-compose.yml" .

cat > README.md <<'MD'
# Magekwik FitCheck demo store

A Magento Open Source 2.4.7-p3 store definition (no Magento code) used to show Magekwik FitCheck.
The open pull request bumps MariaDB from 10.6 to 11.6, which Magento 2.4.7-p3 does not support,
so FitCheck reports it as Blocked.
MD

case "$HOST" in
github)
    mkdir -p .github/workflows
    cat > .github/workflows/fitcheck.yml <<'YML'
name: Magekwik FitCheck
on:
  pull_request:
  push:
    branches: [main]
permissions:
  contents: read
  pull-requests: write
jobs:
  fitcheck:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v7
      - uses: magekwik/fitcheck@v1
        with:
          fail-on: blocked
YML
    ;;
gitlab)
    cat > .gitlab-ci.yml <<'YML'
include:
  - component: $CI_SERVER_FQDN/magekwik/fitcheck/check@1
    inputs:
      fail-on: blocked
YML
    ;;
bitbucket)
    cat > bitbucket-pipelines.yml <<'YML'
pipelines:
  branches:
    main:
      - step:
          name: Magekwik FitCheck
          script:
            - pipe: docker://magekwik/fitcheck-pipe:1
  pull-requests:
    '**':
      - step:
          name: Magekwik FitCheck
          script:
            - pipe: docker://magekwik/fitcheck-pipe:1
              variables:
                BITBUCKET_ACCESS_TOKEN: $FITCHECK_ACCESS_TOKEN
YML
    ;;
esac

git add -A
git -c user.name="Magekwik Demo" -c user.email="demo@magekwik.invalid" -c commit.gpgsign=false commit -qm "Magento Open Source 2.4.7-p3 store"

git checkout -q -b renovate/mariadb-11.x
sed 's#image: mariadb:10.6.21#image: mariadb:11.6#' docker-compose.yml > docker-compose.yml.new
mv docker-compose.yml.new docker-compose.yml
grep -q 'image: mariadb:11.6' docker-compose.yml
git -c user.name="renovate[bot]" -c user.email="renovate@magekwik.invalid" -c commit.gpgsign=false commit -qam "chore(deps): update mariadb docker tag to v11.6"
git checkout -q main

echo "Demo repo for $HOST in $DIR: branch main (Safe) and renovate/mariadb-11.x (Blocked)."
