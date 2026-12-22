<?php
namespace Flag\Good\Model\Resolver;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\GraphQl\Query\ResolverInterface;

/** A disabled product is refused after it is loaded, as Yireo AdditionalEndpointsGraphQl 1.0.0 does. */
class Product implements ResolverInterface
{
    public function __construct(private readonly ProductRepositoryInterface $productRepository)
    {
    }

    public function resolve($field, $context, $info, ?array $value = null, ?array $args = null)
    {
        $product = $this->productRepository->getById((int) ($args['id'] ?? 0));
        if ((int) $product->getStatus() !== Status::STATUS_ENABLED) {
            return null;
        }

        return $product->getName();
    }
}
