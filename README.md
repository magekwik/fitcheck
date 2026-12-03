# MageKwik FitCheck

`magekwik-fitcheck` tells you whether a change to a Magento 2 store is safe before you merge it.

It reads your `composer.lock`, your Dockerfiles, Compose files, CI config and hosting config, compares them with Adobe's published system requirements for the exact Magento version you run, and gives one verdict: **Safe**, **Review** or **Blocked**.

It works with Magento Open Source, Adobe Commerce and Mage-OS. It runs inside your own CI runner or on your machine. Your code never leaves your pipeline.

## Quick start

From your store's repository, once:

```bash
docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 init
```

It writes the config (with your local Warden or DDEV stack, which CI cannot see), adds the step to your GitHub, GitLab or Bitbucket CI, and points Renovate at the Magento rules. Commit what it wrote and every pull request gets a verdict. It runs on your machine and sends nothing. Details: [docs/setup.md](docs/setup.md).

Try it first on the demo pull requests: [GitHub](https://github.com/magekwik/fitcheck-demo-github/pull/1), [GitLab](https://gitlab.com/magekwik/fitcheck-demo/-/merge_requests/1), [Bitbucket](https://bitbucket.org/magekwik-hq/fitcheck-demo/pull-requests/1).

## Why

Dependabot and Renovate treat every new release as safe. A Magento store only works inside Adobe's compatibility matrix, and that matrix changes between patches of the same release line. A bot will happily bump MariaDB to a version your Magento release does not support, or move PHP past what your extensions allow. This tool is the Magento-aware check on those PRs, and on your own.

## What it checks

| ID | Check | Example finding |
| --- | --- | --- |
| [MK001](docs/checks/MK001.md) | Platform matrix | MariaDB 11.6 in `docker-compose.yml` line 7 is not supported by Magento 2.4.7-p3. Supported: 10.6 |
| [MK002](docs/checks/MK002.md) | PHP runtime against the lock | CI runs PHP 8.4; `fooman/emailattachments-implementation-m2` 107.4.0 allows up to 8.3 |
| [MK003](docs/checks/MK003.md) | Lock integrity | `composer.json` changed, `composer.lock` content hash is stale |
| [MK004](docs/checks/MK004.md) | Magento version change | `magento/module-catalog` moved without the Magento metapackage |
| [MK005](docs/checks/MK005.md) | Extension requirements | `smile/elasticsuite` 2.10.37 requires `magento/framework` <103.0.6; the lock has 103.0.7-p3 |
| [MK006](docs/checks/MK006.md) | Support status | Magento 2.4.6 standard support ended on 11 Aug 2026 |
| [MK007](docs/checks/MK007.md) | Patches at risk | A patch targets `fooman/emailattachments-implementation-m2`, which changed |
| [MK009](docs/checks/MK009.md) | Advisories and abandoned packages (optional, `--advisories`) | `acme/module` 1.0.0 has a security advisory |
| [MK010](docs/checks/MK010.md) | Bot config | `renovate.json` has no rule for `magento/**` |

Notes about the data and your config appear as [DATA](docs/checks/DATA.md) and [CONFIG](docs/checks/CONFIG.md) findings.

## Verdicts and exit codes

| Verdict | When | Exit code |
| --- | --- | --- |
| Blocked | At least one error. In `check`, only errors the PR introduced block, unless `--strict` | 1 |
| Review | No blocking errors, at least one warning (or an error already on the base branch) | 0, or 1 with `--fail-on=review` |
| Safe | Neither | 0 |
| | Bad usage or configuration | 2 |
| | Internal error | 3 |

`--fail-on=never` always exits 0. The tool never reports Safe on missing data: an unknown Magento version, an undetected stack, an unpinned image or stale matrix data is Review.

## Install

### PHAR

Needs PHP 8.1 or newer with the `zlib` extension (any Magento 2.4.6+ environment has both).

```bash
curl -fsSLO https://github.com/magekwik/fitcheck/releases/latest/download/magekwik-fitcheck.phar
curl -fsSLO https://github.com/magekwik/fitcheck/releases/latest/download/magekwik-fitcheck.phar.sha256
sha256sum -c magekwik-fitcheck.phar.sha256
php magekwik-fitcheck.phar scan
```

### Docker

```bash
docker run --rm -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 scan
docker run --rm -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 check --base-ref=origin/main
```

### From source

```bash
git clone https://github.com/magekwik/fitcheck.git && cd fitcheck
composer install
bin/magekwik-fitcheck scan --working-dir=/path/to/store
```

`bin/fitcheck` is a short alias for `bin/magekwik-fitcheck`.

## CI

`init` adds the right one of these for you ([docs/setup.md](docs/setup.md)). Each wrapper fetches the base branch itself, runs `check` on pull requests (and `scan` elsewhere), and reports on the platform. Reporter problems (a read-only token, an API that is down) never change the verdict or the exit code.

### GitHub Actions

```yaml
name: MageKwik FitCheck
on: pull_request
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
```

Annotations on the diff, the report in the job summary, one sticky PR comment, and outputs `verdict`, `errors`, `warnings`, `introduced-errors`. Dependabot PRs need the `permissions` block above for the comment; fork PRs fall back to the summary. Details: [wrappers/github/README.md](wrappers/github/README.md).

### GitLab CI/CD

```yaml
include:
  - component: $CI_SERVER_FQDN/magekwik/fitcheck/check@1
    inputs:
      fail-on: blocked
```

A Code Quality report in the merge request widget, and with `MAGEKWIK_GITLAB_TOKEN` (an access token with `api` scope; a personal access token on GitLab.com Free) one merge request note. GitLab before 15.11 has a plain template. Details: [wrappers/gitlab/README.md](wrappers/gitlab/README.md).

### Bitbucket Pipelines

```yaml
pipelines:
  pull-requests:
    '**':
      - step:
          name: MageKwik FitCheck
          script:
            - pipe: docker://magekwik/fitcheck-pipe:1
```

A Code Insights report with annotations on the commit (no credentials needed), and with `BITBUCKET_ACCESS_TOKEN` (`pullrequest:write`) one pull request comment. Details: [wrappers/bitbucket/README.md](wrappers/bitbucket/README.md).

### Any other CI

Run the image or the PHAR with `--reporter=auto` (it picks `github`, `gitlab` or `bitbucket` from the environment, else `text`), after fetching the base branch:

```bash
git fetch origin main
docker run --rm -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 check --base-ref=origin/main
```

### Keep the bots in line

Renovate: `"extends": ["github>magekwik/renovate-config-magento"]` ([magekwik/renovate-config-magento](https://github.com/magekwik/renovate-config-magento)). Dependabot: copy the ignore rules from [presets/dependabot/magento.yml](presets/dependabot/magento.yml). See [MK010](docs/checks/MK010.md).

## Commands

| Command | Use |
| --- | --- |
| `check` | Compare a PR (head) with its base and report what the change breaks |
| `scan` | Report on the repo as it stands, with no diff |
| `readiness --target=2.4.9` | How far the store is from a target Magento version: stack, third-party modules, support status |
| `matrix:show [version]` | Print the requirements the tool knows for a version (`--cloud` for the Cloud table); no version lists them all |
| `data:update` | Fetch the latest matrix data into the cache (`--url` to use another source, `--offline` to do nothing) |
| `init` | One-time setup: write `.magekwik-fitcheck.yml`, add the CI step, point Renovate at the Magento rules (`-d`, `--platform`, `--dry-run`, `--no-ci`, `--force`). See [docs/setup.md](docs/setup.md) |

## Options for check, scan and readiness

| Option | Meaning |
| --- | --- |
| `-d, --working-dir=DIR` | The store repository (default: current directory) |
| `-r, --reporter=NAME` | `text` (default), `markdown`, `json`, `github`, `gitlab`, `bitbucket` or `auto`. Repeat for several. `text`, `markdown` and `json` take `NAME:FILE` to write to a file |
| `-o, --output=FILE` | Write the last reporter without a file of its own to `FILE` |
| `--fail-on=blocked\|review\|never` | When to exit 1 (default `blocked`) |
| `--strict` | In `check`, count problems already on the base branch in full |
| `--offline` | Make no network calls |
| `--advisories` | Also run MK009: abandoned packages, and Packagist security advisories unless `--offline` |
| `--no-ansi` | No colours (`NO_COLOR` is respected too) |
| `--base-ref=REF` | `check` only: Git ref of the base, for example `origin/main` |
| `--base-lock=FILE` | `check` only: the base `composer.lock`, to compare without Git (stack files are then not compared) |
| `-t, --target=VERSION` | `readiness` only: the Magento version to check against |

## Configuration

Optional `.magekwik-fitcheck.yml` in the repo root. Unknown keys are an error, so typos never switch a rule off silently.

```yaml
fail-on: blocked            # blocked | review | never
strict: false
offline: false
magento:
  version: "2.4.7-p3"       # override detection
  edition: open-source      # open-source | commerce | mage-os
environments:
  production:               # what production runs, when infra is not in the repo
    php: "8.3"
    mariadb: "10.11"
    opensearch: "2.19"
    valkey: "8.1"
  local:                    # your dev stack, when it lives in a file Git ignores (init copies it)
    php: "8.4"              # names local, dev, development, ci, test and testing are judged as such;
    mariadb: "11.4"         # any other name counts as production
ignore:
  - check: MK001
    service: nginx
    reason: "Served by the hosting provider"     # reason is required
  - check: MK005
    package: "acme/module-x"
    reason: "Vendor confirmed support by email"
    until: "2027-03-01"                          # after this date the finding comes back as a warning
paths:
  exclude:
    - dev/tools/**
severity:
  MK006: warning            # per check, or per rule (MK006.php-eol)
```

Command line flags win over the file.

## Where versions are read from

`composer.lock` (Magento version and edition, all packages), `composer.json`, `Dockerfile`s, `docker-compose*.yml` and `compose*.yml`, `.github/workflows/*.yml`, `.gitlab-ci.yml` and its local includes, `bitbucket-pipelines.yml`, `.magento.app.yaml` and `.magento/services.yaml` (Adobe Commerce on Cloud), `.ddev/config.yaml`, Warden's `.env`, `.php-version`, `.tool-versions`, and `environments:` in the config file (production, or local for `local`/`dev`/`development`). Files in `docker-compose.override.yml`, `.ddev/`, Warden and version files count as local development and are judged one severity level lower.

## Data

The compatibility matrix (`data/matrix.json`) is generated from the Markdown source of Adobe's system requirements page by `tools/sync-matrix.php` and is bundled in the PHAR and image. `data:update` stores a newer copy in `$XDG_CACHE_HOME/magekwik-fitcheck` (or `.magekwik-fitcheck-cache/` in the repo). Data older than 120 days makes every report Review until it is updated. Data files are CC BY 4.0.

## Privacy

All checks run in your runner. The only network calls are: `data:update`; Packagist (and the Mage-OS mirror) metadata for `readiness`; Packagist's advisories API with `--advisories`; and, with a platform reporter, the CI platform's own API for comments and reports. They send package names only, and `--offline` turns all of them off. Nothing is uploaded. Reports never contain file contents, secrets or environment variables.

## Development

```bash
composer install
composer test            # PHPUnit: unit, contract and integration suites
composer stan            # PHPStan, level max
composer cs              # PHP-CS-Fixer dry run (cs:fix to apply)
composer build:phar      # build/magekwik-fitcheck.phar (downloads a pinned, checksummed Box)
composer test:phar       # integration suite against the PHAR
composer build:docker    # docker build -t magekwik/fitcheck:dev .
```

Project rules are in `CONTRIBUTING.md`; design notes in `docs/`; every decision in `docs/DECISIONS.md`.

## Not affiliated with Adobe

Magento and Adobe Commerce are trademarks of Adobe. This project is independent.
