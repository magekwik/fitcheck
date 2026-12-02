# 01 Product brief

## One line

A Magento-aware compatibility check that runs on every pull request and says Safe, Review or Blocked.

## Problem

Generic dependency bots do not know Magento's compatibility matrix. Adobe publishes a table of the only combinations it supports (PHP, MariaDB, MySQL, OpenSearch, Valkey, RabbitMQ, Varnish, Composer) for each patch release, and it changes between patches of the same line. A bot bumps `mariadb:10.6` to `11.6` and the store fails at boot. A developer finds out after merging, or during a long upgrade project.

## Who it is for

| Audience | What they want | What they pay for (later) |
| --- | --- | --- |
| Magento agencies (first paying audience) | Stop bad bumps reaching client stores; see all clients on one screen | Agency dashboard, white-label reports, alerts |
| In-house store teams | A gate on PRs; know how far they are from the next version | Readiness score, release radar |
| Freelancers | A quick sanity check | Mostly the free tier |

## What exists already (checked 1 Dec 2026)

| Tool | What it does | Gap |
| --- | --- | --- |
| Dependabot, Renovate | Version bump PRs | No Magento knowledge |
| Adobe Upgrade Compatibility Tool | Report of code issues for a target version | Adobe Commerce only; CLI report, no PR gate |
| graycoreio/github-actions-magento2 `supported-version` | Computes the supported services matrix for CI | A building block, GitHub only |
| graycoreio MageCheck Store | Unit tests, coding standard, PHPStan, boot smoke test for a store | GitHub only; its docs describe no check of dependency or stack changes against the matrix, and no PR verdict |
| lbajsarowicz/github-action-magento-extension | Checks one extension against Magento releases | Extension level, not store level |
| SamJUK/magento-compatability | Test harness across every version and service combo | A public matrix, not your repo |
| Packagento | Composer marketplace with per-module compatibility badges and an MCP server | Per-module data; watch closely |
| Ampersand upgrade patch helper | Lists overrides that clash with changed core files | Manual CLI during upgrades |

The closest rival is MageCheck Store. It could add matrix checks, so speed and multi-platform support matter.

## Position

- **Store level, not extension level.** We read the whole repo.
- **Change aware.** We judge the diff in a PR, including bot PRs.
- **Every Git host.** GitHub, GitLab, Bitbucket, or any CI through Docker or a PHAR.
- **Every distribution.** Open Source, Adobe Commerce, Mage-OS.
- **Private by design.** Runs in the customer's runner.

## Business model

Open core.

| Plan | Price (to test) | Includes |
| --- | --- | --- |
| Free | £0 | CLI, all static checks, unlimited public repos, 1 private repo |
| Store | £29/month per store | Unlimited private repos, readiness score, release radar, alerts, 10 build runs a month |
| Agency | £149/month for 10 stores, then £12 per extra store | Store plan plus dashboard, white-label reports, 60 build runs a month |
| AI fixes | £15 per accepted fix PR, or 10 for £99 | Fix PRs for Blocked and Review findings |

Private repo gating is enforced by the hosted layer (an API key is needed for the second private repo), not by the open-source CLI refusing to run. In Phase 1 and 2 nothing is gated.

## Names

- Free tool: Magekwik FitCheck. Binary `magekwik-fitcheck`, with `fitcheck` as a short alias.
- Paid layer: Magekwik FitCheck Cloud.
- Always use the full name with Magekwik in front: the tool is the company's top of funnel, and "fit check" alone is a common phrase that is hard to search for.
- Trademark and domain checks for FitCheck are still to do. Fallbacks: Magekwik Guard, Magekwik SafeBump.
- Avoid "Magento" in a product name that could look official. Always carry the "not affiliated with Adobe" line.

## Success measures

- Phase 1: correct verdict on 5 real stores, zero false Blocked.
- Phase 2: 50 repos or 10 agencies using the free tool.
- Phase 3: 5 paying agencies, £1,500 MRR.
- Always: every false Blocked reported by a user is fixed or explained within 48 hours. Trust is the product.

## Risks

| Risk | Mitigation |
| --- | --- |
| Wrong Safe breaks a store | Rule: never Safe on missing data; matrix from Adobe's source with human review; field tests |
| Wrong Blocked gets the tool removed | Ignore rules with reasons; severity defaults tuned on real repos; fast fixes |
| Infra is not in the repo | `environments:` block in config; `init` asks for it; Review (not Safe) when nothing is detected |
| Small market | Keep costs near zero; treat as care plan engine and lead generator first |
| graycoreio or Adobe ships the same | Ship fast; cover Bitbucket and GitLab; cover Mage-OS |
| Time | Phase gates; no paid build before Gate 2 |
