# Launch posts

Ready-to-post copy for MageKwik FitCheck. Store-owner posts come first: plain English, no developer terms. Developer posts follow, for communities where people set the tool up themselves.

Rules for every post:

- Real facts only. The numbers come from [field-tests.md](../field-tests.md).
- Do not say "a client store" in public until the client has agreed.
- No em dashes. Write "MageKwik".
- Images are in this folder; see [README.md](README.md) for which goes where.

Links used below:

- Page: https://magekwik.com/fitcheck
- Care plans: https://magekwik.com/care-plans
- Code: https://github.com/magekwik/fitcheck
- Blog post draft: [blog-dependabot-breaks-magento.md](blog-dependabot-breaks-magento.md) (publish at https://magekwik.com/blog/why-dependabot-breaks-magento/)
- GitHub Marketplace: https://github.com/marketplace/actions/magekwik-fitcheck

---

## For store owners

### LinkedIn (store owners)

Image: `fitcheck-carousel-1.png` to `-4.png`, or `fitcheck-linkedin-1200x627.png`.

```
A routine update can take a Magento store offline. It is usually avoidable.

Your store runs on Magento plus a stack of other software: PHP, a database, a search engine. Adobe publishes exactly which versions work together for each Magento release. Updates arrive every week, and some of them move one piece to a version your Magento does not support. Everything looks fine until the next deploy, and then the store has a problem.

So I built a free check that stops those updates before they reach your live site.

MageKwik FitCheck looks at every change your developer or update tool proposes and gives one clear answer:

Safe: go ahead.
Review: someone should look first.
Blocked: this will cause trouble, and here is exactly how to fix it.

We tested it on 5 real Magento stores. It never wrongly stopped an update, and it caught 2 real problems, including one on my own store that I only found by hand three days later.

It is free, and your code never leaves your own systems.

If you own a Magento store: send this to your developer, or ask MageKwik to set it up for you.

https://magekwik.com/fitcheck

#Magento #Ecommerce #AdobeCommerce
```

### Facebook, Instagram or a newsletter (store owners)

Image: `fitcheck-carousel-1.png` or `fitcheck-linkedin-1200x627.png`.

```
Updates keep your Magento store safe. The wrong update can also take it offline.

MageKwik FitCheck checks every update against Adobe's official list of what works with your version of Magento, before it reaches your live store. One clear answer each time: Safe, Review or Blocked, with the fix.

Free to use. Send it to your developer, or let MageKwik set it up for you.

https://magekwik.com/fitcheck
```

### X or Bluesky (store owners)

Image: `fitcheck-x-1600x900.png`.

```
The wrong update can take a Magento store offline. Your tests will not always catch it.

MageKwik FitCheck checks every update against Adobe's list of what your Magento version supports, before it goes live. Safe, Review or Blocked, with the fix.

Free. https://magekwik.com/fitcheck
```

### Email to an existing customer

```
Subject: A free check that stops bad updates before they reach your store

Hi [name],

Quick one. We have released a free tool, MageKwik FitCheck, that checks every update to a Magento store before it goes live. It compares each change with Adobe's official list of what works with your Magento version, and stops the ones that would cause problems.

Your developer switches it on with one command, and nothing about your store leaves your own systems. If you would rather not think about it, reply to this email and we will set it up for you.

More here: https://magekwik.com/fitcheck

Best,
Kishore
MageKwik
```

---

## For developers

### Reddit, r/Magento

Image: `fitcheck-x-1600x900.png`.

Title:

```
I built a free CI check that blocks Magento pull requests Adobe's compatibility matrix does not support
```

Body:

```
Magento developer here (Manchester, UK). The same problem kept coming up: Renovate or Dependabot opens a green pull request that moves MariaDB, PHP or a single magento/module-* package to a version the store's Magento release does not support. Tests pass, then the deploy or the next composer install fails.

MageKwik FitCheck reads composer.lock, composer.json, Dockerfiles, Compose, CI and hosting config (including Magento Cloud), compares every version with Adobe's requirements for your exact release, and gives the pull request one verdict: Safe, Review or Blocked, with the file, the line and the fix.

How it behaves:
- Only blocks what the pull request introduces. Problems already on main are listed, never blocking.
- Never says Safe on missing data. No stack found means Review, with what to add.
- Static only: no composer install, no booting Magento, no running your code. Nothing leaves your CI runner.
- Open Source, Adobe Commerce and Mage-OS. GitHub Actions, GitLab CI and Bitbucket Pipelines.

Field tests: 23 real lock changes from 5 stores, 0 false Blocked, 2 real problems caught. The compatibility data is Adobe's own source, checked by hand against the live requirements page for all 71 releases from 2.4.4 to 2.4.9.

Setup, from the store repository:
docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 init

Demo (Renovate bumping MariaDB, blocked): https://github.com/magekwik/fitcheck-demo-github/pull/1
Code (MIT): https://github.com/magekwik/fitcheck

It is early, so false positives are exactly what I want to hear about. What should it catch next?
```

### LinkedIn (developers and agencies)

Image: `fitcheck-linkedin-1200x627.png`.

```
Renovate opens a pull request: MariaDB 10.6 to 11.6. CI is green. Magento 2.4.7-p3 only supports MariaDB 10.6.

Update bots do not read Adobe's compatibility matrix. MageKwik FitCheck does, on every pull request, and gives one verdict: Safe, Review or Blocked, with the file, the line and the fix.

It checks PHP, database, search and cache versions, the lock file against production's PHP, lock integrity, single-module updates and extension requirements. Open Source, Adobe Commerce and Mage-OS, on GitHub, GitLab and Bitbucket.

Field tests: 23 lock changes from 5 real stores, 0 false Blocked, 2 real problems caught.

Free and MIT licensed. Static only, and no code leaves your runner. One-command setup.

https://github.com/magekwik/fitcheck

#Magento #AdobeCommerce #MageOS #DevOps #OpenSource
```

### Magento community Slack or Mage-OS Discord

No image.

```
Sharing something I built, in case it helps: MageKwik FitCheck, a free open-source CI check for Magento 2 pull requests. It compares the PHP, database, search and package versions in a PR with Adobe's requirements for your exact release (Open Source, Adobe Commerce, Mage-OS) and says Safe, Review or Blocked, with the fix. Static only, runs in your own CI, nothing leaves the runner. GitHub, GitLab and Bitbucket, one-command setup.

https://github.com/magekwik/fitcheck

Feedback very welcome, especially false positives.
```

---

## Posting order

0. Publish the blog post first, so the posts can link to it as well as to the page.
1. LinkedIn, store-owner version with the carousel. It reaches the people who pay for care.
2. The next day: LinkedIn developer version, then Reddit. Stay around to answer comments.
3. Slack and Discord when you can reply to questions.
4. The customer email to existing clients any time.

Before posting a link on LinkedIn, run https://magekwik.com/fitcheck through https://www.linkedin.com/post-inspector/ so it shows the new preview image.
