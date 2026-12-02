# Decisions

Newest first. One entry per decision: date, decision, reason, source if it rests on an external fact.

## 2026-12-02

- **Box is not a Composer dev dependency.** `humbug/box` 4.x needs PHP 8.2 or newer, which clashes with the 8.1 floor and `config.platform.php: 8.1.0` (needed so the lock only holds packages that run on 8.1). `composer build:phar` runs `tools/box.sh`, which downloads a pinned `box.phar` (4.7.1) and checks its SHA-256 from the GitHub release. Source: https://github.com/box-project/box/releases/tag/4.7.1
- **Dependency: `justinrainbow/json-schema` ^6.4.** Needed to validate `data/matrix.json` and `docs/report.schema.json` (hard requirement in `docs/04-data.md` and `docs/08-testing-release.md`). Composer itself uses it, it supports PHP 7.2 to 8.x, and writing a JSON Schema validator by hand is riskier than one dependency.
- **PHPUnit 10.5.** The newest major that runs on PHP 8.1 (11 needs 8.2, 12 needs 8.3).
- **PHPStan runs at level max on `src/` and `tools/`; tests are not analysed.** Tests read decoded JSON heavily, and typing every assertion adds noise without catching bugs. The production code keeps the highest level.
- **Matrix tables come from Adobe's templated includes.** `system-requirements.md` pulls its tables from `help/_includes/templated/system-requirements-table*.md` (on-premises) and `cloud-requirements-table*.md` (Cloud). The tables are HTML inside Markdown. `tools/sync-matrix.php` resolves the includes and parses only the `## System requirements for ...` sections; the page's PHP extension tables are out of scope. Any unknown row, header, tab or cell format stops the sync. Source: https://github.com/AdobeDocs/commerce-operations.en/blob/main/help/installation/system-requirements.md
- **`--` in Adobe's table means "not listed", not "not supported".** It appears for Valkey, ActiveMQ Artemis and Apache in releases that predate them. The service is left out of that version (checks stay silent) instead of becoming an empty list. Only the literal text "Not supported" becomes `[]`. Reason: rule 8 (do not invent values); a dash is not a statement of non-support.
- **Pre-release columns are not shipped.** `2.4.10-alpha` is parsed (so format changes still fail loudly) but left out of `matrix.json`. Only `x.y.z` and `x.y.z-pN` keys are kept.
- **Annotations are stripped from values.** `12.3 (recommended), 11.8` becomes `["12.3", "11.8"]`; `7.17/8` becomes `["7.17", "8"]`.
- **AWS rows and New Relic are skipped.** They describe managed cloud products, not services a repo declares, and their values are prose ("3.13 or latest available").
- **Cloud values live in `versions[v].cloud.supported`.** Same service map shape as `supported`, as `docs/04-data.md` asks for an optional `cloud` block with the same shape.
- **Lifecycle dates come from Adobe's end of support table,** `help/_includes/templated/release/end-of-support-dates.md`. `TBD` and `N/A` become `null`. A `security_only_ends` date is kept as well because Adobe now publishes it. Adobe's requirements page note says 2.4.6 extended support runs "through August 30, 2027" while the lifecycle table says August 31, 2027; the table is used.
- **Service end of support dates are parsed from the bold notes on the requirements page** ("MySQL 8.0 reached End of Support (EOS) on April 30, 2026" and the release lines named after it) and written to `data/eol.json`. A note the parser cannot read stops the sync.
- **PHP end of life dates come from php.net's JSON feed** `https://www.php.net/releases/states.php` (`security_support_end`). Written to `data/eol.json`.
- **Mage-OS mapping comes from Mage-OS's own metapackage metadata.** Every release of `mage-os/product-community-edition` on `https://repo.mage-os.org/p2/mage-os/product-community-edition.json` carries `extra.magento_version` (for example 2.2.0 is 2.4.8-p4). This resolves the "verify" item in `docs/02-architecture.md`: the field exists and is in every lock that contains the metapackage. The detector reads it first and falls back to `distributions.mage-os`.
- **Every generated entry is `verified: false`.** No person has yet compared the generated values with the live page. The report adds an info note for unverified entries, as `docs/04-data.md` specifies.
- **Content hash: exact port, no fallback needed.** `src/Composer/ContentHash.php` ports `Locker::getContentHash()` (md5 of `json_encode` with flags 0 of the relevant root keys plus `config.platform`, sorted by key). Composer 2.2.25, 2.8.12 and 2.9.3 hash the same way; Composer's main branch also adds `config.policy`, so both hashes are accepted when that key is present. Tested against four pairs written by Composer 2.9.3 (`tests/fixtures/content-hash/`). Source: https://github.com/composer/composer/blob/main/src/Composer/Package/Locker.php
- **Fixture locks are built from real metadata by `tools/build-fixture-locks.php`.** `magento/*` from `https://mirror.mage-os.org/p2/`, `mage-os/*` from `https://repo.mage-os.org/p2/`, everything else from `https://repo.packagist.org/p2/`. Each lock keeps the metapackage with its full real `require` block, `magento/framework`, five modules and the three libraries the framework requires (at the highest release that fits every requirer and the fixture's PHP). Infra files and `expected.json` are written by hand. Each fixture's `README.md` names its source.
- **Commerce fixture entries are cut down by hand.** Commerce packages need Adobe credentials, so `magento/product-enterprise-edition` and `magento/magento-cloud-metapackage` in `commerce-2.4.8-cloud` are shaped like the real ones but only require what the fixture holds. Everything else in that lock is real Open Source data.
- **Real packages used for scenarios:** `fooman/emailattachments-implementation-m2` 107.4.0 allows PHP up to 8.3 (PHP drift on 2.4.8); `smile/elasticsuite` 2.10.37 requires `magento/framework >=103.0.0 <103.0.6`, which 2.4.7-p3 (103.0.7-p3) cannot satisfy (extension mismatch); `magento/module-catalog` 104.0.7-p4 is the 2.4.7-p4 release (single module bump); `magento/product-community-edition` 2.4.10-alpha1 is a real pre-release that is not in the matrix (unknown version).
- **`expected.json` lists rules that must be present, not the full set.** Info findings such as `MK006.magento-eol-soon` and `DATA.unverified` depend on dates and data review, so fixtures assert `verdict`, `exit_code`, required `rules`, optional `absent` rules, `introduced` flags and the number of `ignored` entries.
- **Tests pin today's date with `FITCHECK_TODAY=2026-12-02`.** Support and staleness rules depend on the date. The variable is read by `src/Support/Clock.php` and is not a user setting.
- **Environment hints for files the spec did not name.** `Dockerfile`, `docker-compose.yml` and `compose.yaml` get the hint `unknown` and are judged at full severity (a base compose file often mirrors production). `docker-compose.override.yml`, `docker-compose.dev.yml`, `docker-compose.local.yml`, `.ddev/`, Warden `.env`, `.php-version` and `.tool-versions` are `local`. `config.platform.php` gets the hint `platform`: it is the PHP the lock was resolved for, not a runtime, so MK001 skips it and MK002 uses it for drift. Declared environments named `local`, `dev` or `development` are local, `ci`, `test` or `testing` are ci, and any other name is production.
- **Warden variable names (verify item resolved).** Checked against Warden's compose includes: `PHP_VERSION`, `COMPOSER_VERSION`, `OPENSEARCH_VERSION`, `ELASTICSEARCH_VERSION`, `REDIS_VERSION`, `VALKEY_VERSION`, `RABBITMQ_VERSION`, `VARNISH_VERSION`, and for the database `MYSQL_DISTRIBUTION` (mariadb or mysql) with `MYSQL_DISTRIBUTION_VERSION`, falling back to `MARIADB_VERSION`. A service whose `WARDEN_<SERVICE>` flag is `0` is skipped. A `.env` is only read as Warden's when it has `WARDEN_ENV_TYPE`. Source: https://github.com/wardenenv/warden/tree/main/environments/includes
- **On Adobe Commerce Cloud, service type `mysql` is MariaDB.** `.magento/services.yaml` `type: mysql:10.6` is reported as `mariadb 10.6`; `oracle-mysql` is MySQL. Source: https://experienceleague.adobe.com/en/docs/commerce-on-cloud/user-guide/configure/service/mysql
- **Percona images map to `mysql`.** Adobe does not list Percona; it is MySQL compatible and the spec lists it with the database images.
- **YAML numbers are read as written.** Symfony YAML turns an unquoted `8.10` into the float `8.1`, so detectors re-read numeric values from the source line.
- **Unresolved variables are kept as unpinned facts.** An image tag or PHP version built from a variable the tool cannot resolve (`${{ inputs.php }}`, `${DB_VERSION}` with no `.env`) becomes a fact with no version, which MK001 reports as "cannot verify" (Review), never as a pass.
- **Only local GitLab includes are read.** Remote, project and template includes need the network or credentials.
- **Directories that never hold stack config are skipped:** `.git`, `vendor`, `node_modules`, `var`, `generated`, `pub`, `app`, `lib`, `setup`, `update`, and anything deeper than five levels. `paths.exclude` adds more.
- **PHPStan skips `tools/build-fixture-locks.php`.** It is a one-off dev script over loosely shaped metadata; the rest of `tools/` stays at level max.
- **`--base-lock` without Git compares the lock only.** The base stack is assumed to be the head stack, so stack findings count as already present (Review at most) rather than as introduced (which could block on something the PR did not touch). The report says that only the lock was compared.
- **`check` falls back to the CI target branch** when no base is given: `GITHUB_BASE_REF`, `CI_MERGE_REQUEST_TARGET_BRANCH_NAME` or `BITBUCKET_PR_DESTINATION_BRANCH`, as `origin/<branch>`. Sources: https://docs.github.com/en/actions/reference/workflows-and-actions/variables, https://docs.gitlab.com/ci/variables/predefined_variables/, https://support.atlassian.com/bitbucket-cloud/docs/variables-and-secrets/
- **A missing base ref is a usage error (exit 2)** with the `git fetch` command to run, never a silent scan.
- **Generated matrix against `data/matrix.seed.json`** (seed read 2026-12-01; generated 2026-12-02 from Adobe's source). Adobe's source wins:
  - `2.4.7-p10` `elasticsearch`: seed `["7.17", "8"]`, Adobe `["8"]`.
  - `2.4.9` `installable.php`: seed `~8.3.0||~8.4.0||~8.5.0`; generated from `data/metapackages/2.4.9.json` (mirror.mage-os.org) once that file exists, otherwise null.
  - All other values in the 7 seed versions match exactly. All six seed lifecycle lines match.
  - The generated file adds 64 versions the seed did not have (2.4.4 to 2.4.8 earlier patches, plus 2.4.4-p17, 2.4.4-p18, 2.4.5-p16, 2.4.5-p17), a `cloud` block for all 71 versions and `security_only_ends` dates.
  - Mage-OS: every seed mapping matches; generated adds 1.0.0 to 1.3.1, 2.1.0, 2.2.1, 2.2.2, 3.6.0, 4.0.0 and 4.1.0.

## 2026-12-01

- **Build now, validate in parallel.** Worst case the free tool is a lead generator for Magekwik. The paid layer waits for Gate 2.
- **One PHP CLI, three thin wrappers.** Replaces the earlier idea of a TypeScript GitHub Action. One core serves GitHub, GitLab, Bitbucket and local use, and `composer/semver` gives exact Composer behaviour.
- **PHP floor 8.1.** The PHAR must run inside a Magento 2.4.6 project (Adobe lists PHP 8.2 and 8.1 for 2.4.6-p15).
- **Matrix keyed by exact patch version.** Adobe's requirements change between patches of one line (for example 2.4.7-p9 lists MariaDB 10.11; 2.4.7-p10 lists 10.11 and 11.8). Source: Adobe system requirements page.
- **Supported and installable are separate.** Adobe lists PHP 8.5 for 2.4.9 while the framework's Composer constraint also allows 8.3 and 8.4. Not-supported-but-installable is a warning.
- **Most checks run offline from the store's own `composer.lock`,** which contains the metapackage's requirements.
- **GitHub comments use the built-in token with `pull-requests: write`.** Dependabot-triggered runs get a read-only token by default; the `permissions` key raises it. Source: GitHub docs, "Troubleshooting failures when Dependabot triggers existing workflows".
- **GitLab comments need a project access token.** The CI job token can only read merge request notes. Source: GitLab docs, "CI/CD job token". No-token path is the Code Quality report.
- **Bitbucket no-token path is Code Insights through the Pipelines proxy.** Source: Atlassian docs, "Code insights".
- **Bitbucket paid integration will be a Forge app, later.** New Bitbucket Cloud apps must be Forge; Connect end of support is 31 January 2027; paid Forge apps are not yet supported on Bitbucket. Source: Atlassian developer community announcement.
- **Override diff (MK008) is Phase 4.** It needs both Magento versions' source.
- **MK010 (bot config) stays `info`.** It is the growth loop and must never change a verdict.
- **Agencies are the first paying audience; private repos beyond the first are a paid feature,** enforced by the hosted layer, not by the CLI.
- **Name: Magekwik FitCheck.** Free tool is Magekwik FitCheck, paid layer is Magekwik FitCheck Cloud, binary is `magekwik-fitcheck` with `fitcheck` as a short alias. Always write the full name with Magekwik in front. PatchPilot was dropped because a patch management product already uses it. Trademark and domain checks for FitCheck are still to do.

## Open

- Exact port of Composer's content-hash algorithm, or the fallback rule (MK003).
- Whether Mage-OS locks carry `extra.magento_version`.
- Bitbucket pipe `category` value; Code Insights field limits.
- GitLab Code Quality report format details.
- Licence terms of graycoreio's supported-version data (cross-check only until known).
