# Build check

FitCheck reads files. It cannot tell whether a change still installs, compiles or serves a page. The build check does that, on your CI's own runners: on every pull request it installs the store on an empty database, switches to production mode, runs `setup:di:compile` and `setup:static-content:deploy`, and loads the home page, the customer login, the admin login and one deployed stylesheet. It runs on the versions production uses, or, when they are not declared, on the newest versions Adobe supports for your Magento version.

```sh
docker run --rm -it -u "$(id -u):$(id -g)" -v "$PWD:/app" ghcr.io/magekwik/fitcheck:1 init --build
```

`init --build` does everything `init` does ([setup](setup.md)) and adds the build check. With `--no-ci` it adds only the build check. Commit what it writes.

It needs Magento 2.4.6 or later (Open Source, Adobe Commerce or Mage-OS). It sends nothing anywhere; the build runs where your other CI jobs run, and uses your CI minutes.

## What it writes

| Platform | Files |
| --- | --- |
| GitHub | `ci/fitcheck-build.sh` and `.github/workflows/magento-build.yml` |
| GitLab | `ci/fitcheck-build.sh`, `.gitlab/magento-build.yml`, and an `include: - local:` line in `.gitlab-ci.yml` |
| Bitbucket | `ci/fitcheck-build.sh`, plus a step and two services in `bitbucket-pipelines.yml` |

`ci/fitcheck-build.sh` holds the steps and is the same on every platform. The CI file sets up PHP, the database and OpenSearch, then runs it. Both are yours to edit: `init` never changes them once they exist.

The versions are written at the top of the CI file, with where each came from:

```
# Versions: PHP 8.3 (production), MariaDB 10.11 (matrix), OpenSearch 2.19 (matrix).
```

- **production:** `environments.production` in `.magekwik-fitcheck.yml` declares it. MySQL is used when production declares MySQL, MariaDB otherwise.
- **composer.json:** `config.platform.php`, when it is a version Adobe supports.
- **matrix:** the newest version Adobe supports for your Magento version.

Database and search images come from `data/build-images.json`, which lists one image for each version in the matrix. OpenSearch publishes no `2.19`-style tags, so the newest patch of each version is pinned there. The search engine is always OpenSearch, which every version from 2.4.6 supports.

## Composer keys

Magento Open Source and Adobe Commerce install from repo.magento.com. Add your keys as a secret named `COMPOSER_AUTH`:

```json
{"http-basic": {"repo.magento.com": {"username": "<public key>", "password": "<private key>"}}}
```

- **GitHub:** a repository secret (Settings > Secrets and variables > Actions).
- **GitLab:** a masked CI/CD variable (Settings > CI/CD > Variables).
- **Bitbucket:** a secured repository variable (Repository settings > Repository variables).

Paid extensions from other repositories need their credentials in the same JSON. A committed `auth.json` works too, and Mage-OS needs no keys.

## Platform notes

- **GitHub:** `shivammathur/setup-php` installs PHP, the extensions your locked packages require, and Composer. The services listen on `127.0.0.1`.
- **GitLab:** the job runs in the official `php:X.Y-cli` image and installs the extensions with [install-php-extensions](https://github.com/mlocati/docker-php-extension-installer), which takes a few minutes on each run. GitLab variable names cannot hold the dot in `discovery.type`, so OpenSearch gets it as a start option. A `.gitlab-ci.yml` whose `stages` has no `test` gets the job in its first stage.
- **Bitbucket:** the step runs at `size: 2x` (8 GB, twice the build minutes of a normal step), because MariaDB and OpenSearch share the step's memory: 1.5 GB and 2 GB, leaving 4.5 GB for the build. The services listen on `127.0.0.1`.

## What it does not cover

- **Your data.** The database is empty, so a data patch that expects existing records, or a module that needs configuration, may behave differently than on production.
- **Hyvä and other themes with a build step.** Tailwind CSS is not compiled; static content deploy still runs.
- **Redis, Valkey, RabbitMQ and Varnish.** The store uses the database for sessions, cache and queues.
- **Magento 2.4.5 and older.** They predate the OpenSearch install options; `init --build` says so and writes nothing.

## When it fails

The script names the step that stopped. After a page fails to load, it prints the end of `var/log/exception.log` and `var/log/system.log` and the newest file in `var/report`.

| Step | Usual cause |
| --- | --- |
| Composer install | Missing `COMPOSER_AUTH`, or the lock needs a PHP version the job does not run |
| Install on an empty database | A module's schema or data patch |
| Compile | A constructor argument, plugin or preference that points at a missing class |
| Static content | A LESS or JavaScript file a theme or module cannot build |
| Load pages | A layout, block or template error; the log lines show which |
