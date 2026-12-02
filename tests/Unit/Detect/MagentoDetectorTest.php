<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Unit\Detect;

use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\MatrixLoader;
use Magekwik\FitCheck\Detect\MagentoDetector;
use Magekwik\FitCheck\Detect\MagentoInfo;
use PHPUnit\Framework\TestCase;

final class MagentoDetectorTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $packages
     */
    private function detect(array $packages, Config $config = new Config(), array $frameworkMap = []): MagentoInfo
    {
        $lock = Lock::parse((string) json_encode(['packages' => $packages]));
        $matrix = (new MatrixLoader(DataPaths::bundledDir(), null))->load();

        return (new MagentoDetector($matrix, $frameworkMap))->detect($lock, $config);
    }

    public function testOpenSource(): void
    {
        $info = $this->detect([['name' => 'magento/product-community-edition', 'version' => '2.4.7-p3']]);
        self::assertSame(['2.4.7-p3', 'open-source', 'magento/product-community-edition'], [$info->version, $info->edition, $info->detectedFrom]);
    }

    public function testCommerceWinsOverCommunity(): void
    {
        $info = $this->detect([
            ['name' => 'magento/product-community-edition', 'version' => '2.4.8-p3'],
            ['name' => 'magento/product-enterprise-edition', 'version' => '2.4.8-p3'],
            ['name' => 'magento/magento-cloud-metapackage', 'version' => '2.4.8-p3'],
        ]);
        self::assertSame(['2.4.8-p3', 'commerce'], [$info->version, $info->edition]);
    }

    public function testCloudMetapackageAlone(): void
    {
        $info = $this->detect([['name' => 'magento/magento-cloud-metapackage', 'version' => '2.4.8-p3']]);
        self::assertSame(['2.4.8-p3', 'commerce'], [$info->version, $info->edition]);
    }

    public function testMageOsUsesExtraMagentoVersion(): void
    {
        $info = $this->detect([['name' => 'mage-os/product-community-edition', 'version' => '9.9.9', 'extra' => ['magento_version' => '2.4.9']]]);
        self::assertSame(['2.4.9', 'mage-os', '9.9.9'], [$info->version, $info->edition, $info->distributionVersion]);
    }

    public function testMageOsFallsBackToTheMatrixMapping(): void
    {
        $info = $this->detect([['name' => 'mage-os/product-community-edition', 'version' => '2.2.0']]);
        self::assertSame('2.4.8-p4', $info->version);
    }

    public function testMagento2BaseFallback(): void
    {
        self::assertSame('2.4.6-p13', $this->detect([['name' => 'magento/magento2-base', 'version' => '2.4.6-p13']])->version);
    }

    public function testFrameworkFallbackUsesMetapackageData(): void
    {
        $info = $this->detect([['name' => 'magento/framework', 'version' => '103.0.7-p3']], new Config(), ['103.0.7-p3' => '2.4.7-p3']);
        self::assertSame('2.4.7-p3', $info->version);
        self::assertNull($this->detect([['name' => 'magento/framework', 'version' => '103.0.7-p3']])->version, 'unknown stays unknown');
    }

    public function testNoMagentoIsUnknown(): void
    {
        self::assertNull($this->detect([['name' => 'symfony/console', 'version' => '6.4.1']])->version);
    }

    public function testConfigOverride(): void
    {
        $info = $this->detect([], new Config(magentoVersion: '2.4.7-p3', magentoEdition: 'commerce'));
        self::assertSame(['2.4.7-p3', 'commerce', '.magekwik-fitcheck.yml'], [$info->version, $info->edition, $info->detectedFrom]);
    }
}
