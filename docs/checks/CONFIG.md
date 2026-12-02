# CONFIG findings

Notes about `.magekwik-fitcheck.yml`.

| Rule | Severity | When |
| --- | --- | --- |
| `CONFIG.ignore-expired` | warning | An ignore rule's `until` date has passed. The finding it covered is shown again, as a warning |

A configuration file that cannot be read (bad YAML, an unknown key, an ignore rule without a reason) stops the run with exit code 2 and a message naming the problem.

## How to fix

Fix the finding, or extend `until:` if the reason still holds.
