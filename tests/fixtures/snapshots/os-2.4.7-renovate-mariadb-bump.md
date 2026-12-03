<!-- magekwik-fitcheck -->
### MageKwik FitCheck: Blocked

Magento Open Source 2.4.7-p3 · 1 error, 0 warnings, 4 notes · matrix data 2026-12-02

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK001 | MariaDB 11.6 is not supported by Magento 2.4.7-p3 | `docker-compose.yml:7` |

<details><summary>How to fix</summary>

**MK001** MariaDB 11.6 is not supported by Magento 2.4.7-p3. Pin the image to a supported version, or upgrade Magento first. [Docs](https://magekwik.com/fitcheck/MK001)

</details>

<details><summary>Already present on the base branch (3)</summary>

Not caused by this change. Errors here count as Review, not Blocked.

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Info | MK006 | Magento 2.4.7 standard support ends on 31 May 2027 | `composer.lock` |
| Info | MK010 | Renovate can bump database and search images past what Magento supports | `renovate.json` |
| Info | MK010 | Renovate can open PRs for Magento packages one at a time | `renovate.json` |

</details>

<details><summary>Notes (1)</summary>

- **DATA** Requirements for 2.4.7-p3 are not yet checked by hand. Compare with https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements if a finding looks wrong, and report it.

</details>

<sub>Checked by magekwik-fitcheck VERSION. Runs in your CI; no code leaves your runner.</sub>
