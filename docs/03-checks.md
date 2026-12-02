# 03 Check specifications

Severity levels: `error` (can block), `warning` (review), `info` (shown, no effect on the verdict).

Every finding has: check id, rule id, severity, title, message, subject, location (file and line when known), fix, docs URL, and `introduced` (true when the PR caused it).

Every check needs at least one passing and one failing fixture (`08-testing-release.md`). Each check has a user-facing page in `docs/checks/` (what it means, why it matters, how to fix).

---

## MK001 Platform matrix

**Question:** does every service version the repo declares fall inside Adobe's supported list for this Magento version?

**Inputs:** Magento version, stack facts, matrix `versions[<version>].supported`.

**Logic:**

1. For each stack fact, find the supported list for its service.
2. A declared version matches a listed entry when the listed entry is a prefix on a dot boundary: listed `10.11` matches `10.11` and `10.11.6`; listed `3` matches `3.1.0`; listed `2.2.26+` means `>=2.2.26` within the same major. Implement with `composer/semver` (`~10.11.0`, `^3`, `>=2.2.26 <3`).
3. If the service has an empty supported list for this version (Adobe says "not supported"), any use is a mismatch.
4. If the service is absent from the matrix entry, emit nothing for that fact.
5. If the Magento version has no matrix entry, emit one `warning` (`MK001.unknown-version`) and stop.
6. If no PHP runtime is found anywhere, emit `MK001.no-stack` (warning) with the hint to add `environments:`. A file that cannot be parsed is `MK001.unreadable` (warning).
7. A floating tag less precise than the listed value (`opensearch:2` against `2.12`) is `MK001.imprecise` (warning): it cannot be verified.
8. Adobe Commerce on Cloud repos (`.magento.app.yaml`) are judged against the `cloud` table when the matrix has one.

**Severity defaults:**

| Service | Mismatch |
| --- | --- |
| php, mariadb, mysql, opensearch, elasticsearch | error |
| redis, valkey, rabbitmq, activemq-artemis, varnish, nginx, apache, composer | warning |
| Any service with environment hint `local` | one level lower (error becomes warning, warning becomes info) |
| Unpinned or `latest` tag | warning (`MK001.unpinned`) |

**Supported against installable.** For PHP, the matrix can also carry `installable.php` (the Composer constraint of `magento/framework` for that release, from `data/metapackages/`). When it is null, the `php` requirement of `magento/framework` in the store's own lock is used. When the declared PHP satisfies `installable` but is not in `supported`, severity is `warning` with the message "Composer will install on this PHP version, but Adobe does not list it as supported".

**Message template:**

> `mariadb` 11.6 in `docker-compose.yml` line 14 is not supported by Magento 2.4.7-p3. Supported: 10.6. Fix: pin the image to a supported version, or upgrade Magento first.

---

## MK002 PHP runtime against the lock

**Question:** will the locked packages install on the PHP versions this repo runs?

**Logic:** for each distinct PHP version from stack facts (and `config.platform.php`), test every locked package's `require.php` constraint with `composer/semver`. Also test `ext-*` requirements against `config.platform` entries when present; do not guess installed extensions.

Rule ids: `MK002.php-unsupported`, `MK002.ext-unsatisfied` (warning), `MK002.platform-drift`.

**Severity:** error when a `production`, `ci` or `unknown` (Dockerfile, base compose file) PHP version fails; warning when only `local` files or `config.platform.php` use it. A version written as `8.3` stands for any 8.3 release. Group findings by PHP version: "12 packages do not allow PHP 8.4" with the first 5 listed and the rest in JSON.

**Special case:** `config.platform.php` set to a version different from every detected runtime is a warning (`MK002.platform-drift`): the lock was resolved for a PHP the repo does not run.

---

## MK003 Lock integrity

**Question:** do `composer.json` and `composer.lock` agree, and is the lock self-consistent?

**Rules:**

- `MK003.stale-hash` (error): the lock's `content-hash` does not match the hash Composer would compute from `composer.json`. Port Composer's algorithm (`Composer\Package\Locker::getContentHash`: md5 of the JSON of a fixed set of relevant keys, sorted) and test it against real pairs. If the port cannot be made exact, fall back to: PR changes `require` or `require-dev` in `composer.json` and does not change `composer.lock` (warning).
- `MK003.unsatisfied` (error): a locked package requires `vendor/pkg` with a constraint the locked version of `vendor/pkg` does not satisfy. Take `replace` and `provide` into account. This catches hand-edited locks.
- `MK003.missing` (error): a required package is not in the lock and is not replaced or provided, and is not a platform package.
- `MK003.no-lock` (warning in `scan`): no `composer.lock` in the repo.

---

## MK004 Magento version change

**Question:** does this PR move Magento, and is the repo ready for where it lands?

**Trigger:** the detected Magento version differs between base and head.

**Rules:**

- `MK004.requirements-delta` (info, always): a table of what changed between the two matrix entries (for example PHP `8.2, 8.3` to `8.3, 8.4`).
- The stack is then judged by MK001 against the head version, so real mismatches surface there.
- `MK004.downgrade` (warning): head version is lower than base.
- `MK004.line-jump` (info): the minor line changed (2.4.7 to 2.4.8). Message points to Adobe's upgrade guide and, later, to MK008.
- `MK004.not-latest-patch` (info): the PR lands on a patch that is not the latest known patch of its line.
- `MK004.partial` (error): `magento/*` module versions in the lock do not match the set the metapackage requires (some modules moved, the metapackage did not). Compare each `magento/*` package in the lock with the exact versions in the metapackage's own `require` block, which is in the lock.

`MK004.partial` also runs when the Magento version did not change: it is the rule that catches a bot bumping a single `magento/module-*` package.

---

## MK005 Extension requirements

**Question:** do third-party Magento modules declare support for the Magento and PHP versions in use?

**Scope:** locked packages with `type` `magento2-module`, `magento2-theme`, `magento2-language`, `magento2-library` or `magento2-component`, excluding vendors `magento` and `mage-os`.

**Rules in `check`:** applied to packages added or changed by the PR.

- `MK005.no-constraint` (info): the package declares no requirement on any `magento/*` package, so compatibility is undeclared.
- `MK005.framework-mismatch` (error): the package requires `magento/framework` (or another `magento/*` package) with a constraint the locked version does not satisfy. Overlaps with MK003.unsatisfied on purpose; MK005 gives the Magento-specific message and suppresses the MK003 duplicate.

**Rules in `readiness --target=X`:** applied to every in-scope package.

- Needs the target's `magento/*` package versions. Source order: bundled `data/metapackages/<version>.json` (generated from mirror.mage-os.org, Open Source only), else network fetch from the mirror, else skip with a warning.
- For each package: does the installed version's constraints allow the target? If not, query Packagist `https://repo.packagist.org/p2/<vendor>/<package>.json` for a newer version that does. Results: `ready`, `ready-after-update (to x.y.z)`, `blocked (no compatible release)`, `unknown (private repository or no constraints)`.
- Packages not on Packagist (vendor Composer repositories that need credentials) are `unknown`. Never treat unknown as ready.
- Rule ids: `MK005.readiness-update` (warning), `MK005.readiness-blocked` (error), `MK005.readiness-unknown` (warning, grouped), `MK005.readiness-no-target-data` (warning). Readiness runs MK001, MK005 and MK006 against the target.
- Target requirements that are ranges (`magento/magento-composer-installer: >=0.4.0`) are intersected with the module's constraint, not compared as versions.

---

## MK006 Support status

**Rules:**

- `MK006.magento-eol` (warning): the Magento line's standard support end date has passed. Message includes the date and whether extended support exists.
- `MK006.magento-eol-soon` (info): standard support ends within 180 days.
- `MK006.php-eol` (warning): a production or CI PHP version is past its security support date (dates in `data/eol.json`, sourced from php.net; verify at sync time).
- `MK006.service-eol` (info): a service version Adobe's page footnotes as end of support (for example MySQL 8.0 from 30 April 2026, Elasticsearch 7.17 from 15 January 2026).

Lifecycle dates are published for Adobe Commerce. Apply them to Open Source and Mage-OS with wording that says so ("Adobe's lifecycle for this release line").

---

## MK007 Patches at risk

**Question:** did the PR change a package that local patches target?

**Detect patches from:**

- `composer.json` `extra.patches` (cweagans/composer-patches): map of package to patches.
- `extra.patches-file` pointing to a JSON file with the same shape.
- vaimo/composer-patches: `extra.patches` with its extended format, and `patches.json` (verify format against its README).
- Adobe quality patches: `m2-hotfixes/` directory and `.magento.env.yaml` `QUALITY_PATCHES` list.

**Rules:**

- `MK007.target-changed` (warning): a patched package's version changed in this PR. List the patch files. Fix: "re-apply and review; the patch may be included upstream or may no longer apply".
- `MK007.target-removed` (warning): a patched package is no longer in the lock.
- `MK007.hotfix-on-upgrade` (warning): Magento version changed and `m2-hotfixes/` is not empty.

---

## MK008 Override diff (Phase 4, do not build yet)

Custom plugins, preferences and template or layout overrides that target core files changed between two Magento versions. Needs both versions' source (mirror.mage-os.org for Open Source; the customer's own credentials for Commerce packages). Prior art to study: AmpersandHQ/ampersand-magento2-upgrade-patch-helper (LGPL-3.0: learn from it, do not copy code).

---

## MK009 Advisories and abandoned packages (optional, off by default)

- `MK009.abandoned` (info): lock entries with an `abandoned` field, only for packages added or changed by the PR.
- `MK009.advisory` (warning): `--advisories` queries Packagist's security advisories API for changed packages. Skipped with `--offline`. Composer's own `composer audit` already covers this, so keep it small.
- `MK009.unavailable` (info): the advisories API could not be reached.

Built in Phase 1 behind `--advisories`; without the flag MK009 does not run.

---

## MK010 Bot config

**Question:** will the dependency bot keep opening unsafe PRs?

**Rules:**

- `MK010.dependabot-no-magento-rules` (info): `.github/dependabot.yml` has a `composer` ecosystem entry with no `ignore` entry covering `magento/*` (and `mage-os/*`).
- `MK010.renovate-no-magento-rules` (info): Renovate config (`renovate.json`, `.renovaterc`, `.github/renovate.json`, `package.json` key) has no `packageRules` entry matching `magento/**`.
- `MK010.docker-unbounded` (info): the bot manages Docker images and has no rule limiting database or search images to supported versions.

**Fix text** links to the Magekwik preset and prints a snippet. This check is the growth loop: it is the one finding almost every repo gets on first run, and it is helpful, not annoying. Keep it `info` so it never changes a verdict.

---

## DATA and CONFIG findings

Not checks, but findings about the run itself (`docs/checks/DATA.md`, `docs/checks/CONFIG.md`): `DATA.stale` (warning), `DATA.unverified` (info), `DATA.note` (info), `DATA.lock-only-base` (info), `CONFIG.ignore-expired` (warning).

## Output order

Findings are sorted: introduced before existing, then error, warning, info, then check id. The summary line is always first:

> **Blocked** · Magento Open Source 2.4.7-p3 · 2 errors, 1 warning · matrix data 2026-11-20
