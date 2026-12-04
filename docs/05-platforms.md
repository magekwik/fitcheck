# 05 Platforms

One CLI, three thin wrappers. A wrapper does four things: makes the base ref available, runs `magekwik-fitcheck check`, passes platform variables through, and nothing else. All logic lives in the CLI's platform reporters.

Facts below were checked against vendor docs on 1 Dec 2026, and the "verify" items again on 2 Dec 2026 with the URLs in `DECISIONS.md` (Phase 2). Check them again before each release; platform details move.

All three platform reporters are in the CLI (`--reporter=github|gitlab|bitbucket|auto`), tested against recorded API exchanges. The wrappers in `wrappers/` call the image's `fitcheck-ci` entrypoint, which makes the base ref available and runs `check` (or `scan` outside a PR).

## Shared reporter behaviour

- Every platform has a **no-token path** that shows the verdict without extra setup, and a **comment path** used when a token with enough rights is present.
- Comments are **sticky**: the reporter finds its previous comment by a hidden marker (`<!-- magekwik-fitcheck -->`, or `[//]: # (magekwik-fitcheck)` on Bitbucket, which shows HTML as text) and updates it, so a PR never collects more than one.
- When the verdict is Safe and there are no findings, the comment is one line. Bot noise loses installs.
- Reporter failures (no rights, API down) never change the exit code. Print a one-line notice and carry on.

## GitHub

**Wrapper:** `wrappers/github/action.yml`, copied to the repo root for the Marketplace: a Docker container action that uses the prebuilt image (faster than building a Dockerfile on every run) with the `fitcheck-ci` entrypoint. The YAML below was the plan; the shipped file adds `command`, `comment`, `base-ref`, `args` and outputs.

```yaml
name: MageKwik FitCheck
description: Checks Magento 2 dependency and stack changes against Adobe's compatibility matrix.
branding:
  icon: shield
  color: orange
inputs:
  fail-on:
    description: blocked, review or never
    default: blocked
  working-directory:
    default: .
  github-token:
    default: ${{ github.token }}
  api-key:
    description: Optional MageKwik API key (hosted features)
    required: false
runs:
  using: docker
  image: docker://ghcr.io/magekwik/fitcheck:1
  args:
    - check
    - --reporter=github
    - --fail-on=${{ inputs.fail-on }}
    - --working-dir=${{ inputs.working-directory }}
  env:
    GITHUB_TOKEN: ${{ inputs.github-token }}
    MAGEKWIK_API_KEY: ${{ inputs.api-key }}
```

**Base ref:** on `pull_request` events use `GITHUB_BASE_REF` (`origin/<base>`). The user's checkout needs `fetch-depth: 0`, or the reporter runs `git fetch --depth=1 origin <base>` itself. Inside a container action the workspace is owned by another user: run `git config --global --add safe.directory "$GITHUB_WORKSPACE"` first.

**No-token path:** write the Markdown report to `$GITHUB_STEP_SUMMARY`; emit workflow commands (`::error file=...,line=...::message`) so findings show as annotations on the diff; the job's pass or fail is the check status.

**Comment path:** `POST /repos/{owner}/{repo}/issues/{number}/comments` (or `PATCH` to update), PR number from the event payload at `GITHUB_EVENT_PATH`. Needs `pull-requests: write`.

**Dependabot PRs:** workflows triggered by Dependabot get a read-only `GITHUB_TOKEN` by default and only see Dependabot secrets. The `permissions` key in the workflow raises the token's access, so the README snippet sets `pull-requests: write`. If the comment call returns 403, fall back to the summary without failing. `MAGEKWIK_API_KEY` must be added as a Dependabot secret as well as an Actions secret; document this.

**Fork PRs:** token is read-only; summary and annotations only.

**Marketplace:** `action.yml` in the repo root, unique name, release tagged and published to the Marketplace from the release page. Keep a moving `v1` tag.

## GitLab

**Wrapper:** a CI/CD component in `templates/check.yml`, published to the CI/CD Catalog (project set as a catalog resource, then a release). `wrappers/gitlab/` in this repo is the whole component project; the template below was the plan, the shipped one is `wrappers/gitlab/templates/check.yml` (it runs the image's `fitcheck-ci` entrypoint and also runs on the default branch for the Code Quality baseline).

```yaml
spec:
  inputs:
    stage:
      default: test
    fail-on:
      default: blocked
    image-tag:
      default: "1"
    working-directory:
      default: "."
---
magekwik-fitcheck:
  stage: $[[ inputs.stage ]]
  image:
    name: ghcr.io/magekwik/fitcheck:$[[ inputs.image-tag ]]
    entrypoint: [""]
  rules:
    - if: $CI_PIPELINE_SOURCE == "merge_request_event"
  script:
    - git fetch origin "$CI_MERGE_REQUEST_DIFF_BASE_SHA" --depth=1 || git fetch origin "$CI_MERGE_REQUEST_TARGET_BRANCH_NAME"
    - magekwik-fitcheck check --base-ref="$CI_MERGE_REQUEST_DIFF_BASE_SHA" --reporter=gitlab --fail-on="$[[ inputs.fail-on ]]" --working-dir="$[[ inputs.working-directory ]]"
  artifacts:
    when: always
    reports:
      codequality: gl-code-quality-report.json
```

Users include it with:

```yaml
include:
  - component: gitlab.com/magekwik/fitcheck/check@1
```

**No-token path:** write `gl-code-quality-report.json` in GitLab's Code Quality format (array of objects with `description`, `check_name`, `fingerprint`, `severity`, `location.path`, `location.lines.begin`). It shows in the merge request widget. Severity map: error to `critical`, warning to `major`, info to `info`. Checked against GitLab's Code Quality docs on 2 Dec 2026: a single JSON array, paths without `./`. Findings without a file are anchored to `composer.json` line 1. Also print the text report to the job log.

**Comment path:** the CI job token can only read merge request notes, not create them. Posting needs a project or group access token with `api` scope, supplied as a masked CI/CD variable `MAGEKWIK_GITLAB_TOKEN`. API: `POST /projects/:id/merge_requests/:iid/notes`, update with `PUT .../notes/:note_id`, using `CI_API_V4_URL`, `CI_PROJECT_ID`, `CI_MERGE_REQUEST_IID`. Without the token, skip silently after one notice line.

**Self-managed GitLab:** works as long as the runner can pull the image. Components are generally available from GitLab 17.0 (`$CI_SERVER_FQDN` from 16.10). For instances before 15.11, `wrappers/gitlab/legacy/magekwik-fitcheck.gitlab-ci.yml` is a plain template configured with CI/CD variables.

## Bitbucket Cloud

**Wrapper:** a Pipe: a public Docker image whose entrypoint is `pipe.sh`, plus `pipe.yml` metadata and a README in Atlassian's required layout (name, description, YAML Definition, Variables, Details, Prerequisites, Examples, Support). `wrappers/bitbucket/` is the whole pipe repository; the sketches below were the plan, the shipped `pipe.sh` is POSIX `sh` and calls `fitcheck-ci`.

`pipe.yml`:

```yaml
name: MageKwik FitCheck
image: magekwik/fitcheck-pipe:1.0.0
category: Code quality
description: Checks Magento 2 dependency and stack changes against Adobe's compatibility matrix.
repository: https://bitbucket.org/magekwik-hq/fitcheck-pipe
maintainer:
  name: MageKwik
  website: https://magekwik.com
vendor:
  name: MageKwik
  website: https://magekwik.com
tags:
  - magento
  - composer
  - dependencies
variables:
  - name: FAIL_ON
    default: 'blocked'
  - name: WORKING_DIR
    default: '.'
```

`Code quality` is one of Atlassian's allowed categories (checked 2 Dec 2026).

`pipe.sh` (sketch):

```bash
#!/usr/bin/env bash
set -euo pipefail
git config --global --add safe.directory "$BITBUCKET_CLONE_DIR"
BASE="${BITBUCKET_PR_DESTINATION_BRANCH:-}"
if [ -n "$BASE" ]; then
  git fetch origin "$BASE" --depth=1 || true
  exec magekwik-fitcheck check --base-ref="origin/$BASE" --reporter=bitbucket \
    --fail-on="${FAIL_ON:-blocked}" --working-dir="${WORKING_DIR:-.}"
fi
exec magekwik-fitcheck scan --reporter=bitbucket --fail-on="${FAIL_ON:-blocked}" --working-dir="${WORKING_DIR:-.}"
```

Usage, two ways (both supported by Bitbucket): `pipe: docker://magekwik/fitcheck-pipe:1` or, with the pipe repo hosted on Bitbucket, `pipe: magekwik-hq/fitcheck-pipe:1.0.0`.

**Variables used** (checked against Bitbucket's variables reference on 2 Dec 2026): `BITBUCKET_WORKSPACE`, `BITBUCKET_REPO_SLUG`, `BITBUCKET_COMMIT`, `BITBUCKET_PR_ID`, `BITBUCKET_PR_DESTINATION_BRANCH`, `BITBUCKET_CLONE_DIR`. Pull request variables exist only in `pull-requests:` pipelines.

**No-token path:** Code Insights. Create a report on the commit with `PUT /2.0/repositories/{workspace}/{repo}/commit/{commit}/reports/magekwik-fitcheck` and add annotations (one per finding with a file) under `/annotations`. Inside Pipelines, requests sent through the proxy that runs with every pipeline need no credentials: `http://localhost:29418` from a step script, `http://host.docker.internal:29418` from inside a pipe container, and the API URL uses `http://` when going through the proxy. Report fields: `title`, `details`, `report_type` (`TEST` or `BUG`), `result` (`PASSED` or `FAILED`), `reporter`, and up to a few `data` items (verdict, errors, warnings, Magento version). Checked on 2 Dec 2026: at most 10 `data` items, 100 annotations per request and 1,000 per report; `result` is `FAILED` only for Blocked.

**Comment path:** `POST /2.0/repositories/{workspace}/{repo}/pullrequests/{id}/comments` with a repository access token in `BITBUCKET_ACCESS_TOKEN` (scope: pull requests write). Optional.

**Listing:** complete pipes can be submitted to Atlassian's official pipes list through the process in their official-pipes repository. Until accepted, the `docker://` form works for everyone.

**Paid integration later:** new Bitbucket Cloud apps must be built on Forge. Connect apps can no longer be installed fresh, and Connect reaches end of support on 31 January 2027. Paid Forge apps are not yet supported on Bitbucket. So the paid path on Bitbucket is the API key in the pipe, with billing on magekwik.com.

**Bitbucket Data Center:** has its own Code Insights API; not in scope for v1.

## Any CI or local

```bash
docker run --rm -v "$PWD:/app" -w /app ghcr.io/magekwik/fitcheck:1 check --base-ref=origin/main
php magekwik-fitcheck.phar scan
composer require --dev magekwik/fitcheck   # optional; the PHAR is preferred to avoid dependency clashes
```

`init` is the one-time setup (full guide: [setup.md](setup.md)). It detects the platform from the CI files (`.github/workflows/`, `.gitlab-ci.yml`, `bitbucket-pipelines.yml`), else from the `origin` remote's host, and adds the wrapper step: a new file when there is none, a text edit that keeps comments when there is one, or the snippet to paste when the file cannot be edited safely. It also writes `.magekwik-fitcheck.yml`, copying the local stack from files Git ignores (version keys only) and asking for production versions in a terminal, and adds the Magento preset to a plain JSON Renovate config. On GitLab hosts other than gitlab.com it includes the plain template, because components cannot be included across instances.

## Platform detection in the CLI

`--reporter=auto` picks by environment: `GITHUB_ACTIONS=true`, `GITLAB_CI=true`, `BITBUCKET_BUILD_NUMBER` set; otherwise `text`.
