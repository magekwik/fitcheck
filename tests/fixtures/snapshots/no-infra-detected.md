<!-- magekwik-fitcheck -->
### Magekwik FitCheck: Review

Magento Open Source 2.4.7-p3 · 0 errors, 1 warning, 2 notes · matrix data 2026-12-02

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Warning | MK001 | No PHP runtime found in the repo |  |
| Info | MK006 | Magento 2.4.7 standard support ends on 31 May 2027 | `composer.lock` |

<details><summary>How to fix</summary>

**MK001** No PHP runtime found in the repo. Run init once, from the repository root on a machine with your local stack (Warden or DDEV), and commit what it writes: docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 init. Or declare what production runs in .magekwik-fitcheck.yml yourself:

```yaml
environments:
  production:
    php: "8.3"
    mariadb: "10.11"
    opensearch: "2.19"
``` [Docs](https://magekwik.com/fitcheck/MK001)

**MK006** Magento 2.4.7 standard support ends on 31 May 2027. Plan the upgrade to the next release line now. [Docs](https://magekwik.com/fitcheck/MK006)

</details>

<details><summary>Notes (1)</summary>

- **DATA** Requirements for 2.4.7-p3 are not yet checked by hand. Compare with https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements if a finding looks wrong, and report it.

</details>

<sub>Checked by magekwik-fitcheck VERSION. Runs in your CI; no code leaves your runner.</sub>
