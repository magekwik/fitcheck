<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Command;

use Magekwik\FitCheck\Check\Readiness\HttpPackageRepository;
use Magekwik\FitCheck\Check\Readiness\ReadinessSources;
use Magekwik\FitCheck\Check\Readiness\RecordedPackageRepository;
use Magekwik\FitCheck\Data\MetapackageData;
use Magekwik\FitCheck\Engine\Engine;
use Magekwik\FitCheck\Repo\DirectorySource;
use Magekwik\FitCheck\Report\Report;
use Magekwik\FitCheck\Support\Json;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'readiness', description: 'How far the store is from a target Magento version')]
final class ReadinessCommand extends AbstractRunCommand
{
    protected function configure(): void
    {
        $this->configureCommon();
        $this
            ->addOption('target', 't', InputOption::VALUE_REQUIRED, 'Target Magento version, for example 2.4.9 or 2.4.8-p5')
            ->addOption('packagist-fixtures', null, InputOption::VALUE_REQUIRED, 'Test only: read recorded Packagist responses from a directory');
        $fixtures = $this->getDefinition()->getOption('packagist-fixtures');
        if (method_exists($fixtures, 'setHidden')) {
            $fixtures->setHidden(true);
        }
    }

    protected function produce(Engine $engine, RunSetup $setup, InputInterface $input, OutputInterface $output): Report
    {
        $target = Options::string($input, 'target');
        if ($target === null) {
            throw new UsageException('readiness needs --target, for example --target=2.4.9.');
        }
        $target = ltrim($target, 'v');
        if (preg_match('/^\d+\.\d+\.\d+(-p\d+)?$/', $target) !== 1) {
            throw new UsageException(sprintf('--target "%s" must look like 2.4.9 or 2.4.8-p5.', $target));
        }
        $target = $setup->matrix->mageOsUpstream($target) ?? $target;

        $fixtures = Options::string($input, 'packagist-fixtures');
        $packages = $fixtures !== null
            ? new RecordedPackageRepository($fixtures)
            : ($setup->offline ? null : new HttpPackageRepository());

        [$require, $source] = $this->targetRequire($target, $setup->offline || $fixtures !== null);

        return $engine->readiness(new DirectorySource($setup->workingDir, $setup->filter), $target, new ReadinessSources($require, $source, $packages));
    }

    /**
     * Bundled data/metapackages first, then the Mage-OS mirror (Magento Open Source metadata, no credentials).
     *
     * @return array{?array<string, string>, ?string}
     */
    private function targetRequire(string $target, bool $offline): array
    {
        $bundled = MetapackageData::bundled()->get($target);
        if ($bundled !== null) {
            return [$bundled['require'], 'bundled data/metapackages/' . $target . '.json'];
        }
        if ($offline) {
            return [null, null];
        }
        $releases = (new HttpPackageRepository(HttpPackageRepository::MAGE_OS_MIRROR, 30))->releases('magento/product-community-edition') ?? [];
        foreach ($releases as $release) {
            if (Json::string($release['version'] ?? null) === $target) {
                return [array_change_key_case(Json::stringMap($release['require'] ?? null), CASE_LOWER), HttpPackageRepository::MAGE_OS_MIRROR . 'magento/product-community-edition.json'];
            }
        }

        return [null, null];
    }
}
