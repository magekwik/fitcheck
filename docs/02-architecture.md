# 02 Architecture

## Shape

One PHP CLI does all the work. Platform wrappers are thin and contain no check logic.

```
            +--------------------------- customer CI runner ---------------------------+
            |                                                                          |
 PR opened  |  wrapper (action / component / pipe)                                     |
 ---------> |     -> magekwik-fitcheck check --base-ref=<base> --reporter=<platform>     |
            |          1. Detect   Magento version + edition, stack versions           |
            |          2. Diff     base vs head (lock, stack, patches)                 |
            |          3. Check    MK001..MK010 against data/matrix.json               |
            |          4. Verdict  Safe / Review / Blocked                             |
            |          5. Report   summary, PR comment, annotations, JSON              |
            +------------------------------------|-------------------------------------+
                                                 | only if MAGEKWIK_API_KEY is set
                                                 v
                                   hosted service (Phase 3): findings JSON only
```

## Technology choices

| Choice | Why |
| --- | --- |
| PHP >=8.1 | Runs inside any Magento 2.4.6+ project and CI image; the audience reads PHP; `composer/semver` gives exact Composer constraint behaviour |
| `symfony/console` ^6.4, `symfony/yaml` ^6.4 | Both support PHP 8.1; stable |
| `composer/semver` ^3 | Constraint matching identical to Composer |
| PHAR via `humbug/box` | Single-file install, no dependency clash with the store's own vendor |
| Docker image (`php:8.3-cli-alpine` base, plus `git`) | Needed for the Bitbucket Pipe and the GitHub container action; fast pull |
| No framework, no DI container | Small tool; constructor injection by hand |

Images: `ghcr.io/magekwik/fitcheck` (main) and `magekwik/fitcheck-pipe` on Docker Hub (the Bitbucket Pipe image must be public; Atlassian's guide uses Docker Hub).

## Pipeline stages

### 1. Detect

**Magento version and edition** from `composer.lock`:

| Package in lock | Meaning |
| --- | --- |
| `magento/product-community-edition` | Magento Open Source, version = package version |
| `magento/product-enterprise-edition` | Adobe Commerce, version = package version |
| `magento/magento-cloud-metapackage` | Adobe Commerce on cloud; the `magento/product-enterprise-edition` entry in the same lock wins, else the cloud metapackage's own version |
| `mage-os/product-community-edition` | Mage-OS; upstream version from the package's `extra.magento_version` in the lock, else `distributions.mage-os` in the matrix |

Fallbacks: `magento/magento2-base` version, then `magento/framework` version mapped through the matrix. If nothing matches, the version is `unknown` and rule 1 in `CONTRIBUTING.md` applies.

**Stack versions.** One detector class per source. Each returns zero or more `StackFact` objects: `{service, version, source_file, line, environment_hint}`.

| Source | What to read |
| --- | --- |
| `.magekwik-fitcheck.yml` `environments:` | Declared versions; highest trust |
| `Dockerfile`, `Dockerfile.*`, `*.Dockerfile` anywhere (up to five levels deep) | `FROM php:8.3-fpm`, `FROM mariadb:10.11` and so on, including `ARG` defaults used in `FROM`, and `COPY --from=composer:2.8` |
| `docker-compose*.yml`, `compose*.yml` | `services.*.image`, with variables from the `.env` beside the file and inline defaults |
| `.github/workflows/*.yml` | `shivammathur/setup-php` `php-version`, `services.*.image`, `container.image`, matrix values |
| `.gitlab-ci.yml` (and local includes) | `image`, `services` |
| `bitbucket-pipelines.yml` | `image`, `definitions.services.*.image` |
| `.magento.app.yaml`, `.platform.app.yaml` | `type: php:8.3`, `dependencies.php.composer/composer`; `.magento/services.yaml` service `type: mariadb:10.11` and so on (`mysql` is MariaDB on Cloud) |
| `.ddev/config.yaml` | `php_version`, `database.type` and `database.version`, add-on compose files |
| Warden `.env` (with `WARDEN_ENV_TYPE`) | `PHP_VERSION`, `COMPOSER_VERSION`, `MYSQL_DISTRIBUTION` + `MYSQL_DISTRIBUTION_VERSION` (or `MARIADB_VERSION`), `OPENSEARCH_VERSION`, `ELASTICSEARCH_VERSION`, `REDIS_VERSION`, `VALKEY_VERSION`, `RABBITMQ_VERSION`, `VARNISH_VERSION`; skipped when `WARDEN_<SERVICE>=0` (checked against Warden's source, see `DECISIONS.md`) |
| `composer.json` | `config.platform.php` (hint `platform`: what the lock was resolved for, used by MK002 drift, not a runtime) |
| `.php-version`, `.tool-versions` | PHP version |

Image name to service mapping lives in data, not code (`data/images.json`): `mariadb`, `bitnami/mariadb`, `mysql`, `percona`, `opensearchproject/opensearch`, `elasticsearch`, `redis`, `valkey/valkey`, `rabbitmq`, `varnish`, `nginx`, `composer`, `php`, plus common Magento dev images (verify the list on real repos during field tests).

Tags are normalised: `10.11.6-jammy` to `10.11.6`; `latest` and untagged images become a Review finding ("cannot verify an unpinned image").

Environment hints: files under `.github`, `.gitlab-ci.yml` (and its local includes), `bitbucket-pipelines.yml` are `ci`; `docker-compose.override.yml`, `docker-compose.dev.yml`, `docker-compose.local.yml`, `.ddev`, Warden, `.php-version` and `.tool-versions` are `local`; `.magento*` and `.platform*` are `production`; other Dockerfiles and compose files are `unknown` (full severity); the config file sets its own from the environment name. Severity can depend on the hint (see `03-checks.md`).

### 2. Diff

`check` compares base and head.

- Base lock and base versions of every detected file come from Git: `git show <base-ref>:<path>`. The wrapper is responsible for making the base ref available (fetch depth).
- Output: `LockDiff` (added, removed, changed packages with from and to versions) and `StackDiff` (per fact: added, removed, changed).
- `--base-lock=<file>` allows diffing without Git (the lock only; the base stack is taken to equal head).
- `--base-dir=<dir>` (test only) reads the base from a directory.
- With no base flag, `check` uses the CI target branch variable (`GITHUB_BASE_REF`, `CI_MERGE_REQUEST_TARGET_BRANCH_NAME`, `BITBUCKET_PR_DESTINATION_BRANCH`) as `origin/<branch>`. A base ref that cannot be found is a usage error (exit 2) that names the `git fetch` to run.
- `introduced` is decided by running the same checks on the base and comparing finding fingerprints: a head finding whose fingerprint is not on the base is introduced.
- A finding carries `introduced: true` when the PR caused it and `false` when it existed on base. Only introduced findings can make a PR Blocked by default; existing ones are listed under "Already present on the base branch" and count toward Review. `--strict` makes them count in full. `scan` treats everything as present state.

### 3. Check

Each check implements:

```php
interface CheckInterface
{
    public function id(): string;                 // "MK001"
    /** @return Finding[] */
    public function run(Context $context): array; // Context = detected facts, diffs, matrix, config
}
```

Checks never touch the filesystem or network directly; they get everything from `Context` (file access goes through the `FileSource` in the detected state, which is in-memory in tests; network-backed sources for readiness and advisories are injected). That keeps them unit-testable.

Code layout beyond `CONTRIBUTING.md`: `src/Repo/` (file sources for the working tree, a Git ref or a directory, and base resolution), `src/Composer/` (lock and `composer.json` models, the content-hash port, the metadata minifier), `src/Engine/` (the run: detect, diff, check, ignores, verdict), `src/Support/` (typed JSON access, `composer/semver` helpers, the clock).

### 4. Verdict

| Condition | Verdict | Exit code |
| --- | --- | --- |
| At least one `error` finding (introduced, or any in `scan` and `--strict`) | Blocked | 1 |
| No errors, at least one `warning` | Review | 0 (1 with `--fail-on=review`) |
| Neither | Safe | 0 |
| Bad usage or config | n/a | 2 |
| Internal error | n/a | 3 |

`--fail-on=never` always exits 0 (report only).

### 5. Report

Reporters are selected with `--reporter` (repeatable). `text` is the default on a TTY. Platform reporters are described in `05-platforms.md`. The JSON reporter is the contract with the hosted layer (`06-output-contract.md`).

## Data

`data/matrix.json`, `data/eol.json`, `data/images.json` and `data/metapackages/` are bundled in the PHAR and image. `data:update` stores a newer `matrix.json` in a cache directory (`$XDG_CACHE_HOME/magekwik-fitcheck` or `.magekwik-fitcheck-cache/`). Loader order: cache if newer and valid against the schema, else bundled. See `04-data.md`.

## Configuration

`.magekwik-fitcheck.yml`, all keys optional:

```yaml
fail-on: blocked            # blocked | review | never
strict: false
offline: false
magento:
  version: "2.4.7-p3"       # override detection
  edition: open-source      # open-source | commerce | mage-os
environments:
  production:
    php: "8.3"
    mariadb: "10.11"
    opensearch: "2.19"
    valkey: "8.1"
    rabbitmq: "4.1"
    varnish: "7.7"
    composer: "2.9"
ignore:
  - check: MK001
    service: nginx
    reason: "Managed by host"   # reason is required
  - check: MK005
    package: "acme/module-x"
    reason: "Vendor confirmed support by email"
    until: "2027-03-01"         # optional expiry; expired ignores become warnings
paths:
  exclude: ["dev/**"]
severity:
  MK006: warning               # per-check override
```

## Security

- The tool reads files; it never executes repo code.
- YAML is parsed with `symfony/yaml` without object support.
- Tokens are read from environment variables only and never printed.
- The upload (Phase 3) sends: repo identifier hash, Magento version and edition, stack facts, findings, package names and versions from the lock. It never sends file contents. A `--dry-run-upload` flag prints exactly what would be sent.
