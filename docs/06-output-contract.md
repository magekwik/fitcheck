# 06 Output contract

The JSON report is a public contract. The hosted layer, the wrappers and other people's tools depend on it. Changes are additive within `schema: 1`; anything breaking bumps the schema number.

## JSON (`--reporter=json`, `--output=report.json`)

```json
{
  "schema": 1,
  "tool": { "name": "magekwik-fitcheck", "version": "1.0.0" },
  "generated_at": "2026-12-01T22:30:00Z",
  "mode": "check",
  "verdict": "blocked",
  "summary": { "errors": 2, "warnings": 1, "infos": 3, "introduced_errors": 2 },
  "magento": {
    "edition": "open-source",
    "version": "2.4.7-p3",
    "distribution_version": null,
    "base_version": "2.4.7-p3",
    "detected_from": "magento/product-community-edition"
  },
  "data": { "matrix_generated": "2026-11-20", "matrix_source": "bundled", "stale": false },
  "stack": [
    {
      "service": "mariadb",
      "version": "11.6",
      "source_file": "docker-compose.yml",
      "line": 14,
      "environment": "local",
      "change": { "type": "changed", "from": "10.6" }
    }
  ],
  "lock": {
    "packages": 412,
    "changed": [
      { "name": "acme/module-x", "type": "magento2-module", "from": "3.1.0", "to": "3.2.0" }
    ]
  },
  "findings": [
    {
      "check": "MK001",
      "rule": "MK001.unsupported",
      "severity": "error",
      "introduced": true,
      "title": "MariaDB 11.6 is not supported by Magento 2.4.7-p3",
      "message": "mariadb 11.6 in docker-compose.yml line 14 is not supported by Magento 2.4.7-p3. Supported: 10.6.",
      "subject": { "type": "service", "name": "mariadb", "found": "11.6", "expected": ["10.6"] },
      "location": { "file": "docker-compose.yml", "line": 14 },
      "fix": "Pin the image to a supported version, or upgrade Magento first.",
      "docs_url": "https://magekwik.com/fitcheck/MK001",
      "fingerprint": "sha256 of check+rule+subject+file, stable across runs"
    }
  ],
  "ignored": [
    { "check": "MK001", "service": "nginx", "reason": "Managed by host" }
  ]
}
```

The full schema is `docs/report.schema.json`; `tests/Contract/ReportSchemaTest.php` validates every fixture's report against it.

Notes:

- `verdict`: `safe`, `review` or `blocked`.
- `mode`: `check`, `scan` or `readiness`. Readiness reports add `target` and a `readiness` object (`target`, `target_requirements`, `modules` counts by status, and one entry per third-party module with `status` `ready`, `ready-after-update`, `blocked` or `unknown`).
- `stack[].version` is `null` when the tag is unpinned or uses a variable that could not be resolved; `stack[].raw` is the value as written. `stack[].environment` is `ci`, `local`, `production`, `unknown` (a Dockerfile or base compose file) or `platform` (`config.platform.php`, not a runtime).
- `lock.changed[].change` is `added`, `removed` or `changed`.
- `findings[].check` is `MK001` to `MK010`, or `DATA` (notes about the matrix data) and `CONFIG` (for example an expired ignore rule). `findings[].details` holds extra data such as the full package list of a grouped finding.
- `ignored[]` lists the ignore rule (`check`, `rule`, `service`, `package`, `file`, `reason`, `until`) and the finding it hid (`finding`, `title`, `fingerprint`).
- In `scan` and `readiness`, `introduced` is `false` for every finding (there is no PR) and every error counts.
- `fingerprint` lets the hosted layer and GitLab track a finding across runs.
- No file contents, no secrets, no environment variables appear in the report.
- `lock.changed` lists names and versions only.

## Markdown (PR comment and job summary)

```markdown
<!-- magekwik-fitcheck -->
### FitCheck: Blocked

Magento Open Source 2.4.7-p3 · 2 errors, 1 warning · matrix data 2026-11-20

| | Check | Finding | Where |
| --- | --- | --- | --- |
| Error | MK001 | MariaDB 11.6 is not supported. Supported: 10.6 | `docker-compose.yml:14` |
| Error | MK002 | 3 packages do not allow PHP 8.4 | `.github/workflows/ci.yml:22` |
| Warning | MK007 | 2 patches target `magento/module-quote`, which changed | `composer.json` |

<details><summary>How to fix</summary>

**MK001** Pin the image to a supported version, or upgrade Magento first. [Docs](https://magekwik.com/fitcheck/MK001)

</details>

<details><summary>Already present on the base branch (1)</summary>
...
</details>

<sub>Checked by FitCheck 1.1.1. Runs in your CI; no code leaves your runner.</sub>
```

Safe is a single line: `FitCheck: Safe · Magento Open Source 2.4.7-p3 · matrix data 2026-11-20`. When there are notes (info findings) or ignored findings, they follow in one collapsed `<details>` block, so a Safe PR stays quiet.

Bitbucket shows HTML in comments as plain text, so its comment uses plain Markdown: the marker is a link reference definition, `[//]: # (magekwik-fitcheck)`, which renders as nothing; each `<details>` block becomes a bold label (`**How to fix**`) with its content below; the footer is in italics instead of `<sub>`. Comments that carry either marker are treated as the sticky comment, so comments from 1.1.1 and earlier are updated, not duplicated.

In `check` mode the main table holds what the PR introduced; when that is nothing, the comment says "This change introduces no new problems." Notes about the data (`DATA` info findings) go in a collapsed Notes block.

Limit the table to 20 rows and say how many more are in the JSON artifact. The Markdown is cut at 60,000 characters with a note, below GitHub's 65,536 character comment limit. The GitLab and Bitbucket limits are still to verify in Phase 2 with the platform reporters.

`--reporter=markdown:summary.md` (or `--reporter=markdown --output=summary.md`) writes it to a file.

## Text (terminal)

Same content, plain, coloured when the terminal supports it. Respect `NO_COLOR`.

## Exit codes

| Code | Meaning |
| --- | --- |
| 0 | Safe, or Review without `--fail-on=review`, or anything with `--fail-on=never` |
| 1 | Blocked, or Review with `--fail-on=review` |
| 2 | Usage or configuration error |
| 3 | Internal error |

## Upload (Phase 3)

`POST https://api.magekwik.com/v1/runs` with `Authorization: Bearer $MAGEKWIK_API_KEY`, body = the JSON report plus:

```json
{
  "repo": { "host": "github", "id_hash": "sha256 of the remote URL", "private": true },
  "ref": { "pr": 123, "base": "main", "head_sha": "abc123" }
}
```

Timeout 5 seconds, one retry, never affects the exit code. `--dry-run-upload` prints the body and sends nothing.
