<!-- magekwik-fitcheck -->
### FitCheck: Blocked

Magento Open Source 2.4.8-p3 · 1 error, 0 warnings · matrix data 2026-12-07

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK002 | 1 package does not allow PHP 8.4 | `.github/workflows/ci.yml:15` |

<details><summary>How to fix</summary>

**MK002** 1 package does not allow PHP 8.4. Update those packages to releases that allow PHP 8.4 (composer update &lt;package&gt; --with-all-dependencies), or run a PHP version they allow. [Docs](https://magekwik.com/fitcheck/MK002)

</details>

<sub>Checked by FitCheck VERSION. Runs in your CI; no code leaves your runner.</sub>
