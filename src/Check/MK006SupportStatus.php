<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Detect\MagentoInfo;
use Magekwik\FitCheck\Support\Clock;
use Magekwik\FitCheck\Support\Versions;

/**
 * MK006: is the Magento release line, PHP or a service past its end of support?
 * Lifecycle dates are Adobe's for Adobe Commerce; Open Source and Mage-OS get wording that says so.
 */
final class MK006SupportStatus implements CheckInterface
{
    public const SOON_DAYS = 180;

    public function id(): string
    {
        return 'MK006';
    }

    public function run(Context $context): array
    {
        $findings = [];
        $version = $context->magentoVersion();
        $line = $version === null ? null : Versions::line($version);
        if ($line !== null) {
            $finding = $this->magento($context, $line);
            if ($finding !== null) {
                $findings[] = $finding;
            }
        }
        array_push($findings, ...$this->php($context));
        if ($line !== null) {
            array_push($findings, ...$this->services($context, $line));
        }

        return $findings;
    }

    private function magento(Context $context, string $line): ?Finding
    {
        $dates = $context->matrix->line($line);
        $standard = $dates['standard_support_ends'] ?? null;
        $end = $standard === null ? null : Clock::date($standard);
        if ($end === null) {
            return null;
        }
        $extended = $dates['extended_support_ends'] ?? null;
        $whose = $context->state->magento->edition === MagentoInfo::COMMERCE ? 'Adobe\'s lifecycle policy' : 'Adobe\'s lifecycle for this release line (published for Adobe Commerce)';
        $extendedText = $extended !== null && $extended >= $context->today->format('Y-m-d')
            ? sprintf(' Extended support, for Adobe Commerce customers only, runs until %s.', Labels::date($extended))
            : ($extended !== null ? sprintf(' Extended support ended on %s.', Labels::date($extended)) : ' No extended support has been announced.');

        if ($context->today > $end) {
            return new Finding(
                'MK006',
                'MK006.magento-eol',
                Severity::WARNING,
                sprintf('Magento %s standard support ended on %s', $line, Labels::date($standard)),
                sprintf('Under %s, standard support for %s ended on %s, so it no longer gets quality fixes.%s', $whose, $line, Labels::date($standard), $extendedText),
                ['type' => 'magento', 'name' => $line, 'found' => $standard],
                Finding::location('composer.lock'),
                sprintf('Plan the upgrade to a supported release line. Run magekwik-fitcheck readiness --target=%s to see what stands in the way.', $context->matrix->newestVersion() ?? 'the newest release'),
            );
        }
        $days = $context->today->diff($end)->days;
        if ($days <= self::SOON_DAYS) {
            return new Finding(
                'MK006',
                'MK006.magento-eol-soon',
                Severity::INFO,
                sprintf('Magento %s standard support ends on %s', $line, Labels::date($standard)),
                sprintf('Under %s, standard support for %s ends on %s, in %d days.%s', $whose, $line, Labels::date($standard), $days, $extendedText),
                ['type' => 'magento', 'name' => $line, 'found' => $standard],
                Finding::location('composer.lock'),
                'Plan the upgrade to the next release line now.',
            );
        }

        return null;
    }

    /**
     * @return list<Finding>
     */
    private function php(Context $context): array
    {
        $findings = [];
        $seen = [];
        foreach ($context->state->runtimeFacts() as $fact) {
            if ($fact->service !== 'php' || $fact->version === null || $fact->isLocal()) {
                continue;
            }
            $minor = preg_match('/^(\d+\.\d+)/', $fact->version, $m) === 1 ? $m[1] : null;
            if ($minor === null || isset($seen[$minor])) {
                continue;
            }
            $seen[$minor] = true;
            $ends = $context->eol->phpSecurityEnds($minor);
            if ($ends === null || $ends >= $context->today->format('Y-m-d')) {
                continue;
            }
            $findings[] = new Finding(
                'MK006',
                'MK006.php-eol',
                Severity::WARNING,
                sprintf('PHP %s no longer gets security fixes', $minor),
                sprintf('PHP %s in %s reached the end of security support on %s (php.net). Security holes found since then are not fixed, which also puts PCI compliance at risk.', $minor, Labels::where($fact->sourceFile, $fact->line), Labels::date($ends)),
                ['type' => 'php', 'name' => 'php', 'found' => $minor],
                Finding::location($fact->sourceFile, $fact->line),
                'Move to a PHP version that Magento supports and that php.net still supports. See magekwik-fitcheck matrix:show for the PHP versions your Magento release supports.',
            );
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function services(Context $context, string $line): array
    {
        $findings = [];
        foreach ($context->eol->services() as $entry) {
            if (!in_array($line, $entry['lines'], true) || $entry['ends'] > $context->today->format('Y-m-d')) {
                continue;
            }
            foreach ($context->state->runtimeFacts() as $fact) {
                if ($fact->service !== $entry['service'] || $fact->version === null || VersionMatcher::matchOne($fact->version, $entry['version']) !== VersionMatcher::MATCH) {
                    continue;
                }
                $findings[] = new Finding(
                    'MK006',
                    'MK006.service-eol',
                    Severity::INFO,
                    sprintf('%s %s reached end of support for Magento %s', Labels::service($fact->service), $entry['version'], $line),
                    sprintf('Adobe states that %s %s reached end of support on %s for Magento %s. It is used in %s.', Labels::service($fact->service), $entry['version'], Labels::date($entry['ends']), $line, Labels::where($fact->sourceFile, $fact->line)),
                    ['type' => 'service', 'name' => $fact->service, 'found' => $entry['version']],
                    Finding::location($fact->sourceFile, $fact->line),
                    $fact->service === 'mysql'
                        ? 'Plan the move to a MariaDB version supported by your Magento release.'
                        : 'Plan the move to a supported version. See magekwik-fitcheck matrix:show.',
                );
            }
        }

        return $findings;
    }
}
