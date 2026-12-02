<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

/**
 * Parses Adobe's system requirements page source
 * (help/installation/system-requirements.md in AdobeDocs/commerce-operations.en)
 * with its templated table includes resolved.
 *
 * Fails loudly on anything it does not understand: a silent partial parse is the worst outcome.
 */
final class RequirementsParser
{
    /** Row labels Adobe uses, mapped to the service ids used across the codebase. */
    public const SERVICES = [
        'Composer' => 'composer',
        'Elasticsearch' => 'elasticsearch',
        'OpenSearch' => 'opensearch',
        'MariaDB' => 'mariadb',
        'MySQL' => 'mysql',
        'PHP' => 'php',
        'RabbitMQ' => 'rabbitmq',
        'ActiveMQ Artemis' => 'activemq-artemis',
        'Redis' => 'redis',
        'Valkey' => 'valkey',
        'Varnish' => 'varnish',
        'nginx' => 'nginx',
        'Apache' => 'apache',
    ];

    /** Rows that describe managed cloud products or tooling, not services a repo declares. */
    public const IGNORED_ROWS = [
        'AWS Aurora (MySQL)',
        'AWS S3',
        'AWS MQ',
        'AWS ElastiCache',
        'AWS OpenSearch',
        'AWS Elasticsearch',
        'New Relic',
    ];

    private const TABS = [
        'Commerce on Cloud' => 'cloud',
        'Commerce on-premises' => 'on-premises',
    ];

    /** Only general availability releases and their patches are shipped in the matrix. */
    private const RELEASE_PATTERN = '/^\d+\.\d+\.\d+(-p\d+)?$/';

    private const VERSION_HEADER_PATTERN = '/^(\d+\.\d+\.\d+(?:-[a-z]+\d*)?(?:-p\d+)?)(?:\s*\((?:latest|recommended)\))?$/i';

    /**
     * @param callable(string): string $includeResolver receives an include path such as
     *                                                  /help/_includes/templated/system-requirements-table.md
     */
    public function parse(string $markdown, callable $includeResolver): ParsedRequirements
    {
        $resolved = $this->resolveIncludes($markdown, $includeResolver);
        $result = new ParsedRequirements();

        $tab = null;
        $buffer = '';
        $inScope = false;
        $sections = 0;
        foreach (preg_split('/\R/', $resolved) ?: [] as $line) {
            // Only "## System requirements for ..." sections hold the matrix; other sections
            // (PHP settings, extensions) have their own tables that are out of scope.
            if (preg_match('/^## (.+)$/', $line, $m) === 1) {
                $this->flush($tab, $buffer, $result);
                $tab = null;
                $buffer = '';
                $inScope = str_starts_with($m[1], 'System requirements for ');
                $sections += $inScope ? 1 : 0;
                continue;
            }
            if (!$inScope) {
                continue;
            }
            if (preg_match('/^>\[!TAB (.+)\]\s*$/', $line, $m) === 1) {
                $this->flush($tab, $buffer, $result);
                $name = trim($m[1]);
                if (!isset(self::TABS[$name])) {
                    throw new SyncException(sprintf('Unknown tab "%s" in the requirements page.', $name));
                }
                $tab = self::TABS[$name];
                $buffer = '';
                continue;
            }
            if (preg_match('/^>\[!(BEGINTABS|ENDTABS)\]/', $line) === 1) {
                $this->flush($tab, $buffer, $result);
                $tab = null;
                $buffer = '';
                continue;
            }
            $buffer .= $line . "\n";
        }
        $this->flush($tab, $buffer, $result);

        if ($sections === 0) {
            throw new SyncException('No "System requirements for" sections were found.');
        }
        if ($result->onPremises === []) {
            throw new SyncException('No on-premises requirements tables were found.');
        }
        $this->parseFootnotes($resolved, $result);

        return $result;
    }

    /**
     * @param callable(string): string $includeResolver
     */
    private function resolveIncludes(string $markdown, callable $includeResolver, int $depth = 0): string
    {
        if ($depth > 5) {
            throw new SyncException('Includes nest deeper than 5 levels.');
        }

        return (string) preg_replace_callback(
            '/\{\{\$include\s+([^}\s]+)\s*\}\}/',
            fn(array $m): string => $this->resolveIncludes($includeResolver($m[1]), $includeResolver, $depth + 1),
            $markdown,
        );
    }

    private function flush(?string $tab, string $content, ParsedRequirements $result): void
    {
        $tables = HtmlTables::extract($content);
        if ($tables === []) {
            return;
        }
        if ($tab === null) {
            throw new SyncException('Found a requirements table outside a Cloud or on-premises tab.');
        }
        foreach ($tables as $table) {
            $this->parseTable($tab, $table, $result);
        }
    }

    /**
     * @param array{headers: list<string>, rows: list<list<string>>} $table
     */
    private function parseTable(string $tab, array $table, ParsedRequirements $result): void
    {
        $headers = $table['headers'];
        if (($headers[0] ?? '') !== 'Software dependencies') {
            throw new SyncException(sprintf('Unexpected first table header "%s".', $headers[0] ?? ''));
        }
        $versions = [];
        foreach (array_slice($headers, 1) as $header) {
            if (preg_match(self::VERSION_HEADER_PATTERN, $header, $m) !== 1) {
                throw new SyncException(sprintf('Cannot read the version in table header "%s".', $header));
            }
            $versions[] = $m[1];
        }

        /** @var array<string, array<string, list<string>>> $columns */
        $columns = array_fill_keys($versions, []);
        foreach ($table['rows'] as $row) {
            $label = array_shift($row);
            if ($label === null) {
                continue;
            }
            if (in_array($label, self::IGNORED_ROWS, true)) {
                continue;
            }
            if (!isset(self::SERVICES[$label])) {
                throw new SyncException(sprintf('Unknown row "%s" in a %s table.', $label, $tab));
            }
            if (count($row) !== count($versions)) {
                throw new SyncException(sprintf('Row "%s" has %d cells for %d versions.', $label, count($row), count($versions)));
            }
            $service = self::SERVICES[$label];
            foreach ($versions as $i => $version) {
                $values = self::parseCell($row[$i], $label, $version);
                if ($values !== null) {
                    $columns[$version][$service] = $values;
                }
            }
        }

        foreach ($columns as $version => $services) {
            if (preg_match(self::RELEASE_PATTERN, $version) !== 1) {
                $result->skipped[$version] = 'pre-release';
                continue;
            }
            ksort($services);
            $result->add($tab, $version, $services);
        }
    }

    /**
     * @return list<string>|null null when Adobe's table does not list the service ("--"),
     *                           an empty list when Adobe states "Not supported"
     */
    public static function parseCell(string $cell, string $label = '', string $version = ''): ?array
    {
        $cell = trim($cell);
        if ($cell === '--' || $cell === '') {
            return null;
        }
        if (strcasecmp($cell, 'Not supported') === 0) {
            return [];
        }
        $cell = (string) preg_replace('/\((?:latest|recommended)\)/i', '', $cell);
        $values = [];
        foreach (preg_split('/[,\/]/', $cell) ?: [] as $part) {
            $part = trim($part);
            if (preg_match('/^\d+(?:\.\d+)*\+?$/', $part) !== 1) {
                throw new SyncException(sprintf('Cannot read "%s" for %s in %s.', $cell, $label, $version));
            }
            $values[] = $part;
        }

        return $values;
    }

    private function parseFootnotes(string $markdown, ParsedRequirements $result): void
    {
        $pattern = '/\*\*(?<name>[A-Za-z]+) (?<version>\d+(?:\.\d+)*) reached End of Support \(EOS\) on (?<date>[A-Z][a-z]+ \d{1,2}, \d{4})\.\*\*\s*\R'
            . 'After this date, Adobe Commerce (?<lines>[0-9., and]+?) do not/';
        if (preg_match_all($pattern, $markdown, $matches, PREG_SET_ORDER) === false) {
            throw new SyncException('Could not scan for end of support notes.');
        }
        $mentions = substr_count($markdown, 'reached End of Support (EOS)');
        if ($mentions !== count($matches)) {
            throw new SyncException(sprintf('Found %d end of support notes but could read only %d.', $mentions, count($matches)));
        }
        foreach ($matches as $m) {
            $service = self::SERVICES[$m['name']] ?? null;
            if ($service === null) {
                throw new SyncException(sprintf('Unknown service "%s" in an end of support note.', $m['name']));
            }
            $date = \DateTimeImmutable::createFromFormat('!F j, Y', $m['date']);
            if ($date === false) {
                throw new SyncException(sprintf('Cannot read the date "%s".', $m['date']));
            }
            preg_match_all('/\d+\.\d+\.\d+/', $m['lines'], $lines);
            $key = $service . '@' . $m['version'];
            $result->serviceEol[$key] = [
                'service' => $service,
                'version' => $m['version'],
                'ends' => $date->format('Y-m-d'),
                'lines' => array_values(array_unique($lines[0])),
            ];
        }
    }
}
