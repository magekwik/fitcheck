<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\Matrix;
use Magekwik\FitCheck\Data\MatrixLoader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'matrix:show', description: 'Print the requirements the tool knows for a Magento version')]
final class MatrixShowCommand extends Command
{
    private const SERVICE_LABELS = [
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

    protected function configure(): void
    {
        $this
            ->addArgument('version', InputArgument::OPTIONAL, 'Magento version such as 2.4.8-p5, or a Mage-OS version. Leave out to list known versions.')
            ->addOption('working-dir', 'd', InputOption::VALUE_REQUIRED, 'Directory used to find the data cache', '.')
            ->addOption('cloud', null, InputOption::VALUE_NONE, 'Show the Adobe Commerce on Cloud values');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $workingDir = Options::string($input, 'working-dir') ?? '.';
        $matrix = (new MatrixLoader(DataPaths::bundledDir(), DataPaths::cacheDir($workingDir)))->load();
        $version = Options::argument($input, 'version');

        $output->writeln(sprintf('Matrix data %s (%s)%s', $matrix->generated, $matrix->source, $matrix->isStale() ? ', STALE: run data:update' : ''));

        if ($version === null) {
            return $this->listVersions($matrix, $output);
        }

        $entry = $matrix->version($version);
        if ($entry === null) {
            $upstream = $matrix->mageOsUpstream($version);
            if ($upstream !== null && $matrix->version($upstream) !== null) {
                $output->writeln(sprintf('Mage-OS %s tracks Magento Open Source %s.', $version, $upstream));
                $entry = $matrix->version($upstream);
            }
        }
        if ($entry === null) {
            $output->writeln(sprintf('<error>No matrix entry for %s.</error> Run data:update, or check the version with matrix:show (no argument) for the full list.', $version));

            return 2;
        }

        $cloud = (bool) $input->getOption('cloud');
        $output->writeln(sprintf('Magento %s (%s, %s)', $entry->version, $cloud ? 'Adobe Commerce on Cloud' : 'on-premises', $entry->verified ? 'checked by hand' : 'not yet checked by hand against Adobe\'s page'));
        if ($cloud && $entry->cloudSupported === null) {
            $output->writeln('No Cloud table for this version; showing on-premises values.');
        }
        $table = new Table($output);
        $table->setHeaders(['Service', 'Supported']);
        foreach ($entry->supportedFor($cloud) as $service => $values) {
            $table->addRow([self::SERVICE_LABELS[$service] ?? $service, $values === [] ? 'Not supported' : implode(', ', $values)]);
        }
        $table->render();
        $output->writeln('Composer will install on PHP: ' . ($entry->installablePhp ?? 'unknown'));

        $line = $matrix->line($entry->line);
        if ($line !== null) {
            $output->writeln(sprintf(
                'Adobe\'s lifecycle for %s: GA %s, standard support ends %s, extended support ends %s',
                $entry->line,
                $line['ga'] ?? 'unknown',
                $line['standard_support_ends'] ?? 'unknown',
                $line['extended_support_ends'] ?? 'not announced',
            ));
        }

        return 0;
    }

    private function listVersions(Matrix $matrix, OutputInterface $output): int
    {
        $byLine = [];
        foreach ($matrix->versions() as $version => $entry) {
            $byLine[$entry->line][] = $version;
        }
        foreach ($byLine as $line => $versions) {
            $output->writeln(sprintf('%s: %s', $line, implode(', ', $versions)));
        }

        return 0;
    }
}
