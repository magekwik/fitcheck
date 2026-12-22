<?php
namespace Flag\Good\Model\Acl;

use Magento\Framework\AuthorizationInterface;

/**
 * The request was checked before this runs. The callback keeps blocks that set no resource of
 * their own and drops the ones the user may not see, as Loki Components 2.11.0 does.
 */
class BlockFilter
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    /**
     * @param array<string, string> $resources block name => ACL resource
     * @return list<string>
     */
    public function visible(array $resources): array
    {
        return array_keys(array_filter($resources, function (string $resource): bool {
            if ($resource === '') {
                return true;
            }

            return $this->authorization->isAllowed($resource);
        }));
    }
}
