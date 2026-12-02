<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Application;
use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\MatrixLoader;
use Magekwik\FitCheck\Data\SchemaValidator;
use Magekwik\FitCheck\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Downloads the latest matrix.json from the data repository's latest release into the cache.
 * A failed download is not an error: the bundled data stays in use (docs/04-data.md, Freshness).
 */
#[AsCommand(name: 'data:update', description: 'Fetch the latest matrix data into the cache')]
final class DataUpdateCommand extends Command
{
    public const DEFAULT_URL = 'https://github.com/magekwik/fitcheck-data/releases/latest/download/matrix.json';

    protected function configure(): void
    {
        $this
            ->addOption('working-dir', 'd', InputOption::VALUE_REQUIRED, 'Repository whose cache directory to use when XDG_CACHE_HOME is not set', '.')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'https:// URL or local file to read matrix.json from (default: MAGEKWIK_FITCHECK_DATA_URL, else the latest data release)')
            ->addOption('offline', null, InputOption::VALUE_NONE, 'Do nothing and keep the current data');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $workingDir = Options::string($input, 'working-dir') ?? '.';
        $cacheDir = DataPaths::cacheDir((string) (realpath($workingDir) ?: $workingDir));
        $current = (new MatrixLoader(DataPaths::bundledDir(), $cacheDir))->load();
        $env = getenv('MAGEKWIK_FITCHECK_DATA_URL');
        $url = Options::string($input, 'url') ?? (is_string($env) && $env !== '' ? $env : self::DEFAULT_URL);

        if ((bool) $input->getOption('offline')) {
            $output->writeln(sprintf('Offline: nothing downloaded. Using %s matrix data generated %s.', $current->source, $current->generated));

            return 0;
        }
        if (preg_match('#^https://#', $url) === 1) {
            $context = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => Application::NAME . '/' . Application::version()]]);
            $json = @file_get_contents($url, false, $context);
        } elseif (!str_contains($url, '://') && is_file($url)) {
            $json = @file_get_contents($url);
        } else {
            $output->writeln('<error>--url must be an https:// URL or an existing local file.</error>');

            return 2;
        }
        if ($json === false || $json === '') {
            $output->writeln(sprintf('Could not download %s. Using %s matrix data generated %s.', $url, $current->source, $current->generated));

            return 0;
        }
        $errors = SchemaValidator::errors($json, DataPaths::bundledDir() . '/matrix.schema.json');
        if ($errors !== []) {
            $output->writeln(sprintf('The downloaded matrix does not match the schema (%s), so it was not stored. Using %s matrix data generated %s.', $errors[0], $current->source, $current->generated));

            return 0;
        }
        $generated = Json::string(Json::at(Json::decodeObject($json), 'generated')) ?? 'unknown';
        if (!is_dir($cacheDir) && !@mkdir($cacheDir, 0o777, true) && !is_dir($cacheDir)) {
            $output->writeln(sprintf('Cannot create %s. Using %s matrix data generated %s.', $cacheDir, $current->source, $current->generated));

            return 0;
        }
        if (@file_put_contents($cacheDir . '/matrix.json', $json) === false) {
            $output->writeln(sprintf('Cannot write %s/matrix.json. Using %s matrix data generated %s.', $cacheDir, $current->source, $current->generated));

            return 0;
        }
        $bundled = (new MatrixLoader(DataPaths::bundledDir(), null))->load();
        $output->writeln(sprintf(
            'Stored matrix data generated %s in %s. %s',
            $generated,
            $cacheDir,
            strcmp($generated, $bundled->generated) > 0
                ? 'It replaces the bundled data from ' . $bundled->generated . '.'
                : 'It is not newer than the bundled data (' . $bundled->generated . '), so the bundled data stays in use.',
        ));

        return 0;
    }
}
