<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

final class Labels
{
    private const SERVICES = [
        'php' => 'PHP',
        'composer' => 'Composer',
        'mariadb' => 'MariaDB',
        'mysql' => 'MySQL',
        'opensearch' => 'OpenSearch',
        'elasticsearch' => 'Elasticsearch',
        'redis' => 'Redis',
        'valkey' => 'Valkey',
        'rabbitmq' => 'RabbitMQ',
        'activemq-artemis' => 'ActiveMQ Artemis',
        'varnish' => 'Varnish',
        'nginx' => 'nginx',
        'apache' => 'Apache',
    ];

    public static function service(string $id): string
    {
        return self::SERVICES[$id] ?? $id;
    }

    /**
     * @param list<string> $values
     */
    public static function list(array $values, string $empty = 'none'): string
    {
        return $values === [] ? $empty : implode(', ', $values);
    }

    /** "docker-compose.yml line 14" */
    public static function where(string $file, ?int $line): string
    {
        return $line === null ? $file : sprintf('%s line %d', $file, $line);
    }

    public static function date(?string $ymd): string
    {
        if ($ymd === null) {
            return 'unknown';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);

        return $date === false ? $ymd : $date->format('j M Y');
    }
}
