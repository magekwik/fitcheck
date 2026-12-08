# Blog post: Why Dependabot breaks Magento stores, and a free fix

For magekwik.com/blog. Facts come from [field-tests.md](../field-tests.md), [demo-repos.md](../demo-repos.md) and the 1.1.3 changelog. Do not name the client store. No em dashes.

- Slug: `/blog/why-dependabot-breaks-magento/`
- Meta description (155 characters max): `Update bots don't read Adobe's compatibility matrix. Here's how a green pull request breaks a Magento store, and a free CI check that stops it.`
- Image: `fitcheck-link-preview-1200x630.png`
- Calls to action: https://magekwik.com/fitcheck and https://github.com/magekwik/fitcheck

---

## Why Dependabot breaks Magento stores, and a free fix

Update bots are good for a Magento store. Dependabot and Renovate open a pull request every time something in your stack has a new version, and most of those pull requests are exactly what you want: security fixes, bug fixes, nothing to think about.

A few of them aren't. A few move one piece of the stack to a version your Magento release doesn't support, and nothing in the pull request tells you.

### What a bad update looks like

Here is a real one, from the demo repository I keep for this. The store runs Magento Open Source 2.4.7-p3. Renovate opens a pull request that moves the database image in `docker-compose.yml` from MariaDB 10.6 to 11.6.

CI is green. The diff is one line. It looks like every other update the bot has sent this month.

But Adobe's system requirements for 2.4.7-p3 list MariaDB 10.6 only. Merge it, and the store is running on a database Adobe never tested with that release. Sometimes that fails on the next deploy. Sometimes it fails three weeks later, on a reindex or a checkout edge case, and nobody connects it to a database bump.

The bot can't know any of this. It reads version numbers, not Adobe's compatibility table.

### It isn't only the database

The same thing happens in places that are harder to see:

- **PHP in the lock file.** A package in `composer.lock` can need a newer PHP than production runs. On my own store, `endroid/qr-code` 6.2.0 needed PHP 8.5 while the server ran 8.4. The lock didn't install on the server, and I found it by hand three days later.
- **A stale lock.** `composer.json` changes and `composer.lock` doesn't. On a store I tested, one commit in an upgrade series did exactly that, and `composer validate` confirmed it.
- **One Magento module on its own.** A bot moves a single `magento/module-*` package instead of the whole release. Magento modules are released together and expect each other's versions.
- **Search engines and services that went out of support.** Adobe's table can still list a service whose own support has ended. Elasticsearch 7.17 reached end of support on 15 January 2026, so a store on 2.4.7-p5 to p10 should be on OpenSearch, whatever the table says.

None of these fail a unit test. All of them fail in production.

### What I built: FitCheck

FitCheck is a free check that runs in your CI on every pull request. It reads the files in your repository (`composer.lock`, `composer.json`, Dockerfiles, Compose, CI config, Magento Cloud's `.magento.app.yaml` and `services.yaml`, Warden and DDEV), works out which Magento release you run, and compares every version it finds with Adobe's requirements for that exact release.

Then it gives the pull request one verdict:

- **Safe:** nothing this change introduces breaks the requirements.
- **Review:** something needs a person to look, or FitCheck couldn't find enough to be sure.
- **Blocked:** this change introduces a problem, with the file, the line and the fix.

On the demo pull request above, it says: *MariaDB 11.6 is not supported by Magento 2.4.7-p3. Pin the image to a supported version, or upgrade Magento first.*

### Rules it keeps

A check like this is only useful if you can trust it, so it follows a few rules:

- **It only blocks what the pull request introduces.** A problem that's already on your main branch is listed, but it never blocks someone else's change.
- **It never says Safe when it doesn't know.** If it can't find your PHP version or your Magento release, the answer is Review, with what to add.
- **It's static.** It doesn't run `composer install`, boot Magento or execute anything from your repository. Your code never leaves your CI runner.
- **The data is checked by a person.** The compatibility data comes from Adobe's own source, and I've compared all 71 releases from 2.4.4 to 2.4.9 against Adobe's live requirements page by hand. Where FitCheck deliberately differs from Adobe's table, as with Elasticsearch, the report says so and says why.

It covers Magento Open Source, Adobe Commerce, Adobe Commerce on Cloud and Mage-OS, on GitHub, GitLab and Bitbucket.

### Does it cry wolf?

Before release I ran it on 5 real Magento stores: 23 real lock changes and a scan of each store. It never blocked a change that was fine, and it caught 2 real problems: the PHP 8.5 package on my own store and the stale lock file on another.

### Set it up

From the store's repository, with Docker, no PHP needed:

```
docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 init
```

`init` writes a small config file with your production versions and adds the CI step for your Git host. Commit both, and the next pull request gets a verdict.

If you use Renovate, the [Magento preset](https://github.com/magekwik/renovate-config-magento) helps from the other side: it upgrades Magento as a whole and keeps PHP, database and search images on supported versions, so fewer bad pull requests get opened in the first place.

### Free, and staying free

FitCheck is open source under the MIT licence, and the compatibility data is open too. The code is at [github.com/magekwik/fitcheck](https://github.com/magekwik/fitcheck) and the details are on [magekwik.com/fitcheck](https://magekwik.com/fitcheck).

If you'd rather not set it up yourself, [MageKwik can do it for you](https://magekwik.com/care-plans). And if it ever blocks something it shouldn't, tell me: false positives are the bug I most want to hear about.
