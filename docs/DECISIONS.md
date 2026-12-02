# Decisions

Newest first. One entry per decision: date, decision, reason, source if it rests on an external fact.

## 2026-12-02

- **Box is not a Composer dev dependency.** `humbug/box` 4.x needs PHP 8.2 or newer, which clashes with the 8.1 floor and `config.platform.php: 8.1.0` (needed so the lock only holds packages that run on 8.1). `composer build:phar` runs `tools/box.sh`, which downloads a pinned `box.phar` (4.7.1) and checks its SHA-256 from the GitHub release. Source: https://github.com/box-project/box/releases/tag/4.7.1
- **Dependency: `justinrainbow/json-schema` ^6.4.** Needed to validate `data/matrix.json` and `docs/report.schema.json` (hard requirement in `docs/04-data.md` and `docs/08-testing-release.md`). Composer itself uses it, it supports PHP 7.2 to 8.x, and writing a JSON Schema validator by hand is riskier than one dependency.
- **PHPUnit 10.5.** The newest major that runs on PHP 8.1 (11 needs 8.2, 12 needs 8.3).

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
