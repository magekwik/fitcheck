# Magekwik FitCheck GitHub Action

Checks Magento 2 dependency and stack changes against Adobe's compatibility matrix and gives every pull request one verdict: Safe, Review or Blocked.

```yaml
name: Magekwik FitCheck
on: pull_request
permissions:
  contents: read
  pull-requests: write   # for the sticky comment; without it the report is in the job summary
jobs:
  fitcheck:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v7
      - uses: magekwik/fitcheck@v1
        with:
          fail-on: blocked
```

Or let `init` add it for you, with the config your store needs, from the repository root:

```bash
docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 init
```

See [docs/setup.md](https://github.com/magekwik/fitcheck/blob/main/docs/setup.md).

The action fetches the base branch itself when it is missing, so `fetch-depth: 0` is not needed.

## What you get

- The text report in the step log.
- Annotations on the changed files (GitHub shows up to 10 per level per step; the rest are in the summary).
- The Markdown report in the job summary.
- One sticky PR comment, updated on every push. Safe PRs without an earlier comment get none.
- Outputs `verdict`, `errors`, `warnings`, `introduced-errors`.

## Inputs

| Input | Default | Meaning |
| --- | --- | --- |
| `fail-on` | `blocked` | `blocked`, `review` or `never` |
| `working-directory` | `.` | Magento project directory inside the repo |
| `command` | `check` | `check` compares with the base (scans outside a PR); `scan` reports the repo as it stands |
| `comment` | `true` | Post or update the sticky comment |
| `base-ref` | PR base | Base to compare with |
| `args` | | Extra flags, for example `--strict --advisories` |
| `github-token` | `github.token` | Token for the comment |

## Dependabot and fork PRs

Workflows triggered by Dependabot get a read-only `GITHUB_TOKEN` unless the workflow sets `permissions: pull-requests: write` (as above). Fork PRs always get a read-only token. In both cases the comment is skipped with one notice line and the report stays in the job summary and annotations. The verdict and exit code are never affected.

## Privacy

Runs in your runner. No code leaves it. See the main README for the only network calls the tool makes.
