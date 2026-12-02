<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Composer\LockPackage;
use Magekwik\FitCheck\Detect\StackFact;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK002: will the locked packages install on the PHP versions this repo runs?
 */
final class MK002PhpRuntime implements CheckInterface
{
    private const LISTED = 5;

    public function id(): string
    {
        return 'MK002';
    }

    public function run(Context $context): array
    {
        $lock = $context->state->lock;
        $php = array_values(array_filter($context->state->stack, static fn(StackFact $f): bool => $f->service === 'php' && $f->version !== null));
        if ($lock === null || $php === []) {
            return [];
        }

        /** @var array<string, list<StackFact>> $byVersion */
        $byVersion = [];
        foreach ($php as $fact) {
            $byVersion[(string) $fact->version][] = $fact;
        }

        $findings = [];
        foreach ($byVersion as $version => $facts) {
            $failing = [];
            foreach ($lock->packages as $package) {
                $constraint = $package->requiresPhp();
                if ($constraint !== null && Versions::isValidConstraint($constraint) && !self::allows($constraint, $version)) {
                    $failing[] = $package;
                }
            }
            if ($failing !== []) {
                $findings[] = $this->unsupported($version, $facts, $failing);
            }
        }

        array_push($findings, ...$this->extensions($context));

        $platform = array_values(array_filter($php, static fn(StackFact $f): bool => $f->environment === StackFact::ENV_PLATFORM));
        $runtimes = array_values(array_filter($php, static fn(StackFact $f): bool => $f->isRuntime()));
        if ($platform !== [] && $runtimes !== []) {
            $platformMinor = self::minor((string) $platform[0]->version);
            $runtimeMinors = array_values(array_unique(array_map(static fn(StackFact $f): string => self::minor((string) $f->version), $runtimes)));
            if (!in_array($platformMinor, $runtimeMinors, true)) {
                $findings[] = new Finding(
                    'MK002',
                    'MK002.platform-drift',
                    Severity::WARNING,
                    sprintf('composer.json resolves for PHP %s but the stack runs PHP %s', $platform[0]->version, implode(', ', $runtimeMinors)),
                    sprintf(
                        'config.platform.php in composer.json is %s, so Composer picks package versions for PHP %s. The repo runs PHP %s (%s). The lock can hold versions that do not fit the PHP you run, or miss newer ones that do.',
                        $platform[0]->version,
                        $platformMinor,
                        implode(', ', $runtimeMinors),
                        implode(', ', array_map(static fn(StackFact $f): string => $f->location(), $runtimes)),
                    ),
                    ['type' => 'php', 'name' => 'platform', 'found' => $platform[0]->version, 'expected' => $runtimeMinors],
                    Finding::location('composer.json', $platform[0]->line),
                    sprintf('Set config.platform.php to the lowest PHP you run in production (for example "%s.0"), then run composer update --lock and commit composer.lock.', $runtimeMinors[0]),
                );
            }
        }

        return $findings;
    }

    /**
     * "8.3" stands for any 8.3 release: it is allowed when 8.3.0 or a late 8.3 patch is.
     */
    public static function allows(string $constraint, string $php): bool
    {
        if (Versions::satisfies($php, $constraint)) {
            return true;
        }

        return substr_count($php, '.') === 1 && Versions::satisfies($php . '.99', $constraint);
    }

    private static function minor(string $version): string
    {
        return preg_match('/^(\d+\.\d+)/', $version, $m) === 1 ? $m[1] : $version;
    }

    /**
     * @param list<StackFact> $facts
     * @param list<LockPackage> $failing
     */
    private function unsupported(string $version, array $facts, array $failing): Finding
    {
        $blocking = false;
        foreach ($facts as $fact) {
            $blocking = $blocking || ($fact->isRuntime() && !$fact->isLocal());
        }
        $severity = $blocking ? Severity::ERROR : Severity::WARNING;
        $count = count($failing);
        $listed = array_map(
            static fn(LockPackage $p): string => sprintf('%s %s (php %s)', $p->name, $p->version, (string) $p->requiresPhp()),
            array_slice($failing, 0, self::LISTED),
        );
        $more = $count > self::LISTED ? sprintf(' and %d more (see the JSON report)', $count - self::LISTED) : '';
        $where = implode(', ', array_map(static fn(StackFact $f): string => $f->location() . ($f->environment === StackFact::ENV_UNKNOWN ? '' : ' (' . $f->environment . ')'), $facts));
        $names = array_map(static fn(LockPackage $p): string => $p->name, $failing);

        return new Finding(
            'MK002',
            'MK002.php-unsupported',
            $severity,
            sprintf('%d %s not allow PHP %s', $count, $count === 1 ? 'package does' : 'packages do', $version),
            sprintf('PHP %s runs in %s, but these locked packages do not allow it: %s%s. composer install fails on this PHP.%s', $version, $where, implode('; ', $listed), $more, $blocking ? '' : ' Only local development files or config.platform use this PHP, so this is a warning.'),
            ['type' => 'php', 'name' => 'php', 'found' => $version, 'packages' => $names],
            Finding::location($facts[0]->sourceFile, $facts[0]->line),
            sprintf('Update those packages to releases that allow PHP %s (composer update <package> --with-all-dependencies), or run a PHP version they allow.', $version),
            false,
            ['packages' => array_map(static fn(LockPackage $p): array => ['name' => $p->name, 'version' => $p->version, 'php' => $p->requiresPhp()], $failing)],
        );
    }

    /**
     * ext-* requirements against config.platform entries. Installed extensions are never guessed.
     *
     * @return list<Finding>
     */
    private function extensions(Context $context): array
    {
        $json = $context->state->composerJson;
        $lock = $context->state->lock;
        if ($json === null || $lock === null) {
            return [];
        }
        $declared = array_filter($json->platform(), static fn(string $name): bool => str_starts_with($name, 'ext-'), ARRAY_FILTER_USE_KEY);
        $findings = [];
        foreach ($declared as $ext => $version) {
            $failing = [];
            foreach ($lock->packages as $package) {
                $constraint = $package->require[$ext] ?? null;
                if ($constraint !== null && $constraint !== '*' && Versions::isValidConstraint($constraint) && !Versions::satisfies($version, $constraint)) {
                    $failing[] = sprintf('%s (%s %s)', $package->name, $ext, $constraint);
                }
            }
            if ($failing !== []) {
                $findings[] = new Finding(
                    'MK002',
                    'MK002.ext-unsatisfied',
                    Severity::WARNING,
                    sprintf('%s %s in config.platform does not satisfy %d package(s)', $ext, $version, count($failing)),
                    sprintf('composer.json declares %s %s in config.platform, but %s need a different version.', $ext, $version, implode('; ', $failing)),
                    ['type' => 'extension', 'name' => $ext, 'found' => $version],
                    Finding::location('composer.json'),
                    sprintf('Set config.platform.%s to the version your servers run, then run composer update --lock.', $ext),
                );
            }
        }

        return $findings;
    }
}
