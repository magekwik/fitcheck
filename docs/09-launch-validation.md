# 09 Launch and validation

Validation runs alongside the build. It does not gate the free tool. It gates the paid layer.

## Agency calls (start in week 1, 10 agencies)

Use the existing MageKwik outreach list. Ask for 15 minutes. From week 3, open with a live run on a demo repo.

Questions, in this order:

1. Which Git host do your client stores live on? Cloud or self-hosted?
2. Do you use Dependabot or Renovate on Magento repos? If you turned it off, why?
3. How many hours does a 2.4.x security patch release cost you per store, start to finish?
4. When did a dependency or stack change last break a client store or a pipeline? What was it?
5. Is infra config (Dockerfiles, compose, cloud YAML) in the repo, or managed elsewhere?
6. Would a single screen showing every client store's version, support end date and upgrade blockers change how you plan work?
7. If that cost £149 a month for 10 stores, who would sign it off? What would it need to do to be an easy yes?
8. Would you forward a monthly branded upgrade-readiness report to clients?

Record answers in a sheet. The signal to look for: 3 of 10 name a real cost in question 3 or 4 and say yes to a trial in question 7.

Offer for the call: a free readiness report for 3 of their client stores (they run the CLI, or share a `composer.lock`).

## Launch checklist (Phase 2)

Assets:

- [ ] Demo repos on each host with one deliberately bad bot PR showing a Blocked comment
- [ ] 60 second screen recording: bad Renovate PR, Blocked comment, fix, Safe
- [ ] One docs page per check id (what, why, how to fix), linked from every finding
- [ ] Renovate preset and Dependabot snippet for Magento
- [ ] Open data repo with the matrix JSON and schema
- [ ] `/fitcheck` landing page on magekwik.com with the three install snippets

Channels:

- [ ] GitHub Marketplace listing; GitLab CI/CD Catalog; Bitbucket pipe README and submission to the official pipes list
- [ ] magekwik.com blog: "Why Dependabot breaks Magento stores, and a free fix"
- [ ] LinkedIn (personal, MageKwik page)
- [ ] Mage-OS Discord, Magento community Slack (follow each channel's self-promotion rules)
- [ ] Magento Stack Exchange: answer existing questions about failed upgrades and bot PRs where the tool is the real answer
- [ ] PR to awesome-magento2
- [ ] Talk proposals: Meet Magento UK, MageUnconference, local meetups
- [ ] Reach out to graycoreio and Packagento maintainers: offer the open matrix data. Friendly first.

Care plan:

- [ ] Every MageKwik care plan store runs the check from day one
- [ ] Add "continuous compatibility checks on every change" to the care plan page

## Counting adoption without telemetry

The CLI sends nothing by default, so count what is public: Marketplace installs, Docker pulls (GHCR and Docker Hub), GitHub code search for `magekwik/fitcheck` in workflow files, stars, data repo traffic, docs page views. Add an opt-in `MAGEKWIK_PING=1` if a better number is needed, documented in the README.

## What would change the plan

| Signal | Response |
| --- | --- |
| Agencies say infra is never in the repo | Make `environments:` and `init` the main path; consider a tiny server-side probe script later |
| Most agencies are on self-managed GitLab or Bitbucket Data Center | Test and document those earlier |
| Nobody uses bots on Magento repos | Lead with `scan` and `readiness` (upgrade planning), not PR gating |
| graycoreio adds matrix checks | Lean on multi-host, Mage-OS, readiness and the hosted dashboard |
| Fewer than 10 repos after 6 weeks of launch | Stop before Phase 3; keep the tool as a MageKwik lead generator and care plan engine |
