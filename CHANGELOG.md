# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/). The JSON report schema and the CLI
flags are the public API.

## [Unreleased]

### Changed

- Workflows, the README examples and the GitHub demo use `actions/checkout@v7` (Node.js 24). v4 ran on Node.js 20, which GitHub now flags as deprecated.
- The Renovate preset moved to its own repository, `github>magekwik/renovate-config-magento`, and MK010's fix text names it. `github>magekwik/fitcheck//presets/renovate/magento` still works: it now extends the new preset.

## [1.0.2] - 2026-12-02

### Fixed

- The Bitbucket pipe repository's `bitbucket-pipelines.yml` is valid again: two script lines contained `: ` and were read as YAML maps, so Bitbucket refused to run the pipeline and the pipe image was never pushed to Docker Hub. A test now checks every script entry in the shipped CI files.

## [1.0.1] - 2026-12-02

### Fixed

- The GitLab component project's own pipeline now passes the Code Quality report to its verify job, so the 1.0.x tag creates the CI/CD Catalog release. The component itself is unchanged.

## [1.0.0] - 2026-12-02

### Added

- Project scaffold: Composer package, `bin/magekwik-fitcheck` (alias `bin/fitcheck`), PHPUnit, PHPStan and PHP-CS-Fixer setup, CI on PHP 8.1 to 8.5.
- Compatibility matrix generated from Adobe's system requirements source (`tools/sync-matrix.php`), with lifecycle dates, PHP and service end of life dates, the Mage-OS mapping, and metapackage data from mirror.mage-os.org (`tools/sync-metapackages.php`). JSON Schemas for the matrix and the end of life data.
- Detectors: Magento version and edition from `composer.lock` (Open Source, Adobe Commerce, Adobe Commerce on Cloud, Mage-OS); stack versions from Dockerfiles, Compose files, GitHub Actions, GitLab CI, Bitbucket Pipelines, `.magento.app.yaml` and `.magento/services.yaml`, DDEV, Warden, `composer.json`, `.php-version`, `.tool-versions` and declared environments.
- Checks MK001 to MK007 and MK010, MK005 readiness mode, and MK009 behind `--advisories`.
- Base against head diff from Git (`--base-ref`), a lock file (`--base-lock`) or a directory (test only).
- Verdict engine, exit codes, `.magekwik-fitcheck.yml` with ignore rules, expiry, severity overrides and declared environments.
- Reporters: text, Markdown and JSON, with `docs/report.schema.json`.
- Commands: `check`, `scan`, `readiness`, `matrix:show`, `data:update`, `init`.
- PHAR build (Box), Docker image, release workflow.
- Platform reporters `github` (annotations, job summary, step outputs, sticky PR comment with a read-only token fallback), `gitlab` (Code Quality report, optional MR note) and `bitbucket` (Code Insights report and annotations through the Pipelines proxy, optional PR comment), and `--reporter=auto`.
- `fitcheck-ci` entrypoint in the image, shared by all wrappers: makes the base ref available and runs `check` (or `scan` outside a PR).
- GitHub Action (`wrappers/github`, root `action.yml`), Bitbucket Pipe (`wrappers/bitbucket`), GitLab CI/CD component and legacy template (`wrappers/gitlab`), and a dogfood workflow.
- Renovate preset (`presets/renovate/magento.json`) and Dependabot snippet (`presets/dependabot/magento.yml`), linked from MK010.
- Demo repository builder (`tools/demo-repo.sh`, `docs/demo-repos.md`) and wrapper releases in the release workflow (`tools/set-version.php`).

[Unreleased]: https://github.com/magekwik/fitcheck/compare/v1.0.2...HEAD
[1.0.2]: https://github.com/magekwik/fitcheck/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/magekwik/fitcheck/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/magekwik/fitcheck/releases/tag/v1.0.0
