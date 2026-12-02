# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/). The JSON report schema and the CLI
flags are the public API.

## [Unreleased]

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
