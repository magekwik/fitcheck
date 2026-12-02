<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tools;

use Magekwik\FitCheck\Support\Json;
use Magekwik\FitCheck\Support\Versions;

/**
 * Reads Mage-OS's own metapackage metadata (https://repo.mage-os.org/p2/mage-os/product-community-edition.json).
 * Each release carries extra.magento_version, the upstream Magento Open Source version it tracks.
 */
final class MageOsMapping
{
    /**
     * @return array<string, string> Mage-OS version => upstream Magento version
     */
    public function parse(string $json): array
    {
        $data = Json::decodeObject($json);
        $releases = Json::at($data, 'packages', 'mage-os/product-community-edition');
        if (!is_array($releases) || $releases === []) {
            throw new SyncException('Mage-OS metadata has no mage-os/product-community-edition releases.');
        }
        if (isset($data['minified'])) {
            $releases = \Magekwik\FitCheck\Composer\MetadataMinifier::expand($releases);
        }
        $map = [];
        foreach ($releases as $release) {
            if (!is_array($release)) {
                continue;
            }
            $version = Json::string($release['version'] ?? null);
            $upstream = Json::string(Json::at($release, 'extra', 'magento_version'));
            if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
                continue;
            }
            if (!is_string($upstream) || preg_match('/^\d+\.\d+\.\d+(-p\d+)?$/', $upstream) !== 1) {
                continue;
            }
            $map[$version] = $upstream;
        }
        if ($map === []) {
            throw new SyncException('No Mage-OS release declares extra.magento_version.');
        }
        uksort($map, [Versions::class, 'compare']);

        return $map;
    }
}
