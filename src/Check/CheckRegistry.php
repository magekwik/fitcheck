<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Check;

final class CheckRegistry
{
    /**
     * @return list<CheckInterface>
     */
    public static function all(): array
    {
        return [
            new MK001PlatformMatrix(),
            new MK003LockIntegrity(),
            new MK002PhpRuntime(),
            new MK004MagentoVersionChange(),
            new MK005ExtensionRequirements(),
            new MK006SupportStatus(),
            new MK007PatchesAtRisk(),
            new MK010BotConfig(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_map(static fn(CheckInterface $c): string => $c->id(), self::all());
    }
}
