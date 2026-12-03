<!-- magekwik-fitcheck -->
### MageKwik FitCheck: Blocked

Magento Open Source 2.4.8-p3 · 1 error, 0 warnings, 1 note · matrix data 2026-12-02

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK002 | 1 package does not allow PHP 8.4 | `.github/workflows/ci.yml:15` |

<details><summary>How to fix</summary>

**MK002** 1 package does not allow PHP 8.4. Update those packages to releases that allow PHP 8.4 (composer update &lt;package&gt; --with-all-dependencies), or run a PHP version they allow. [Docs](https://magekwik.com/fitcheck/MK002)

</details>

<details><summary>Notes (1)</summary>

- **DATA** Requirements for 2.4.8-p3 are not yet checked by hand. Compare with https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements if a finding looks wrong, and report it.

</details>

<sub>Checked by magekwik-fitcheck VERSION. Runs in your CI; no code leaves your runner.</sub>
