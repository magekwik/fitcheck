<?php

declare(strict_types=1);

namespace Flag\Good\Model;

class ClientIp
{
    /** @param list<string> $trustedProxies */
    public function __construct(private readonly \Magento\Framework\App\RequestInterface $request, private readonly array $trustedProxies = [])
    {
    }

    public function get(): string
    {
        if (!in_array($this->request->getServer('REMOTE_ADDR'), $this->trustedProxies, true)) {
            return (string) $this->request->getServer('REMOTE_ADDR');
        }
        return (string) $this->request->getServer('HTTP_X_FORWARDED_FOR');
    }
}
