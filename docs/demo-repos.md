# Demo repositories

One public demo repository per host, each with one open pull request that Magekwik FitCheck blocks. They show the tool working before anyone installs it, and they are the wrapper tests of `docs/08-testing-release.md`.

Make the first release before creating them: the demos use the published image (`ghcr.io/magekwik/fitcheck:1`), the GitLab component and the Bitbucket pipe image.

## What every demo holds

`tools/demo-repo.sh <host> <directory>` builds the repository locally. Nothing is pushed.

- Branch `main`: a Magento Open Source 2.4.7-p3 store definition (`composer.json`, `composer.lock`, `docker-compose.yml` from the `os-2.4.7-clean` fixture), a README, and the host's CI config. FitCheck says **Safe**.
- Branch `renovate/mariadb-11.x`: the one bad change. A Renovate-style commit, "chore(deps): update mariadb docker tag to v11.6", that moves `mariadb:10.6.21` to `mariadb:11.6`. Magento 2.4.7-p3 supports MariaDB 10.6 only, so FitCheck says **Blocked**, with one introduced error, `MK001.unsupported` on `docker-compose.yml` line 7.

`tests/Integration/DemoRepoTest.php` checks both verdicts for all three hosts.

## GitHub: `magekwik/fitcheck-demo-github`

1. `tools/demo-repo.sh github ../fitcheck-demo-github`
2. Create the public repository `magekwik/fitcheck-demo-github` on GitHub, empty.
3. `cd ../fitcheck-demo-github && git remote add origin git@github.com:magekwik/fitcheck-demo-github.git && git push -u origin main renovate/mariadb-11.x`
4. Open a pull request from `renovate/mariadb-11.x` to `main`, titled "chore(deps): update mariadb docker tag to v11.6". Leave it open.

Expected: the "Magekwik FitCheck" check fails; an error annotation on `docker-compose.yml` line 7; the job summary and one PR comment say "Magekwik FitCheck: Blocked". The workflow sets `permissions: pull-requests: write`, so the comment needs no secret.

## GitLab: `gitlab.com/magekwik/fitcheck-demo`

1. `tools/demo-repo.sh gitlab ../fitcheck-demo-gitlab`
2. Create the public project `magekwik/fitcheck-demo` on GitLab.com, empty.
3. Optional, for the merge request note: create a personal access token with the `api` scope (User settings > Access tokens; project access tokens need Premium on GitLab.com), and add it as a masked CI/CD variable `MAGEKWIK_GITLAB_TOKEN`. Untick Protected: the merge request branch is not protected, so a protected variable never reaches its pipeline.
4. Push `main` first and wait for its pipeline to finish: it creates the Code Quality baseline the merge request widget compares with.
5. Push `renovate/mariadb-11.x` and open a merge request to `main` with the same title. Leave it open.

Expected: the `magekwik-fitcheck` job fails; the Code Quality widget shows one new critical finding on `docker-compose.yml`; with the token, one note says "Magekwik FitCheck: Blocked".

## Bitbucket: `bitbucket.org/magekwik-hq/fitcheck-demo`

1. `tools/demo-repo.sh bitbucket ../fitcheck-demo-bitbucket`
2. Create the public repository `magekwik-hq/fitcheck-demo` in the `magekwik-hq` workspace, empty, and enable Pipelines (Repository settings > Pipelines > Settings).
3. Optional, for the pull request comment: create a repository access token with the `pullrequest:write` scope and add it as a secured repository variable `FITCHECK_ACCESS_TOKEN`.
4. Push `main` and `renovate/mariadb-11.x`, then open a pull request to `main` with the same title. Leave it open.

Expected: the pull request pipeline step fails; the commit has a "Magekwik FitCheck" Code Insights report (result Failed) with an annotation on `docker-compose.yml` line 7; with the token, one comment says "Magekwik FitCheck: Blocked".

## Keeping them honest

- Do not merge the pull requests. Re-run their pipelines after each release; a demo that stops saying Blocked is a regression.
- The demo store has no Magento code, so it is safe to keep public.
