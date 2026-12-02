<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Config;

use Magekwik\FitCheck\Support\Json;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Loads .magekwik-fitcheck.yml. Unknown keys and bad values are errors: a typo must not silently
 * switch a rule off.
 */
final class ConfigLoader
{
    private const KEYS = ['fail-on', 'strict', 'offline', 'magento', 'environments', 'ignore', 'paths', 'severity'];
    private const FAIL_ON = ['blocked', 'review', 'never'];
    private const EDITIONS = ['open-source', 'commerce', 'mage-os'];
    private const SEVERITIES = ['error', 'warning', 'info'];
    private const SERVICES = ['php', 'composer', 'mariadb', 'mysql', 'opensearch', 'elasticsearch', 'redis', 'valkey', 'rabbitmq', 'activemq-artemis', 'varnish', 'nginx', 'apache'];
    private const IGNORE_KEYS = ['check', 'rule', 'service', 'package', 'file', 'reason', 'until'];

    public function load(?string $content): Config
    {
        if ($content === null) {
            return new Config();
        }
        if (trim($content) === '') {
            return new Config(raw: $content, present: true);
        }
        try {
            $data = Yaml::parse($content);
        } catch (ParseException $e) {
            throw new ConfigException(sprintf('%s is not valid YAML: %s', Config::FILE, $e->getMessage()));
        }
        if ($data === null) {
            return new Config(raw: $content, present: true);
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new ConfigException(sprintf('%s must be a map of settings.', Config::FILE));
        }
        $data = Json::map($data);
        $unknown = array_diff(array_keys($data), self::KEYS);
        if ($unknown !== []) {
            throw new ConfigException(sprintf('Unknown setting "%s" in %s. Known settings: %s.', implode('", "', $unknown), Config::FILE, implode(', ', self::KEYS)));
        }

        $failOn = $this->enum($data, 'fail-on', self::FAIL_ON);
        $magento = Json::map($data['magento'] ?? null);
        $edition = $this->enum($magento, 'edition', self::EDITIONS, 'magento.edition');
        $version = Json::string($magento['version'] ?? null);
        if ($version !== null && preg_match('/^\d+\.\d+\.\d+(-p\d+)?$/', $version) !== 1) {
            throw new ConfigException(sprintf('magento.version "%s" in %s must look like 2.4.7-p3.', $version, Config::FILE));
        }

        return new Config(
            failOn: $failOn,
            strict: $this->bool($data, 'strict'),
            offline: $this->bool($data, 'offline'),
            magentoVersion: $version,
            magentoEdition: $edition,
            environments: $this->environments($data['environments'] ?? null),
            ignore: $this->ignore($data['ignore'] ?? null),
            pathsExclude: Json::stringList(Json::at($data, 'paths', 'exclude')),
            severity: $this->severity($data['severity'] ?? null),
            raw: $content,
            present: true,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $allowed
     */
    private function enum(array $data, string $key, array $allowed, ?string $label = null): ?string
    {
        if (!isset($data[$key])) {
            return null;
        }
        $value = Json::string($data[$key]);
        if ($value === null || !in_array($value, $allowed, true)) {
            throw new ConfigException(sprintf('%s in %s must be one of: %s.', $label ?? $key, Config::FILE, implode(', ', $allowed)));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function bool(array $data, string $key): ?bool
    {
        if (!isset($data[$key])) {
            return null;
        }
        if (!is_bool($data[$key])) {
            throw new ConfigException(sprintf('%s in %s must be true or false.', $key, Config::FILE));
        }

        return $data[$key];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function environments(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw new ConfigException(sprintf('environments in %s must be a map, for example environments: { production: { php: "8.3" } }.', Config::FILE));
        }
        $out = [];
        foreach (Json::map($value) as $name => $services) {
            if (!is_array($services)) {
                throw new ConfigException(sprintf('environments.%s in %s must be a map of service to version.', $name, Config::FILE));
            }
            foreach (Json::map($services) as $service => $version) {
                if (!in_array($service, self::SERVICES, true)) {
                    throw new ConfigException(sprintf('Unknown service "%s" in environments.%s. Known services: %s.', $service, $name, implode(', ', self::SERVICES)));
                }
                $v = Json::string($version);
                if ($v === null || preg_match('/^\d+(\.\d+)*$/', $v) !== 1) {
                    throw new ConfigException(sprintf('environments.%s.%s must be a version in quotes, for example "10.11".', $name, $service));
                }
                $out[$name][$service] = $v;
            }
        }

        return $out;
    }

    /**
     * @return list<IgnoreRule>
     */
    private function ignore(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value) || !array_is_list($value)) {
            throw new ConfigException(sprintf('ignore in %s must be a list of rules.', Config::FILE));
        }
        $rules = [];
        foreach ($value as $i => $entry) {
            $entry = Json::map($entry);
            $n = $i + 1;
            $unknown = array_diff(array_keys($entry), self::IGNORE_KEYS);
            if ($unknown !== []) {
                throw new ConfigException(sprintf('Unknown key "%s" in ignore rule %d. Known keys: %s.', implode('", "', $unknown), $n, implode(', ', self::IGNORE_KEYS)));
            }
            $check = Json::string($entry['check'] ?? null);
            if ($check === null || preg_match('/^(MK\d{3}|DATA|CONFIG)$/', $check) !== 1) {
                throw new ConfigException(sprintf('Ignore rule %d needs a check id, for example check: MK001.', $n));
            }
            $reason = trim(Json::string($entry['reason'] ?? null) ?? '');
            if ($reason === '') {
                throw new ConfigException(sprintf('Ignore rule %d (%s) needs a reason, so the next person knows why it is there.', $n, $check));
            }
            $until = $entry['until'] ?? null;
            if (is_int($until)) {
                $until = gmdate('Y-m-d', $until);
            }
            $until = Json::string($until);
            if ($until !== null && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) !== 1 || \DateTimeImmutable::createFromFormat('!Y-m-d', $until) === false)) {
                throw new ConfigException(sprintf('until in ignore rule %d must be a date like 2027-03-01.', $n));
            }
            $rule = Json::string($entry['rule'] ?? null);
            if ($rule !== null && !str_starts_with($rule, $check . '.')) {
                throw new ConfigException(sprintf('rule "%s" in ignore rule %d must start with %s.', $rule, $n, $check));
            }
            $rules[] = new IgnoreRule(
                $check,
                $rule,
                Json::string($entry['service'] ?? null),
                Json::string($entry['package'] ?? null),
                Json::string($entry['file'] ?? null),
                $reason,
                $until,
                $n,
            );
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function severity(mixed $value): array
    {
        $out = [];
        foreach (Json::map($value) as $id => $severity) {
            if (preg_match('/^MK\d{3}(\.[a-z0-9-]+)?$/', $id) !== 1) {
                throw new ConfigException(sprintf('severity key "%s" must be a check id (MK006) or a rule id (MK006.php-eol).', $id));
            }
            $s = Json::string($severity);
            if ($s === null || !in_array($s, self::SEVERITIES, true)) {
                throw new ConfigException(sprintf('severity.%s must be error, warning or info.', $id));
            }
            $out[$id] = $s;
        }

        return $out;
    }
}
