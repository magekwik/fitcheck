<?php

declare(strict_types=1);

/*
 * Writes data/build-images.json: the Docker image that the build template (init --build) uses for
 * each database and search version the matrix lists for the lines it supports. MariaDB and MySQL
 * publish major.minor tags; OpenSearch publishes only full versions, so its newest matching patch is
 * taken from Docker Hub. Review the diff by hand before committing, as with the matrix.
 *
 * Usage: php tools/sync-build-images.php [--check]   (--check exits 1 if a listed tag is missing)
 */

require __DIR__ . '/../vendor/autoload.php';

use Magekwik\FitCheck\Support\Json;

const LINES = ['2.4.6', '2.4.7', '2.4.8', '2.4.9'];
const REPOS = [
    'mariadb' => 'library/mariadb',
    'mysql' => 'library/mysql',
    'opensearch' => 'opensearchproject/opensearch',
];

$root = dirname(__DIR__);
$check = in_array('--check', $argv, true);
$matrix = Json::decodeObject((string) file_get_contents($root . '/data/matrix.json'));

$wanted = [];
foreach (Json::map(Json::at($matrix, 'versions')) as $version) {
    if (!in_array(Json::string(Json::at($version, 'line')), LINES, true)) {
        continue;
    }
    foreach (array_keys(REPOS) as $service) {
        foreach (Json::stringList(Json::at($version, 'supported', $service)) as $value) {
            $wanted[$service][$value] = true;
        }
    }
}

$images = [];
$missing = [];
foreach ($wanted as $service => $values) {
    $values = array_map('strval', array_keys($values));
    usort($values, static fn(string $a, string $b): int => version_compare($a, $b));
    foreach ($values as $value) {
        $tag = match ($service) {
            'opensearch' => newestPatch(REPOS[$service], (string) $value),
            default => tagExists(REPOS[$service], (string) $value) ? (string) $value : null,
        };
        if ($tag === null) {
            $missing[] = "$service $value";
            continue;
        }
        $images[$service][(string) $value] = str_replace('library/', '', REPOS[$service]) . ':' . $tag;
    }
}

if ($missing !== []) {
    fwrite(STDERR, 'No image tag for: ' . implode(', ', $missing) . "\n");
}
if ($check) {
    exit($missing === [] ? 0 : 1);
}

$data = [
    'about' => 'Docker images the build template uses for each database and search version in the matrix (lines ' . implode(', ', LINES) . '). Written by tools/sync-build-images.php from Docker Hub, then reviewed. OpenSearch has no major.minor tags, so the newest patch of that version is pinned.',
    'generated' => date('Y-m-d'),
    'images' => $images,
];
file_put_contents($root . '/data/build-images.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "Wrote data/build-images.json\n";

function tagExists(string $repo, string $tag): bool
{
    $headers = @get_headers("https://hub.docker.com/v2/repositories/$repo/tags/$tag");

    return is_array($headers) && str_contains((string) $headers[0], '200');
}

/** The newest X.Y.Z tag that starts with the version ("3" gives the newest 3.x.y, "2.19" the newest 2.19.z). */
function newestPatch(string $repo, string $version): ?string
{
    $json = @file_get_contents("https://hub.docker.com/v2/repositories/$repo/tags?page_size=100&name=" . rawurlencode($version . '.'));
    $data = is_string($json) ? Json::decodeObject($json) : null;
    $tags = [];
    foreach (Json::list(Json::at($data, 'results')) as $result) {
        $name = (string) Json::string(Json::at($result, 'name'));
        if (preg_match('/^\d+\.\d+\.\d+$/', $name) === 1 && str_starts_with($name, $version . '.')) {
            $tags[] = $name;
        }
    }
    usort($tags, static fn(string $a, string $b): int => version_compare($a, $b));

    return $tags === [] ? null : $tags[count($tags) - 1];
}
