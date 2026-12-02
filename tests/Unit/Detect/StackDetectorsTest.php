<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Detect;

use Magekwik\FitCheck\Config\ConfigLoader;
use Magekwik\FitCheck\Detect\ImageMap;
use Magekwik\FitCheck\Detect\Stack\BitbucketPipelinesDetector;
use Magekwik\FitCheck\Detect\Stack\ComposeDetector;
use Magekwik\FitCheck\Detect\Stack\ComposerPlatformDetector;
use Magekwik\FitCheck\Detect\Stack\ConfigDetector;
use Magekwik\FitCheck\Detect\Stack\DdevDetector;
use Magekwik\FitCheck\Detect\Stack\DetectionNotes;
use Magekwik\FitCheck\Detect\Stack\DockerfileDetector;
use Magekwik\FitCheck\Detect\Stack\GithubWorkflowDetector;
use Magekwik\FitCheck\Detect\Stack\GitlabCiDetector;
use Magekwik\FitCheck\Detect\Stack\MagentoCloudDetector;
use Magekwik\FitCheck\Detect\Stack\PhpVersionFileDetector;
use Magekwik\FitCheck\Detect\Stack\StackDetector;
use Magekwik\FitCheck\Detect\Stack\WardenDetector;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Tests\ArraySource;
use PHPUnit\Framework\TestCase;

final class StackDetectorsTest extends TestCase
{
    /**
     * @param array<string, string> $files
     * @return list<array{string, ?string, string, ?int, string}> service, version, file, line, environment
     */
    private function detect(StackDetector $detector, array $files, ?DetectionNotes $notes = null): array
    {
        return array_map(
            static fn(StackFact $f): array => [$f->service, $f->version, $f->sourceFile, $f->line, $f->environment],
            $detector->detect(new ArraySource($files), $notes ?? new DetectionNotes()),
        );
    }

    public function testDockerfileFromLinesWithArgDefaultsAndStages(): void
    {
        $dockerfile = "ARG PHP_VERSION=8.3\nFROM php:\${PHP_VERSION}-fpm-alpine AS base\n\nFROM base AS app\nCOPY --from=composer:2.8.4 /usr/bin/composer /usr/bin/composer\nFROM --platform=linux/amd64 nginx:1.26-alpine\n";
        self::assertSame([
            ['php', '8.3', 'docker/php/Dockerfile', 2, 'unknown'],
            ['composer', '2.8.4', 'docker/php/Dockerfile', 5, 'unknown'],
            ['nginx', '1.26', 'docker/php/Dockerfile', 6, 'unknown'],
        ], $this->detect(new DockerfileDetector(ImageMap::bundled()), ['docker/php/Dockerfile' => $dockerfile, 'README.md' => 'FROM mariadb:11']));
    }

    public function testDockerfileWithUnresolvedArgCannotBeChecked(): void
    {
        $facts = $this->detect(new DockerfileDetector(ImageMap::bundled()), ['Dockerfile' => "ARG DB\nFROM mariadb:\${DB}\n"]);
        self::assertSame([['mariadb', null, 'Dockerfile', 2, 'unknown']], $facts);
    }

    public function testComposeImagesWithLinesEnvFileAndOverrideHint(): void
    {
        $compose = "services:\n  db:\n    image: mariadb:\${DB_VERSION:-10.6}\n  search:\n    image: opensearchproject/opensearch:2.12.0\n  mail:\n    image: mailhog/mailhog\n";
        $override = "services:\n  db:\n    image: mariadb:11.4-noble\n";
        self::assertSame([
            ['mariadb', '10.11', 'docker-compose.yml', 3, 'unknown'],
            ['opensearch', '2.12.0', 'docker-compose.yml', 5, 'unknown'],
            ['mariadb', '11.4', 'docker-compose.override.yml', 3, 'local'],
        ], $this->detect(new ComposeDetector(ImageMap::bundled()), [
            'docker-compose.yml' => $compose,
            'docker-compose.override.yml' => $override,
            '.env' => "DB_VERSION=10.11\n",
        ]));
    }

    public function testComposeLatestTagIsUnpinned(): void
    {
        self::assertSame([['mariadb', null, 'compose.yaml', 3, 'unknown']], $this->detect(new ComposeDetector(ImageMap::bundled()), [
            'compose.yaml' => "services:\n  db:\n    image: mariadb:latest\n",
        ]));
    }

    public function testBrokenYamlIsNotedNotFatal(): void
    {
        $notes = new DetectionNotes();
        self::assertSame([], $this->detect(new ComposeDetector(ImageMap::bundled()), ['docker-compose.yml' => "services: [\n"], $notes));
        self::assertArrayHasKey('docker-compose.yml', $notes->unreadable);
    }

    public function testGithubWorkflowsExpandMatrixAndKeepRawPhpVersion(): void
    {
        $workflow = <<<'YAML'
            name: CI
            on: [pull_request]
            jobs:
              test:
                runs-on: ubuntu-latest
                strategy:
                  matrix:
                    php: ['8.2', '8.3']
                services:
                  db:
                    image: mariadb:10.6
                container: php:8.10-cli
                steps:
                  - uses: shivammathur/setup-php@v2
                    with:
                      php-version: ${{ matrix.php }}
              lint:
                runs-on: ubuntu-latest
                steps:
                  - uses: shivammathur/setup-php@2.31.1
                    with:
                      php-version: 8.10
            YAML;
        self::assertSame([
            ['php', '8.10', '.github/workflows/ci.yml', 12, 'ci'],
            ['mariadb', '10.6', '.github/workflows/ci.yml', 11, 'ci'],
            ['php', '8.2', '.github/workflows/ci.yml', 16, 'ci'],
            ['php', '8.3', '.github/workflows/ci.yml', 16, 'ci'],
            ['php', '8.10', '.github/workflows/ci.yml', 22, 'ci'],
        ], $this->detect(new GithubWorkflowDetector(ImageMap::bundled()), ['.github/workflows/ci.yml' => $workflow]));
    }

    public function testGitlabCiWithVariablesServicesAndLocalInclude(): void
    {
        $root = "variables:\n  PHP_VERSION: '8.3'\ninclude:\n  - local: ci/services.yml\nimage: php:\${PHP_VERSION}-cli\ntest:\n  script: [phpunit]\n";
        $include = "test:\n  services:\n    - name: mariadb:10.6\n      alias: db\n    - opensearchproject/opensearch:2.12.0\n";
        self::assertSame([
            ['php', '8.3', '.gitlab-ci.yml', 5, 'ci'],
            ['mariadb', '10.6', 'ci/services.yml', 3, 'ci'],
            ['opensearch', '2.12.0', 'ci/services.yml', 5, 'ci'],
        ], $this->detect(new GitlabCiDetector(ImageMap::bundled()), ['.gitlab-ci.yml' => $root, 'ci/services.yml' => $include]));
    }

    public function testBitbucketPipelines(): void
    {
        $yaml = "image: php:8.2-cli\ndefinitions:\n  services:\n    mysql:\n      image: mariadb:10.6\npipelines:\n  default:\n    - step:\n        image:\n          name: php:8.3-cli\n        services: [mysql]\n        script: [phpunit]\n";
        self::assertSame([
            ['php', '8.2', 'bitbucket-pipelines.yml', 1, 'ci'],
            ['mariadb', '10.6', 'bitbucket-pipelines.yml', 5, 'ci'],
            ['php', '8.3', 'bitbucket-pipelines.yml', 10, 'ci'],
        ], $this->detect(new BitbucketPipelinesDetector(ImageMap::bundled()), ['bitbucket-pipelines.yml' => $yaml]));
    }

    public function testMagentoCloudMysqlTypeIsMariadb(): void
    {
        self::assertSame([
            ['php', '8.3', '.magento.app.yaml', 2, 'production'],
            ['composer', '2.9.3', '.magento.app.yaml', 5, 'production'],
            ['mariadb', '11.4', '.magento/services.yaml', 2, 'production'],
            ['opensearch', '3', '.magento/services.yaml', 4, 'production'],
            ['mysql', '8.0', '.magento/services.yaml', 6, 'production'],
        ], $this->detect(new MagentoCloudDetector(), [
            '.magento.app.yaml' => "name: app\ntype: php:8.3\ndependencies:\n  php:\n    composer/composer: '2.9.3'\n",
            '.magento/services.yaml' => "mysql:\n  type: mysql:11.4\nopensearch:\n  type: opensearch:3\nlegacy:\n  type: oracle-mysql:8.0\nmail:\n  type: network-storage:2.0\n",
        ]));
    }

    public function testDdev(): void
    {
        self::assertSame([
            ['php', '8.3', '.ddev/config.yaml', 2, 'local'],
            ['mariadb', '10.11', '.ddev/config.yaml', 5, 'local'],
        ], $this->detect(new DdevDetector(), ['.ddev/config.yaml' => "name: shop\nphp_version: \"8.3\"\ndatabase:\n  type: mariadb\n  version: \"10.11\"\n"]));
    }

    public function testWardenUsesDistributionVariablesAndEnableFlags(): void
    {
        $env = "WARDEN_ENV_TYPE=magento2\nWARDEN_ELASTICSEARCH=0\nWARDEN_OPENSEARCH=1\nMYSQL_DISTRIBUTION=mariadb\nMYSQL_DISTRIBUTION_VERSION=10.6\nELASTICSEARCH_VERSION=7.17\nOPENSEARCH_VERSION=2.12\nPHP_VERSION=8.3\nCOMPOSER_VERSION=2\n";
        self::assertSame([
            ['php', '8.3', '.env', 8, 'local'],
            ['composer', '2', '.env', 9, 'local'],
            ['opensearch', '2.12', '.env', 7, 'local'],
            ['mariadb', '10.6', '.env', 5, 'local'],
        ], $this->detect(new WardenDetector(), ['.env' => $env]));
    }

    public function testDotEnvWithoutWardenIsIgnored(): void
    {
        self::assertSame([], $this->detect(new WardenDetector(), ['.env' => "PHP_VERSION=8.3\n"]));
    }

    public function testComposerPlatformIsNotARuntime(): void
    {
        self::assertSame([['php', '8.1.0', 'composer.json', 4, 'platform']], $this->detect(new ComposerPlatformDetector(), [
            'composer.json' => "{\n  \"config\": {\n    \"platform\": {\n      \"php\": \"8.1.0\"\n    }\n  }\n}\n",
        ]));
    }

    public function testPhpVersionFiles(): void
    {
        self::assertSame([
            ['php', '8.3', '.php-version', 1, 'local'],
            ['php', '8.2.12', '.tool-versions', 2, 'local'],
        ], $this->detect(new PhpVersionFileDetector(), ['.php-version' => "8.3\n", '.tool-versions' => "nodejs 20.1.0\nphp 8.2.12\n"]));
    }

    public function testDeclaredEnvironmentsFromConfig(): void
    {
        $config = (new ConfigLoader())->load("environments:\n  production:\n    php: \"8.3\"\n    mariadb: \"10.11\"\n  local:\n    php: \"8.2\"\n");
        self::assertSame([
            ['php', '8.3', '.magekwik-fitcheck.yml', 3, 'production'],
            ['mariadb', '10.11', '.magekwik-fitcheck.yml', 4, 'production'],
            ['php', '8.2', '.magekwik-fitcheck.yml', 6, 'local'],
        ], $this->detect(new ConfigDetector($config), []));
    }

    public function testTheSameVersionInTwoEnvironmentsPointsAtEachBlock(): void
    {
        $config = (new ConfigLoader())->load("environments:\n  production:\n    opensearch: \"2.12.0\"\n  # local value below\n  local:\n    opensearch: \"2.12\"\n");
        self::assertSame([
            ['opensearch', '2.12.0', '.magekwik-fitcheck.yml', 3, 'production'],
            ['opensearch', '2.12', '.magekwik-fitcheck.yml', 6, 'local'],
        ], $this->detect(new ConfigDetector($config), []));
    }
}
