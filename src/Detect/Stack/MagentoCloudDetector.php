<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;

/**
 * Adobe Commerce on Cloud and Platform.sh: .magento.app.yaml (type: php:8.3, composer version)
 * and .magento/services.yaml (type: mariadb:10.11 and so on). On Cloud the "mysql" type is MariaDB.
 */
final class MagentoCloudDetector implements StackDetector
{
    private const SERVICE_TYPES = [
        'mysql' => 'mariadb',
        'mariadb' => 'mariadb',
        'oracle-mysql' => 'mysql',
        'opensearch' => 'opensearch',
        'elasticsearch' => 'elasticsearch',
        'redis' => 'redis',
        'valkey' => 'valkey',
        'rabbitmq' => 'rabbitmq',
        'varnish' => 'varnish',
    ];

    public static function isCloudRepo(FileSource $files): bool
    {
        return $files->read('.magento.app.yaml') !== null;
    }

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $facts = [];
        foreach (['.magento.app.yaml', '.platform.app.yaml'] as $path) {
            $content = $files->read($path);
            if ($content === null) {
                continue;
            }
            $data = Support::yaml($content, $path, $notes);
            if ($data === null) {
                continue;
            }
            $finder = Support::finder($content);
            $type = Json::string($data['type'] ?? null);
            if ($type !== null && preg_match('/^php:(\d+(?:\.\d+)*)/', $type, $m) === 1) {
                $facts[] = new StackFact('php', $m[1], $type, $path, $finder->find($type), StackFact::ENV_PRODUCTION);
            }
            $composer = Json::string(Json::at($data, 'dependencies', 'php', 'composer/composer'));
            if ($composer !== null && preg_match('/^v?(\d+(?:\.\d+)*)/', $composer, $m) === 1) {
                $facts[] = new StackFact('composer', $m[1], $composer, $path, $finder->find('composer/composer'), StackFact::ENV_PRODUCTION);
            }
        }
        foreach (['.magento/services.yaml', '.platform/services.yaml'] as $path) {
            $content = $files->read($path);
            if ($content === null) {
                continue;
            }
            $data = Support::yaml($content, $path, $notes);
            if ($data === null) {
                continue;
            }
            $finder = Support::finder($content);
            foreach ($data as $service) {
                $type = Json::string(Json::at($service, 'type'));
                if ($type === null || preg_match('/^([a-z-]+):(\S+)$/', $type, $m) !== 1) {
                    continue;
                }
                $id = self::SERVICE_TYPES[$m[1]] ?? null;
                if ($id === null) {
                    continue;
                }
                $version = preg_match('/^(\d+(?:\.\d+)*)/', $m[2], $v) === 1 ? $v[1] : null;
                $facts[] = new StackFact($id, $version, $type, $path, $finder->find($type), StackFact::ENV_PRODUCTION);
            }
        }

        return $facts;
    }
}
