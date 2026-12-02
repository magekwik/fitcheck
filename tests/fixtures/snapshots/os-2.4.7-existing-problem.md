<!-- magekwik-fitcheck -->
### Magekwik FitCheck: Review

Magento Open Source 2.4.7-p3 · 1 error, 0 warnings, 2 notes · matrix data 2026-12-02

This change introduces no new problems.

<details><summary>Already present on the base branch (2)</summary>

Not caused by this change. Errors here count as Review, not Blocked.

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK001 | MariaDB 11.6 is not supported by Magento 2.4.7-p3 | `docker-compose.yml:7` |
| Info | MK006 | Magento 2.4.7 standard support ends on 31 May 2027 | `composer.lock` |

</details>

<details><summary>Notes (1)</summary>

- **DATA** Requirements for 2.4.7-p3 are not yet checked by hand. Compare with https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements if a finding looks wrong, and report it.

</details>

<sub>Checked by magekwik-fitcheck VERSION. Runs in your CI; no code leaves your runner.</sub>
