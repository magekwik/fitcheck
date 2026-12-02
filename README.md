# Magekwik FitCheck

`magekwik-fitcheck` tells you whether a change to a Magento 2 store is safe before you merge it.

It reads your `composer.lock`, your Dockerfiles and your CI config, compares them with Adobe's published system requirements for the exact Magento version you run, and gives one verdict on every pull request: **Safe**, **Review** or **Blocked**.

It works with Magento Open Source, Adobe Commerce and Mage-OS, on GitHub, GitLab and Bitbucket. It runs inside your own CI runner. Your code never leaves your pipeline.

> Status: pre-release. This README describes the v1 target. See `ROADMAP.md`.

## Why

Dependabot and Renovate treat every new release as safe. A Magento store only works inside Adobe's compatibility matrix. A bot will happily bump MariaDB to a version your Magento release rejects at boot, or move PHP past what your extensions allow. This tool is the missing Magento-aware check on those PRs, and on your own.

## What it checks

| ID | Check | Example finding |
| --- | --- | --- |
| MK001 | Platform matrix | `mariadb:11.6` in `docker-compose.yml`, Magento 2.4.7-p3 supports 10.6 |
| MK002 | PHP runtime against the lock | CI runs PHP 8.4, `vendor/module` requires `~8.1.0 or ~8.2.0` |
| MK003 | Lock integrity | `composer.json` changed, `composer.lock` content hash is stale |
| MK004 | Magento version change | PR moves 2.4.7 to 2.4.8, and CI still runs PHP 8.2, which 2.4.8 does not support |
| MK005 | Extension requirements | `acme/module-x` 3.2.0 does not declare support for `magento/framework` 103.0.8 |
| MK006 | Support status | Magento 2.4.6 standard support ended on 11 Aug 2026 |
| MK007 | Patches at risk | `patches/fix-cart.patch` targets `magento/module-quote`, whose version changed |
| MK010 | Bot config | `renovate.json` has no Magento rules; here is a preset |

## Quick start

### GitHub Actions

```yaml
name: Magekwik FitCheck
on: pull_request
permissions:
  contents: read
  pull-requests: write
jobs:
  check:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
        with:
          fetch-depth: 0
      - uses: magekwik/fitcheck@v1
        with:
          fail-on: blocked
```

### GitLab CI/CD

```yaml
include:
  - component: gitlab.com/magekwik/fitcheck/check@1
    inputs:
      fail-on: blocked
```

### Bitbucket Pipelines

```yaml
pipelines:
  pull-requests:
    '**':
      - step:
          name: Magekwik FitCheck
          script:
            - pipe: docker://magekwik/fitcheck-pipe:1
              variables:
                FAIL_ON: 'blocked'
```

### Anywhere else

```bash
docker run --rm -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 check --base-ref=origin/main
# or
php magekwik-fitcheck.phar scan
```

## Commands

| Command | Use |
| --- | --- |
| `check` | Compare a PR (head) with its base and report what the change breaks |
| `scan` | Report on the repo as it stands, with no diff |
| `readiness --target=2.4.9` | How far the store is from a target Magento version |
| `matrix:show [version]` | Print the requirements the tool knows for a version |
| `data:update` | Fetch the latest matrix data |
| `init` | Write the CI snippet and a config file for the platform it detects |

## Configuration

Optional `.magekwik-fitcheck.yml` in the repo root:

```yaml
fail-on: blocked          # blocked | review | never
environments:
  production:             # tell the tool what production runs when infra is not in the repo
    php: "8.3"
    mariadb: "10.11"
    opensearch: "2.19"
    valkey: "8.1"
ignore:
  - check: MK001
    service: nginx
    reason: "Served by the hosting provider"
paths:
  exclude:
    - dev/tools/**
```

## Privacy

All checks run in your runner. Nothing is uploaded unless you set `MAGEKWIK_API_KEY`, which sends the findings JSON (versions and findings, never source code) to the hosted Magekwik service.

## Not affiliated with Adobe

Magento and Adobe Commerce are trademarks of Adobe. This project is independent.
