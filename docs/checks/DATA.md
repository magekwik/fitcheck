# DATA findings

Notes about the data the verdict rests on.

| Rule | Severity | When |
| --- | --- | --- |
| `DATA.stale` | warning | The matrix data is more than 120 days old. The best possible verdict is Review until it is updated |
| `DATA.unverified` | info | The values for this Magento version were generated from Adobe's documentation source and have not yet been compared with the live page by a person |
| `DATA.note` | info | Something about loading the data, for example a cached matrix that was ignored because it is invalid |
| `DATA.lock-only-base` | info | `check --base-lock` compared only `composer.lock`; stack files were not compared |

## How to fix

- Run `magekwik-fitcheck data:update`, or upgrade the tool.
- If a value looks wrong, compare it with Adobe's page (https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements) and report it. `magekwik-fitcheck matrix:show <version>` prints what the tool knows.
