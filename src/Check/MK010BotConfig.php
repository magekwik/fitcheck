<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Detect\MagentoInfo;
use Magekwik\FitCheck\Detect\Stack\ComposeDetector;
use Magekwik\FitCheck\Detect\Stack\DockerfileDetector;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * MK010: will the dependency bot keep opening unsafe PRs? Always info: it must never change a verdict.
 */
final class MK010BotConfig implements CheckInterface
{
    /** Renovate config locations. Source: https://docs.renovatebot.com/configuration-options/ */
    public const RENOVATE_FILES = [
        'renovate.json', 'renovate.jsonc', 'renovate.json5',
        '.github/renovate.json', '.github/renovate.jsonc', '.github/renovate.json5',
        '.gitlab/renovate.json', '.gitlab/renovate.jsonc', '.gitlab/renovate.json5',
        '.renovaterc', '.renovaterc.json', '.renovaterc.jsonc', '.renovaterc.json5',
    ];

    /** The MageKwik Renovate preset (github.com/magekwik/renovate-config-magento, file default.json). */
    public const RENOVATE_PRESET = 'github>magekwik/renovate-config-magento';

    /** The Dependabot snippet (presets/dependabot/magento.yml in this repository). */
    public const DEPENDABOT_SNIPPET = 'https://github.com/magekwik/fitcheck/blob/main/presets/dependabot/magento.yml';

    private const DB_IMAGES = ['mariadb', 'mysql', 'percona', 'opensearch', 'elasticsearch'];

    public function id(): string
    {
        return 'MK010';
    }

    public function run(Context $context): array
    {
        $files = $context->state->files;
        $vendors = $context->state->magento->edition === MagentoInfo::MAGE_OS ? ['magento/', 'mage-os/'] : ['magento/'];
        $hasDocker = $this->hasDockerFiles($files);
        $findings = [];

        foreach (['.github/dependabot.yml', '.github/dependabot.yaml'] as $path) {
            $content = $files->read($path);
            if ($content !== null) {
                array_push($findings, ...$this->dependabot($content, $path, $vendors));
                break;
            }
        }
        [$path, $renovate] = $this->renovate($files);
        if ($path !== null && $renovate !== null) {
            array_push($findings, ...$this->renovateFindings($renovate, $path, $vendors, $hasDocker));
        }

        return $findings;
    }

    /**
     * @param list<string> $vendors
     * @return list<Finding>
     */
    private function dependabot(string $content, string $path, array $vendors): array
    {
        try {
            $data = Yaml::parse($content);
        } catch (ParseException) {
            return [];
        }
        $findings = [];
        $composerUncovered = false;
        $dockerUncovered = false;
        foreach (Json::list(Json::at($data, 'updates')) as $update) {
            $ecosystem = Json::string(Json::at($update, 'package-ecosystem'));
            $ignored = [];
            foreach (Json::list(Json::at($update, 'ignore')) as $rule) {
                $name = Json::string(Json::at($rule, 'dependency-name'));
                if ($name !== null) {
                    $ignored[] = strtolower($name);
                }
            }
            if ($ecosystem === 'composer' && !$this->covers($ignored, $vendors)) {
                $composerUncovered = true;
            }
            if (in_array($ecosystem, ['docker', 'docker-compose'], true) && !$this->mentionsDatabase($ignored)) {
                $dockerUncovered = true;
            }
        }
        $vendorText = implode(' and ', array_map(static fn(string $v): string => $v . '*', $vendors));
        if ($composerUncovered) {
            $snippet = implode("\n", array_map(static fn(string $v): string => sprintf('      - dependency-name: "%s*"', $v), $vendors));
            $findings[] = new Finding(
                'MK010',
                'MK010.dependabot-no-magento-rules',
                Severity::INFO,
                sprintf('Dependabot can open PRs for %s one package at a time', $vendorText),
                sprintf('%s updates Composer packages with no ignore rule for %s. Dependabot will bump single Magento modules, which breaks the metapackage (MK004.partial) and skips Adobe\'s release notes.', $path, $vendorText),
                ['type' => 'bot', 'name' => 'dependabot', 'found' => 'composer'],
                Finding::location($path),
                'Upgrade Magento as a whole, on purpose. Add this under the composer entry in ' . $path . ":\n    ignore:\n" . $snippet . "\nThe full Magento snippet for Dependabot: " . self::DEPENDABOT_SNIPPET,
            );
        }
        if ($dockerUncovered) {
            $findings[] = new Finding(
                'MK010',
                'MK010.docker-unbounded',
                Severity::INFO,
                'Dependabot can bump database and search images past what Magento supports',
                sprintf('%s updates Docker images with no rule for MariaDB, MySQL, OpenSearch or Elasticsearch. It will propose versions Magento does not support (MK001 will catch them, after the PR is open).', $path),
                ['type' => 'bot', 'name' => 'dependabot', 'found' => 'docker'],
                Finding::location($path),
                'Let the Magento upgrade drive these versions. Add this under the docker entry in ' . $path . ":\n    ignore:\n      - dependency-name: \"mariadb\"\n        update-types: [\"version-update:semver-major\", \"version-update:semver-minor\"]\n      - dependency-name: \"opensearchproject/opensearch\"\n        update-types: [\"version-update:semver-major\", \"version-update:semver-minor\"]\nThe full Magento snippet for Dependabot (PHP, MySQL, Elasticsearch, Redis, Valkey, RabbitMQ, Varnish too): " . self::DEPENDABOT_SNIPPET,
            );
        }

        return $findings;
    }

    /**
     * @return array{?string, ?array<string, mixed>}
     */
    private function renovate(FileSource $files): array
    {
        foreach (self::RENOVATE_FILES as $path) {
            $content = $files->read($path);
            if ($content !== null) {
                return [$path, self::json5($content)];
            }
        }
        $package = Json::decodeObject((string) $files->read('package.json'));
        if ($package !== null && is_array($package['renovate'] ?? null)) {
            return ['package.json', Json::map($package['renovate'])];
        }

        return [null, null];
    }

    /**
     * Reads JSON, or JSON5/JSONC with comments, trailing commas and single quotes.
     *
     * @return array<string, mixed>|null
     */
    public static function json5(string $content): ?array
    {
        $data = Json::decodeObject($content);
        if ($data !== null) {
            return $data;
        }
        $clean = (string) preg_replace('~("(?:[^"\\\\]|\\\\.)*")|//[^\n]*|/\*.*?\*/~s', '$1', $content);
        $clean = (string) preg_replace("~'((?:[^'\\\\]|\\\\.)*)'~", '"$1"', $clean);
        $clean = (string) preg_replace('~([{,]\s*)([A-Za-z_$][A-Za-z0-9_$]*)\s*:~', '$1"$2":', $clean);
        $clean = (string) preg_replace('~,(\s*[}\]])~', '$1', $clean);

        return Json::decodeObject($clean);
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string> $vendors
     * @return list<Finding>
     */
    private function renovateFindings(array $config, string $path, array $vendors, bool $hasDocker): array
    {
        $extends = array_map('strtolower', Json::stringList($config['extends'] ?? null));
        foreach ($extends as $preset) {
            if (str_contains($preset, 'magento')) {
                return [];
            }
        }
        $matched = [];
        foreach (Json::list($config['packageRules'] ?? null) as $rule) {
            foreach (['matchPackageNames', 'matchPackagePatterns', 'matchPackagePrefixes', 'matchDepNames', 'matchDepPatterns', 'matchSourceUrls'] as $key) {
                foreach (Json::stringList(Json::at($rule, $key)) as $value) {
                    $matched[] = strtolower($value);
                }
            }
        }
        $findings = [];
        $magentoCovered = false;
        foreach ($matched as $value) {
            foreach ($vendors as $vendor) {
                $magentoCovered = $magentoCovered || str_contains($value, rtrim($vendor, '/'));
            }
        }
        if (!$magentoCovered) {
            $names = implode(', ', array_map(static fn(string $v): string => '"' . $v . '**"', $vendors));
            $findings[] = new Finding(
                'MK010',
                'MK010.renovate-no-magento-rules',
                Severity::INFO,
                'Renovate can open PRs for Magento packages one at a time',
                sprintf('%s has no packageRules entry for %s. Renovate will bump single Magento modules, which breaks the metapackage (MK004.partial) and skips Adobe\'s release notes.', $path, implode(' or ', array_map(static fn(string $v): string => $v . '**', $vendors))),
                ['type' => 'bot', 'name' => 'renovate', 'found' => 'composer'],
                Finding::location($path),
                sprintf("Upgrade Magento as a whole, on purpose. Extend the MageKwik preset in %s:\n\"extends\": [\"%s\"]\nIt also keeps database, search and PHP images on versions your Magento release supports. Or add only this rule:\n\"packageRules\": [\n  { \"matchPackageNames\": [%s], \"enabled\": false }\n]", $path, self::RENOVATE_PRESET, $names),
            );
        }
        $managers = Json::stringList($config['enabledManagers'] ?? null);
        $dockerManaged = $hasDocker && ($managers === [] || array_intersect($managers, ['dockerfile', 'docker-compose']) !== []);
        if ($dockerManaged && !$this->mentionsDatabase($matched)) {
            $findings[] = new Finding(
                'MK010',
                'MK010.docker-unbounded',
                Severity::INFO,
                'Renovate can bump database and search images past what Magento supports',
                sprintf('Renovate manages the Dockerfiles and Compose files in this repo, and %s has no packageRules entry for MariaDB, MySQL, OpenSearch or Elasticsearch images. It will propose versions Magento does not support (MK001 will catch them, after the PR is open).', $path),
                ['type' => 'bot', 'name' => 'renovate', 'found' => 'docker'],
                Finding::location($path),
                sprintf("Let the Magento upgrade drive these versions. Extend the MageKwik preset in %s:\n\"extends\": [\"%s\"]\nOr add only this to its packageRules:\n{ \"matchDatasources\": [\"docker\"], \"matchPackageNames\": [\"mariadb\", \"mysql\", \"opensearchproject/opensearch\", \"elasticsearch\"], \"matchUpdateTypes\": [\"major\", \"minor\"], \"enabled\": false }", $path, self::RENOVATE_PRESET),
            );
        }

        return $findings;
    }

    /**
     * @param list<string> $names
     * @param list<string> $vendors
     */
    private function covers(array $names, array $vendors): bool
    {
        foreach ($vendors as $vendor) {
            $covered = false;
            foreach ($names as $name) {
                $covered = $covered || str_starts_with($name, $vendor);
            }
            if (!$covered) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $names
     */
    private function mentionsDatabase(array $names): bool
    {
        foreach ($names as $name) {
            foreach (self::DB_IMAGES as $image) {
                if (str_contains($name, $image)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function hasDockerFiles(FileSource $files): bool
    {
        foreach ($files->files() as $path) {
            if (DockerfileDetector::isDockerfile($path) || ComposeDetector::isComposeFile($path)) {
                return true;
            }
        }

        return false;
    }
}
