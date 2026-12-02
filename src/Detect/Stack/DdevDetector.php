<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Detect\Stack;

use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Repo\FileSource;
use Magekwik\FitCheck\Support\Json;

/**
 * .ddev/config.yaml: php_version, database.type and database.version (older: mariadb_version, mysql_version).
 * Add-on compose files in .ddev/ are read by ComposeDetector.
 */
final class DdevDetector implements StackDetector
{
    private const FILE = '.ddev/config.yaml';

    public function detect(FileSource $files, DetectionNotes $notes): array
    {
        $content = $files->read(self::FILE);
        if ($content === null) {
            return [];
        }
        $data = Support::yaml($content, self::FILE, $notes);
        if ($data === null) {
            return [];
        }
        $finder = Support::finder($content);
        $facts = [];
        $php = $data['php_version'] ?? null;
        if ($php !== null) {
            $line = $finder->find('php_version');
            $raw = Support::scalar($php, Support::lineText($content, $line), 'php_version');
            if ($raw !== null) {
                $facts[] = new StackFact('php', $raw, $raw, self::FILE, $line, StackFact::ENV_LOCAL);
            }
        }
        $type = Json::string(Json::at($data, 'database', 'type'));
        $version = Json::at($data, 'database', 'version');
        if ($type === null) {
            foreach (['mariadb_version' => 'mariadb', 'mysql_version' => 'mysql'] as $key => $service) {
                if (isset($data[$key]) && $data[$key] !== '') {
                    $type = $service;
                    $version = $data[$key];
                }
            }
        }
        if (in_array($type, ['mariadb', 'mysql'], true) && $version !== null) {
            $line = self::databaseVersionLine($content);
            $raw = Support::scalar($version, Support::lineText($content, $line), 'version');
            if ($raw !== null) {
                $facts[] = new StackFact($type, $raw, $type . ':' . $raw, self::FILE, $line, StackFact::ENV_LOCAL);
            }
        }

        return $facts;
    }

    private static function databaseVersionLine(string $content): ?int
    {
        $inDatabase = false;
        foreach (preg_split('/\R/', $content) ?: [] as $i => $line) {
            if (preg_match('/^database:/', $line) === 1) {
                $inDatabase = true;
                continue;
            }
            if ($inDatabase && preg_match('/^\s+version:/', $line) === 1) {
                return $i + 1;
            }
            if (preg_match('/^(mariadb|mysql)_version:/', $line) === 1) {
                return $i + 1;
            }
            if ($inDatabase && preg_match('/^\S/', $line) === 1) {
                $inDatabase = false;
            }
        }

        return null;
    }
}
