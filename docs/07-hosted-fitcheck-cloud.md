# 07 Hosted layer (MageKwik FitCheck Cloud)

Do not build any of this before Gate 2 in `ROADMAP.md`. It is written down now so the free CLI makes the right choices (stable JSON, API key hook, fingerprints).

## What people pay for

| Feature | Detail | Plan |
| --- | --- | --- |
| Unlimited private repos | The CLI stays open; the hosted layer counts private repos per account. One is free | Store |
| Readiness score | 0 to 100 per store for the next patch and next minor: weighted blockers from MK001, MK002, MK005 readiness, MK007 | Store |
| Release radar | When the data repo's sync PR merges (Adobe shipped a patch, or a tracked module released), re-evaluate each store from its last uploaded lock summary and alert by email or Slack with the verdict attached | Store |
| Agency dashboard | All client stores: version, support end date, readiness, open blockers, last run | Agency |
| White-label reports | Monthly PDF per store with agency logo | Agency |
| Build runs | Ephemeral container: `composer install`, `setup:upgrade`, `setup:di:compile`, Playwright smoke tests | Metered |
| AI fix PRs | Fix for a Blocked or Review finding, opened as a PR | Per fix |

## Architecture sketch

- **API:** small service (PHP or Node, pick what ships fastest), Postgres.
- **Tables:** `orgs`, `users`, `api_keys`, `stores` (one per repo id hash), `runs`, `findings` (by fingerprint), `stack_facts`, `lock_packages` (name, version, type), `alerts`, `subscriptions`.
- **Radar job:** on new matrix or Packagist data, recompute readiness for each store from stored lock packages. No repo access needed, which is why the upload includes package names and versions.
- **Billing:** Stripe subscriptions, per store and per agency bundle; metered usage for build runs and fixes.
- **Build runners (Phase 4):** Docker on Hetzner; needs repo access (deploy key or app install) and the customer's Composer credentials; sanitised DB dump optional. This is the first point where code leaves the customer's runner, so it is opt-in and documented as such.

## Onboarding per platform

| Platform | Phase 3 | Phase 4 |
| --- | --- | --- |
| GitHub | API key as a secret (and a Dependabot secret) | GitHub App: one-click install across repos, checks API, fix PRs |
| GitLab | API key as a masked CI/CD variable | Group access token or OAuth application for fix MRs |
| Bitbucket | API key as a secured repository or workspace variable | Forge app (required for new Bitbucket apps; paid Forge apps not yet supported there, so billing stays on magekwik.com) |

## Privacy position

Say it plainly on the pricing page: the free CLI sends nothing; with an API key it sends versions, package names and findings; build runs and AI fixes need code access and are opt-in. UK and EU agencies will ask. Host in the EU or UK.

## Open questions to settle with agency calls

- Would they pay per store, or want a flat agency price?
- Is the PDF report something they would forward to clients?
- Do they keep infra config in the repo? If not, is filling `environments:` once acceptable?
- Which host: Bitbucket, GitLab or GitHub? Cloud or self-managed?
