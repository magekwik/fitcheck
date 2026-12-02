# Contributing

Read this first, then `ROADMAP.md`, then the numbered files in `docs/`.

## What this is

`magekwik-fitcheck` is a PHP CLI that checks a Magento 2 store repo (Open Source, Adobe Commerce, Mage-OS) for compatibility problems and gives one verdict: Safe, Review or Blocked. It runs in CI on GitHub, GitLab and Bitbucket through thin wrappers. The free CLI is the product's top of funnel; a paid hosted layer comes later and is out of scope until Phase 3.

## Hard rules

1. **Never report Safe on missing data.** Unknown Magento version, stale matrix data or an undetected stack is a Review with a clear message, never Safe.
2. **No source code leaves the runner.** The only network calls allowed are: `data:update`, Packagist metadata for `readiness` and advisories, and the findings upload when `MAGEKWIK_API_KEY` is set. Every one of them must be skippable with `--offline`.
3. **Static only in v1.** Do not run `composer install`, do not boot Magento, do not execute code from the repo under test.
4. **Version logic uses `composer/semver`.** Never hand-roll constraint parsing.
5. **PHP floor is 8.1.** No syntax or functions newer than 8.1 in `src/`. The PHAR must run inside a Magento 2.4.6 project.
6. **Every check is data-driven and has fixtures.** A check without a passing and a failing fixture is not done.
7. **Messages are for a tired developer.** Each finding says what was found, where, what is expected, and how to fix it. Plain English. No em dashes in any user-facing text or docs.
8. **Do not invent matrix values.** Matrix data comes from `tools/sync-matrix.php` reading Adobe's source, then human review. If a value is unknown, leave it out and let rule 1 apply.

## Layout

```
bin/magekwik-fitcheck        entry point (also installed as `fitcheck`)
src/
  Command/                   Symfony Console commands
  Detect/                    version and stack detectors, one class per source
  Check/                     one class per check (MK001Xxx.php), all implement CheckInterface
  Data/                      matrix loader, schema validation, staleness
  Diff/                      base vs head comparison of lock and stack
  Report/                    reporters: text, markdown, json, github, gitlab, bitbucket
  Verdict/                   verdict engine
  Config/                    .magekwik-fitcheck.yml loader
  Init/                      init's setup steps: platform detection, CI files, bot configs
data/matrix.json             bundled matrix (generated, reviewed)
data/matrix.schema.json      JSON Schema for the matrix
tools/sync-matrix.php        builds matrix.json from Adobe's docs source
wrappers/github/             action.yml
wrappers/gitlab/             templates/check.yml
wrappers/bitbucket/          pipe.yml, pipe.sh, Dockerfile
tests/Unit, tests/Integration, tests/fixtures/stores/
docs/
```

## Commands

```bash
composer install
composer test            # phpunit
composer stan            # phpstan
composer cs              # php-cs-fixer dry run
composer cs:fix
composer build:phar      # box compile
composer build:docker    # docker build -t magekwik/fitcheck:dev .
bin/magekwik-fitcheck scan --working-dir=tests/fixtures/stores/os-2.4.7-p3-bad-mariadb
```

## How to work

- Small commits, one check or one detector per commit, tests in the same commit.
- Write the fixture and the failing test first.
- When a spec in `docs/` is wrong or unclear, do not stop: pick the safest reading, record it in `docs/DECISIONS.md` with the date and reason, and carry on.
- When you rely on an external fact (an API shape, a CI variable name, a platform limit), check the live docs first and note the URL in `docs/DECISIONS.md`. Facts in this pack marked "verify" have not been checked against the live source.
- Keep `docs/` in step with the code. If behaviour changes, change the doc in the same commit.
- Do not add dependencies without a line in `docs/DECISIONS.md` saying why.

## Out of scope until told otherwise

The hosted service, billing, build runners, AI fixes, the override diff (MK008), GitHub App, Forge app.
