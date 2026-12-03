<!-- magekwik-fitcheck -->
### MageKwik FitCheck: Blocked

Magento Open Source 2.4.8-p3 · 2 errors, 4 warnings, 4 notes · matrix data 2026-12-02

Base branch: Magento Open Source 2.4.7-p3

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK001 | OpenSearch 2.12.0 is not supported by Magento 2.4.8-p3 | `docker-compose.yml:11` |
| Error | MK001 | MariaDB 10.6.21 is not supported by Magento 2.4.8-p3 | `docker-compose.yml:7` |
| Warning | MK001 | RabbitMQ 3.13 is not supported by Magento 2.4.8-p3 | `docker-compose.yml:15` |
| Warning | MK001 | Varnish 7.5 is not supported by Magento 2.4.8-p3 | `docker-compose.yml:17` |
| Warning | MK001 | nginx 1.26 is not supported by Magento 2.4.8-p3 | `docker-compose.yml:19` |
| Warning | MK001 | PHP 8.2 is not supported by Magento 2.4.8-p3 | `docker-compose.yml:3` |
| Info | MK004 | Release line changes from 2.4.7 to 2.4.8 | `composer.lock` |
| Info | MK004 | 2.4.8-p3 is not the latest 2.4.8 patch | `composer.lock` |
| Info | MK004 | Magento moves from 2.4.7-p3 to 2.4.8-p3 | `composer.lock` |

<details><summary>How to fix</summary>

**MK001** OpenSearch 2.12.0 is not supported by Magento 2.4.8-p3. Pin the image to a supported version, or upgrade Magento first. [Docs](https://magekwik.com/fitcheck/MK001)

**MK001** PHP 8.2 is not supported by Magento 2.4.8-p3. Run PHP 8.4 or 8.3, or upgrade Magento to a release that supports PHP 8.2. [Docs](https://magekwik.com/fitcheck/MK001)

**MK004** Release line changes from 2.4.7 to 2.4.8. Follow Adobe's upgrade guide: https://experienceleague.adobe.com/en/docs/commerce-operations/upgrade-guide/overview [Docs](https://magekwik.com/fitcheck/MK004)

**MK004** 2.4.8-p3 is not the latest 2.4.8 patch. Consider going straight to 2.4.8-p5, checking its requirements with magekwik-fitcheck matrix:show 2.4.8-p5. [Docs](https://magekwik.com/fitcheck/MK004)

**MK004** Magento moves from 2.4.7-p3 to 2.4.8-p3. Update every environment to the 2.4.8-p3 requirements before or with this change. See magekwik-fitcheck matrix:show 2.4.8-p3. [Docs](https://magekwik.com/fitcheck/MK004)

</details>

<details><summary>Notes (1)</summary>

- **DATA** Requirements for 2.4.8-p3 are not yet checked by hand. Compare with https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements if a finding looks wrong, and report it.

</details>

<sub>Checked by magekwik-fitcheck VERSION. Runs in your CI; no code leaves your runner.</sub>
