# Video stories

Storylines for ads and short videos, one per real store in `docs/field-tests.md`. Each tells only what happened in that run. Record against a public replay (a demo repository with the same lock change), never the store's private code.

## 1. Built for the wrong PHP (thingstoall)

**Length:** 45 to 60 seconds. **Format:** screen recording with captions, voice-over optional. **Source:** field test 1.

**What really happened:** the store's first Magento 2.4.9 lock was resolved with `endroid/qr-code` 6.2.0, which requires PHP 8.5. The store runs PHP 8.4. The lock did not install, and it was found by hand three days later and fixed by pinning `endroid/qr-code` below 6.2. Run through FitCheck, that first lock is **Blocked** (`MK002`, the package named). After the fix it is **Review**, not Safe: Adobe lists only PHP 8.5 for Magento 2.4.9, so PHP 8.4 is outside the supported matrix even though Composer installs.

| # | Time | On screen | Caption / voice-over |
|---|---|---|---|
| 1 | 0 to 4 s | A Magento storefront | "A new Magento 2.4.9 store. Our own." |
| 2 | 4 to 10 s | `composer.lock` scrolling, stopping on `endroid/qr-code` 6.2.0 and its `"php": "^8.5"` | "Hidden in the lock: a QR code library that needs PHP 8.5." |
| 3 | 10 to 15 s | A terminal: `composer install` failing on PHP 8.4 | "The server runs 8.4. Install fails." |
| 4 | 15 to 19 s | Black card, white text | "We found it by hand. Three days later." |
| 5 | 19 to 30 s | The same repository with Magekwik FitCheck: red check, comment "Magekwik FitCheck: Blocked", the MK002 line | "FitCheck reads the lock on every run. Blocked: endroid/qr-code 6.2.0 needs PHP ^8.5." |
| 6 | 30 to 38 s | The fix commit, `"endroid/qr-code": "<6.2"`; the check turns green, the comment changes to Review | "Pin it. The build passes." |
| 7 | 38 to 46 s | The comment's MK001 warning: "PHP 8.4 is not supported by Magento 2.4.9. Supported: 8.5" | "But it still will not say Safe. Adobe supports 2.4.9 on PHP 8.5 only." |
| 8 | 46 to 52 s | The three-line install for GitHub, GitLab and Bitbucket | "Free. Runs in your CI. No code leaves your runner." |
| 9 | 52 to 56 s | Logo and URL | "Magekwik FitCheck. Know before you merge." |

**To record it**

1. Build a public replay repository from `tests/fixtures/stores/`: a 2.4.9 lock with `endroid/qr-code` 6.2.0, and `.magekwik-fitcheck.yml` declaring `php: "8.4"`. Push it, so `main` shows Blocked. Do not use the thingstoall repository: it is private.
2. Open a PR that pins `endroid/qr-code` to 6.1.3, record the check passing and the comment showing Review with the MK001 warning.

**Claims to keep true:** "found by hand" and "three days later" (first lock 2026-11-23, fixed 2026-11-26); Blocked before the fix and Review after, with PHP 8.4 declared; the versions above. The failure was at install, not in production: do not say the store went down. FitCheck was not running on this store then; this is a replay, so say "would have" in any written copy.
