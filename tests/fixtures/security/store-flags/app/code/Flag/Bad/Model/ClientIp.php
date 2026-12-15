<?php

declare(strict_types=1);

namespace Flag\Bad\Model;

class ClientIp
{
    public function __construct(private readonly \Magento\Framework\App\RequestInterface $request)
    {
    }

    public function get(): string
    {
        return (string) $this->request->getServer('HTTP_X_FORWARDED_FOR');
    }
}
