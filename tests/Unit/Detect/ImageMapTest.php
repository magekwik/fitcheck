<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Detect;

use Magekwik\FitCheck\Detect\ImageMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageMapTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string, ?string}>
     */
    public static function images(): iterable
    {
        yield 'official' => ['mariadb:10.11.6-jammy', 'mariadb', '10.11.6'];
        yield 'php variant' => ['php:8.3-fpm-alpine', 'php', '8.3'];
        yield 'registry' => ['docker.io/library/mariadb:10.6', 'mariadb', '10.6'];
        yield 'ecr mirror' => ['public.ecr.aws/docker/library/redis:7.2-alpine', 'redis', '7.2'];
        yield 'vendor image' => ['opensearchproject/opensearch:2.12.0', 'opensearch', '2.12.0'];
        yield 'elastic registry' => ['docker.elastic.co/elasticsearch/elasticsearch:8.11.4', 'elasticsearch', '8.11.4'];
        yield 'latest' => ['mariadb:latest', 'mariadb', null];
        yield 'untagged' => ['redis', 'redis', null];
        yield 'digest only' => ['mariadb@sha256:abc', 'mariadb', null];
        yield 'v prefix' => ['valkey/valkey:v8.1', 'valkey', '8.1'];
        yield 'warden' => ['wardenenv/php-fpm:8.3-magento2', 'php', '8.3'];
        yield 'percona is mysql' => ['percona:8.0', 'mysql', '8.0'];
        yield 'unknown image' => ['mailhog/mailhog:v1.0.1', null, null];
    }

    #[DataProvider('images')]
    public function testResolvesImages(string $reference, ?string $service, ?string $version): void
    {
        $resolved = ImageMap::bundled()->resolve($reference);
        self::assertSame($service, $resolved['service'] ?? null);
        self::assertSame($version, $resolved['version'] ?? null);
    }
}
