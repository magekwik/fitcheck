<?php

declare(strict_types=1);

namespace Flag\Good\Model\Acl;

use Magento\Framework\AuthorizationInterface;

class ActionPermission
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function isAllowed(string $resource): bool
    {
        if ($resource === '') {
            return false;
        }

        return $this->authorization->isAllowed($resource);
    }
}
