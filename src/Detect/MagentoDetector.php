<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect;

use Magekwik\FitCheck\Composer\Lock;
use Magekwik\FitCheck\Config\Config;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Support\Json;

/**
 * Magento version and edition from composer.lock (see docs/02-architecture.md, Detect).
 */
final class MagentoDetector
{
    /**
     * @param array<string, string> $frameworkToMagento magento/framework version => Magento version (from data/metapackages)
     */
    public function __construct(
        private readonly Matrix $matrix,
        private readonly array $frameworkToMagento = [],
    ) {}

    public function detect(?Lock $lock, Config $config): MagentoInfo
    {
        $detected = $lock === null ? MagentoInfo::unknown() : $this->fromLock($lock);
        if ($config->magentoVersion !== null) {
            return new MagentoInfo(
                $config->magentoVersion,
                $config->magentoEdition ?? $detected->edition ?? MagentoInfo::OPEN_SOURCE,
                $detected->distributionVersion,
                Config::FILE,
                $config->magentoVersion,
            );
        }
        if ($config->magentoEdition !== null && $detected->edition !== $config->magentoEdition) {
            return new MagentoInfo($detected->version, $config->magentoEdition, $detected->distributionVersion, $detected->detectedFrom, $detected->rawVersion);
        }

        return $detected;
    }

    private function fromLock(Lock $lock): MagentoInfo
    {
        $enterprise = $lock->get('magento/product-enterprise-edition');
        if ($enterprise !== null) {
            return new MagentoInfo(self::clean($enterprise->version), MagentoInfo::COMMERCE, null, $enterprise->name, $enterprise->version);
        }
        $cloud = $lock->get('magento/magento-cloud-metapackage');
        if ($cloud !== null) {
            $version = self::clean($cloud->version);

            return new MagentoInfo(self::isRelease($version) ? $version : null, MagentoInfo::COMMERCE, null, $cloud->name, $cloud->version);
        }
        $community = $lock->get('magento/product-community-edition');
        if ($community !== null) {
            return new MagentoInfo(self::clean($community->version), MagentoInfo::OPEN_SOURCE, null, $community->name, $community->version);
        }
        $mageOs = $lock->get('mage-os/product-community-edition');
        if ($mageOs !== null) {
            $distribution = self::clean($mageOs->version);
            $upstream = Json::string(Json::at($mageOs->extra, 'magento_version')) ?? $this->matrix->mageOsUpstream($distribution);

            return new MagentoInfo($upstream, MagentoInfo::MAGE_OS, $distribution, $mageOs->name, $mageOs->version);
        }
        $base = $lock->get('magento/magento2-base');
        if ($base !== null) {
            return new MagentoInfo(self::clean($base->version), MagentoInfo::OPEN_SOURCE, null, $base->name, $base->version);
        }
        $framework = $lock->get('magento/framework');
        if ($framework !== null) {
            $version = $this->frameworkToMagento[self::clean($framework->version)] ?? null;

            return $version === null
                ? MagentoInfo::unknown($framework->name, 'framework ' . $framework->version)
                : new MagentoInfo($version, MagentoInfo::OPEN_SOURCE, null, $framework->name, $framework->version);
        }

        return MagentoInfo::unknown();
    }

    private static function clean(string $version): string
    {
        return ltrim(trim($version), 'vV');
    }

    private static function isRelease(string $version): bool
    {
        return preg_match('/^\d+\.\d+\.\d+(-p\d+)?$/', $version) === 1;
    }
}
