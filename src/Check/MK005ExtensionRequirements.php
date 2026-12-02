<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

use Magekwik\FitCheck\Composer\LockPackage;

/**
 * MK005: do third-party Magento modules declare support for the Magento version in use?
 */
final class MK005ExtensionRequirements implements CheckInterface
{
    public const TYPES = ['magento2-module', 'magento2-theme', 'magento2-language', 'magento2-library', 'magento2-component'];

    public function id(): string
    {
        return 'MK005';
    }

    public static function inScope(LockPackage $package): bool
    {
        return in_array($package->type, self::TYPES, true) && !in_array($package->vendor(), ['magento', 'mage-os'], true);
    }

    public function run(Context $context): array
    {
        return [];
    }
}
