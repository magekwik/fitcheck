# 08 Testing and release

## Test layers

| Layer | What | Where |
| --- | --- | --- |
| Unit | Each detector, each check, version matching, verdict engine, config loader, reporters (snapshot) | `tests/Unit` |
| Integration | Whole CLI against fixture stores, asserting verdict, exit code and finding rule ids | `tests/Integration` |
| Contract | JSON output validates against `docs/report.schema.json`; matrix validates against its schema | `tests/Contract` |
| Wrapper | Each wrapper runs in its own platform against a demo repo with a known bad PR | `magekwik/fitcheck-demo-*` repos, Phase 2 |
| Field | Real store repos, results logged by hand | `docs/field-tests.md` |

No test may use the network. Packagist and mirror responses are recorded fixtures.

## Fixture stores

Each fixture is a directory under `tests/fixtures/stores/<name>/` with a real-shape `composer.json`, a trimmed `composer.lock` (keep the metapackage, `magento/framework`, a handful of `magento/*` modules and a few third-party packages; keep the fields the tool reads), infra files, and `expected.json` (`verdict`, `rules` list).

For `check` mode a fixture has `base/` and `head/` subdirectories; the test harness passes `--base-dir` (a test-only flag that reads base files from a directory instead of Git).

Build the fixture locks from real metapackage data on mirror.mage-os.org so versions are real. Record the source version in each fixture's README line.

Minimum set:

| Fixture | Mode | Expected |
| --- | --- | --- |
| `os-2.4.7-clean` | scan | safe |
| `os-2.4.7-bad-mariadb` (compose has mariadb 11.6) | scan | blocked, MK001.unsupported |
| `os-2.4.7-renovate-mariadb-bump` (base 10.6, head 11.6) | check | blocked, introduced |
| `os-2.4.7-existing-problem` (bad on base and head) | check | review, not blocked |
| `os-2.4.8-php-drift` (CI on PHP 8.4, a package caps at 8.3) | scan | blocked, MK002 |
| `os-2.4.7-platform-drift` (`config.platform.php` differs from runtime) | scan | review, MK002.platform-drift |
| `os-2.4.7-stale-lock` (json changed, lock not) | check | blocked, MK003.stale-hash |
| `os-2.4.7-hand-edited-lock` | scan | blocked, MK003.unsatisfied |
| `os-2.4.7-to-2.4.8-upgrade` (stack not updated) | check | blocked via MK001, MK004 info present |
| `os-2.4.7-single-module-bump` (one `magento/module-*` moved) | check | blocked, MK004.partial |
| `os-2.4.7-extension-mismatch` | check | blocked, MK005.framework-mismatch |
| `os-2.4.6-eol` | scan | review, MK006.magento-eol |
| `os-2.4.7-patched-package-changed` | check | review, MK007.target-changed |
| `os-2.4.7-dependabot-no-rules` | scan | safe, MK010 info present |
| `commerce-2.4.8-cloud` (`.magento.app.yaml`, `.magento/services.yaml`) | scan | safe |
| `mageos-3.4-clean` | scan | safe, mapped to 2.4.9 |
| `unknown-version` | scan | review, MK001.unknown-version |
| `no-infra-detected` | scan | review, with the hint to add `environments:` |
| `unpinned-images` (`mariadb:latest`) | scan | review, MK001.unpinned |
| `ignored-finding` (ignore rule with reason) | scan | safe, listed under ignored |
| `expired-ignore` | scan | review |

## Quality gates in CI

- PHPUnit on PHP 8.1, 8.2, 8.3, 8.4, 8.5.
- PHPStan at the highest level that passes cleanly; never lower it to make a change pass.
- PHP-CS-Fixer (PER-CS).
- `composer audit`.
- Build the PHAR and run the integration suite against the PHAR, not only against source (`composer test:phar`; CI also runs it on PHP 8.1).
- Build the Docker image and run one fixture through it.
- Dogfood: the repo runs its own GitHub Action on a fixture.

## Release

1. Tag `vX.Y.Z` (semver; the JSON schema and CLI flags are the public API).
2. CI (`.github/workflows/release.yml`) runs the tests, builds the PHAR, runs the integration suite against it, and attaches `magekwik-fitcheck.phar` plus a SHA-256 file to the GitHub release.
3. CI pushes `ghcr.io/magekwik/fitcheck:X.Y.Z`, `:X.Y`, `:X` and, when the `DOCKERHUB_IMAGE` variable is set, the same tags for `magekwik/fitcheck-pipe` on Docker Hub. Registry names are repository variables (`IMAGE_NAME`, `DOCKERHUB_IMAGE`).
4. Move the `v1` Git tag for the GitHub Action.
5. Publish a GitLab release in the component project (mirror the repo to GitLab; the component must live there to appear in the CI/CD Catalog).
6. Update the pipe repo on Bitbucket (`pipe.yml` image tag).
7. Changelog entry in `CHANGELOG.md` (Keep a Changelog format).

Data releases are separate and more frequent: the data repo tags `data-YYYY.MM.DD`, and `data:update` reads the latest.

## Field test log

For Gate 1, run `scan` and at least one `check` on 5 real stores. For each, record in `docs/field-tests.md`: store description (no client names), Magento version, host platform, verdict, every finding, whether each finding was right, and what was missed. A false Blocked is a release blocker.
