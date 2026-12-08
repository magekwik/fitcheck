<!-- magekwik-fitcheck -->
### FitCheck: Review

Magento Open Source 2.4.7-p3 · 1 error, 0 warnings, 1 note · matrix data 2026-12-07

This change introduces no new problems.

<details><summary>Already present on the base branch (2)</summary>

Not caused by this change. Errors here count as Review, not Blocked.

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK001 | MariaDB 11.6 is not supported by Magento 2.4.7-p3 | `docker-compose.yml:7` |
| Info | MK006 | Magento 2.4.7 standard support ends on 31 May 2027 | `composer.lock` |

</details>

<sub>Checked by FitCheck VERSION. Runs in your CI; no code leaves your runner.</sub>
