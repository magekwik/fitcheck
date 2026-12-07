# 04 Data

The matrix is the product. A wrong value produces a wrong verdict, so data has its own pipeline, schema and review step.

## Sources

| Data | Source | Notes |
| --- | --- | --- |
| System requirements per patch release | Adobe's page `experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements` | No machine-readable feed. The page's Markdown source is `help/installation/system-requirements.md` in the public `AdobeDocs/commerce-operations.en` GitHub repo. The tables themselves are HTML in included files: `help/_includes/templated/system-requirements-table.md`, `-old-releases.md`, `-alpha.md` (on-premises) and `cloud-requirements-table*.md` (Cloud) |
| Lifecycle dates | `experienceleague.adobe.com/en/docs/commerce-operations/release/planning/lifecycle-policy`; source table `help/_includes/templated/release/end-of-support-dates.md` | Published for Adobe Commerce |
| Metapackage requirements (exact `magento/*` versions and third-party constraints per release) | The store's own `composer.lock` for the current version; `https://mirror.mage-os.org` for other versions (Open Source, no Composer auth needed) | Commerce-only packages need the customer's keys; out of scope for v1 |
| Third-party module releases | `https://repo.packagist.org/p2/<vendor>/<package>.json` | Minified metadata; expand per Packagist's API docs. Use `If-Modified-Since` |
| Security advisories | Packagist security advisories API (`/api/security-advisories/`) | Optional |
| Mage-OS to upstream mapping | `extra.magento_version` on each `mage-os/product-community-edition` release in `https://repo.mage-os.org/p2/mage-os/product-community-edition.json` | 3.x tracks 2.4.9; 2.2.0 is 2.4.8-p4; 2.3.0 is 2.4.8-p5 |
| PHP end-of-life dates | `https://www.php.net/releases/states.php` (`security_support_end`) | Read at every sync |
| Prior art to cross-check | graycoreio/github-actions-magento2 `supported-version` data | Use to compare results, not as a source. Check its licence before reusing any data |

## `data/matrix.json`

Schema in `data/matrix.schema.json`. Shape:

```json
{
  "schema": 1,
  "generated": "2026-12-01",
  "lines": {
    "2.4.8": { "ga": "2025-04-08", "standard_support_ends": "2028-05-31", "extended_support_ends": null }
  },
  "versions": {
    "2.4.8-p5": {
      "line": "2.4.8",
      "released": "2026-05-12",
      "supported": {
        "php": ["8.4", "8.3"],
        "mariadb": ["11.4", "11.8"],
        "mysql": ["8.4"],
        "opensearch": ["3"],
        "elasticsearch": ["8"],
        "valkey": ["8.1"],
        "rabbitmq": ["4.3"],
        "activemq-artemis": ["2"],
        "varnish": ["8"],
        "nginx": ["1.30"],
        "composer": ["2.10"]
      },
      "cloud": { "supported": { "php": ["8.4", "8.3"] } },
      "installable": { "php": null },
      "verified": false
    }
  },
  "distributions": {
    "mage-os": { "3.4.0": "2.4.9" }
  }
}
```

Rules:

- Keys in `supported` are service ids used across the codebase. An empty array means Adobe states "not supported". A missing key means Adobe's table does not list the service for that release; checks stay silent.
- Values are strings as Adobe prints them (`"10.11"`, `"3"`, `"2.2.26+"`, `"7.17"`). Matching rules are in `03-checks.md` MK001.
- `verified: true` only after a human has compared the entry with Adobe's page. Unverified entries still work but add an info note to the report.
- The on-premises table is the default. Cloud values go in an optional `cloud.supported` block with the same shape, used when the repo has `.magento.app.yaml`.
- `lines[*]` also carries `security_only_ends` when Adobe publishes it. `TBD` and `N/A` are `null`.
- A `--` cell in Adobe's table means the service is not listed for that release, so the key is left out. Only "Not supported" becomes `[]`.
- Pre-release columns (for example `2.4.10-alpha`) are parsed but not shipped.
- An entry may carry `notes` (and `cloud.notes`): services whose value was set by an override instead of Adobe's table, each with `adobe` (what Adobe prints) and `note` (why FitCheck differs). MK001 shows both in its message, so a finding never says "Adobe does not support" when Adobe's table says otherwise.

## Overrides: `data/matrix.overrides.json`

The owner can decide that FitCheck should differ from Adobe's table for one service on one release. Each override names `version`, `table` (`on-premises` or `cloud`), `service`, `values` (what FitCheck uses; `[]` means not supported), `adobe` (what Adobe's table printed when the override was written), `reason` (shown to users, one plain sentence) and `decided` (a date). The sync applies overrides after parsing, prints them apart from the changes, and writes the `notes`. If Adobe's value later differs from `adobe`, the sync prints a `REVIEW override` line: decide whether the override still stands, then update `adobe` or remove the entry. An override for a release Adobe's table does not list stops the sync. Every override also needs a line in `docs/DECISIONS.md`.

`data/matrix.seed.json` in this pack was read from Adobe's page on 1 Dec 2026 through a summariser, for the latest and previous patch of 2.4.6 to 2.4.9. Treat it as a test aid and a cross-check for the sync tool, not as shipped data.

## `tools/sync-matrix.php`

1. Download the raw Markdown source of the requirements page and its table includes from GitHub (`--save-sources=DIR` keeps a copy; `--source-dir=DIR` reads a saved copy with no network; `--dry-run` writes nothing).
2. Parse each release line's on-premises and cloud tables, including the collapsed "earlier releases" tabs. The format is Adobe-flavoured Markdown with tab markers and HTML tables; the copies in `tests/fixtures/sources/` are the parser's test fixtures.
3. Apply `data/matrix.overrides.json`. Build `versions` entries, merge with the existing file (never drop a version that was there), keep `verified` flags where values did not change, reset to `false` where they did.
4. Fetch lifecycle dates the same way, the Mage-OS mapping from repo.mage-os.org, and PHP end of life dates from php.net. Fill `installable.php` from `data/metapackages/<version>.json` when present.
5. Validate against the schema. Fail loudly on any table the parser does not understand: a silent partial parse is the worst outcome.
6. Print a human diff. The output is committed through a PR that a person reviews against the live page.

A scheduled GitHub Action runs the sync daily in the data repo and opens a PR when something changed. That PR is also the trigger for the "release radar" in Phase 3.

## Other data files

- `data/images.json`: Docker image name to service id.
- `data/eol.json` (schema `data/eol.schema.json`): PHP security support end dates from php.net, and service end of support notes from Adobe's requirements page (service, version, date, release lines). Written by `tools/sync-matrix.php`.
- `data/metapackages/<version>.json` (for `readiness`): for each known Open Source release, the `require` map of the product metapackage and the `php` constraint of `magento/framework`, generated by `tools/sync-metapackages.php` from mirror.mage-os.org (run it before `tools/sync-matrix.php`, which copies `framework_php` into `installable.php`). `index.json` maps a `magento/framework` version to its Magento release, used when a lock has no metapackage.

## Freshness

- The loader records `generated`. If the data is older than 120 days, every report adds a warning (`DATA.stale`), which makes the best possible verdict Review.
- If the detected Magento version is newer than anything in the matrix, the report says so and suggests `data:update`.
- `data:update` downloads `matrix.json` from the data repo's latest release, validates it against the schema, and stores it in the cache. In CI the wrappers run it once per job unless `offline` is set. A failed download is not an error: fall back to bundled data and note it.

## Licence

Code: MIT. Data files: CC BY 4.0, published in `magekwik/fitcheck-data` so other tools can use and link to them. Store only the version values and dates, not Adobe's page text. Get a quick legal read on republishing the values under an open licence before launch.
