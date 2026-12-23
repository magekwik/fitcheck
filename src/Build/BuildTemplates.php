<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Build;

/**
 * The CI files for the build check. Each one sets up PHP, the database and OpenSearch, then runs
 * the shared script (SCRIPT), so the steps are the same on every platform.
 */
final class BuildTemplates
{
    public const SCRIPT = 'ci/fitcheck-build.sh';
    public const DOCS = 'https://github.com/magekwik/fitcheck/blob/main/docs/build.md';

    /** Heap for OpenSearch: enough for an empty catalogue, small enough for a 4 GB runner. */
    private const OPENSEARCH_JAVA_OPTS = '-Xms512m -Xmx512m';

    public static function github(BuildPlan $plan): string
    {
        $db = self::databaseEnv($plan);
        $health = $plan->database['service'] === 'mysql'
            ? 'mysqladmin ping -h 127.0.0.1 -uroot -proot'
            : 'healthcheck.sh --connect --innodb_initialized';
        $lines = array_merge(self::header($plan, '#'), [
            'name: Magento build',
            'on:',
            '  pull_request:',
            '  workflow_dispatch:',
            'permissions:',
            '  contents: read',
            'jobs:',
            '  build:',
            '    name: Install, compile and load pages',
            '    runs-on: ubuntu-latest',
            '    timeout-minutes: 45',
            '    services:',
            '      db:',
            '        image: ' . $plan->database['image'],
            '        env:',
        ], self::indent($db, 10), [
            '        ports: [\'3306:3306\']',
            '        options: >-',
            '          --health-cmd="' . $health . '"',
            '          --health-interval=10s --health-timeout=5s --health-retries=20',
            '      search:',
            '        image: ' . $plan->search['image'],
            '        env:',
            '          discovery.type: single-node',
            "          DISABLE_SECURITY_PLUGIN: 'true'",
            "          DISABLE_INSTALL_DEMO_CONFIG: 'true'",
            '          OPENSEARCH_JAVA_OPTS: ' . self::OPENSEARCH_JAVA_OPTS,
            '        ports: [\'9200:9200\']',
            '        options: >-',
            '          --health-cmd="curl -fs http://localhost:9200/_cluster/health || exit 1"',
            '          --health-interval=10s --health-timeout=5s --health-retries=30',
            '    steps:',
            '      - uses: actions/checkout@v7',
            '      - uses: shivammathur/setup-php@v2',
            '        with:',
            "          php-version: '" . $plan->php . "'",
            '          extensions: ' . implode(', ', $plan->extensions),
            '          tools: ' . $plan->setupPhpComposer(),
            '          coverage: none',
            '      - name: Build check',
            '        env:',
            '          DB_HOST: 127.0.0.1',
            '          SEARCH_HOST: 127.0.0.1',
            '          # Keys for repo.magento.com, as JSON: {"http-basic": {"repo.magento.com": {"username": "<public key>", "password": "<private key>"}}}',
            '          COMPOSER_AUTH: ${{ secrets.COMPOSER_AUTH }}',
        ], $plan->subdir !== '' ? ['          MAGENTO_DIR: ' . $plan->subdir] : [], [
            '        run: sh ' . self::SCRIPT,
        ]);

        return implode("\n", $lines) . "\n";
    }

    public static function gitlab(BuildPlan $plan): string
    {
        $lines = array_merge(self::header($plan, '#'), [
            'magento-build:',
            '  stage: test',
            '  image: php:' . $plan->php . '-cli',
            '  timeout: 45m',
            '  rules:',
            "    - if: \$CI_PIPELINE_SOURCE == 'merge_request_event'",
            '    - if: $CI_COMMIT_BRANCH == $CI_DEFAULT_BRANCH',
            '  services:',
            '    - name: ' . $plan->database['image'],
            '      alias: db',
            '      variables:',
        ], self::indent(self::databaseEnv($plan), 8), [
            '    - name: ' . $plan->search['image'],
            '      alias: search',
            '      # GitLab variable names cannot hold the dot in discovery.type, so it is a start option.',
            '      command: ["opensearch", "-Ediscovery.type=single-node"]',
            '      variables:',
            "        DISABLE_SECURITY_PLUGIN: 'true'",
            "        DISABLE_INSTALL_DEMO_CONFIG: 'true'",
            '        OPENSEARCH_JAVA_OPTS: ' . self::OPENSEARCH_JAVA_OPTS,
            '  variables:',
            '    DB_HOST: db',
            '    SEARCH_HOST: search',
            '    PHP_EXTENSIONS: ' . implode(' ', $plan->extensions),
            "    COMPOSER_MAJOR: '" . $plan->composerMajor() . "'",
            '    COMPOSER_ALLOW_SUPERUSER: \'1\'',
            '    # COMPOSER_AUTH: add it as a masked CI/CD variable (Settings > CI/CD > Variables) with your repo.magento.com keys.',
        ], $plan->subdir !== '' ? ['    MAGENTO_DIR: ' . $plan->subdir] : [], [
            '  script:',
            '    - sh ' . self::SCRIPT,
        ]);

        return implode("\n", $lines) . "\n";
    }

    /**
     * The step for bitbucket-pipelines.yml (under a pipeline's list) and the services it uses
     * (under definitions). A 1x step has 4 GB in all, shared with its services, so this runs at 2x.
     *
     * @return array{step: list<string>, services: list<string>}
     */
    public static function bitbucket(BuildPlan $plan): array
    {
        $step = array_merge([
            '      - step:',
            '          name: Magento build',
            '          image: php:' . $plan->php . '-cli',
            '          size: 2x',
            '          max-time: 45',
            '          services:',
            '            - fitcheck-db',
            '            - fitcheck-search',
            '          script:',
            '            - export DB_HOST=127.0.0.1 SEARCH_HOST=127.0.0.1 COMPOSER_ALLOW_SUPERUSER=1',
            "            - export PHP_EXTENSIONS='" . implode(' ', $plan->extensions) . "' COMPOSER_MAJOR=" . $plan->composerMajor(),
        ], $plan->subdir !== '' ? ["            - export MAGENTO_DIR='" . $plan->subdir . "'"] : [], [
            '            # COMPOSER_AUTH: add it as a secured repository variable with your repo.magento.com keys.',
            '            - sh ' . self::SCRIPT,
        ]);
        $services = array_merge([
            '    fitcheck-db:',
            '      image: ' . $plan->database['image'],
            '      memory: 1536',
            '      variables:',
        ], self::indent(self::databaseEnv($plan), 8), [
            '    fitcheck-search:',
            '      image: ' . $plan->search['image'],
            '      memory: 2048',
            '      variables:',
            '        discovery.type: single-node',
            "        DISABLE_SECURITY_PLUGIN: 'true'",
            "        DISABLE_INSTALL_DEMO_CONFIG: 'true'",
            '        OPENSEARCH_JAVA_OPTS: ' . self::OPENSEARCH_JAVA_OPTS,
        ]);

        return ['step' => $step, 'services' => $services];
    }

    /** A new bitbucket-pipelines.yml with the build step on every pull request. */
    public static function bitbucketFile(BuildPlan $plan): string
    {
        $parts = self::bitbucket($plan);

        return implode("\n", array_merge(
            self::header($plan, '#'),
            ['definitions:', '  services:'],
            $parts['services'],
            ['pipelines:', '  pull-requests:', "    '**':"],
            $parts['step'],
        )) . "\n";
    }

    public static function script(): string
    {
        return (string) file_get_contents(\Magekwik\FitCheck\Data\DataPaths::bundledDir() . '/build/fitcheck-build.sh');
    }

    /**
     * @return list<string>
     */
    private static function header(BuildPlan $plan, string $comment): array
    {
        return [
            $comment . ' FitCheck build check: installs this store on an empty database, compiles it, deploys static',
            $comment . ' content and loads three pages, on the stack for ' . $plan->magento . '.',
            $comment . ' Versions: ' . $plan->describe() . '.',
            $comment . ' "production" means .magekwik-fitcheck.yml declares it; "matrix" is the newest Adobe supports.',
            $comment . ' Written by `fitcheck init --build`. Docs: ' . self::DOCS,
        ];
    }

    /**
     * @return list<string> "KEY: value" lines for the database image
     */
    private static function databaseEnv(BuildPlan $plan): array
    {
        $prefix = $plan->database['service'] === 'mysql' ? 'MYSQL' : 'MARIADB';

        return [
            $prefix . '_ROOT_PASSWORD: root',
            $prefix . '_DATABASE: magento',
            $prefix . '_USER: magento',
            $prefix . '_PASSWORD: magento',
        ];
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private static function indent(array $lines, int $spaces): array
    {
        return array_map(static fn(string $line): string => str_repeat(' ', $spaces) . $line, $lines);
    }
}
