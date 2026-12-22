<?php
namespace Flag\Good\Model\Resolver;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\GraphQl\Query\ResolverInterface;

/** The active filter names its field with a class constant, as Yireo AdditionalEndpointsGraphQl 1.0.0 does. */
class Pages implements ResolverInterface
{
    public function __construct(
        private readonly PageRepositoryInterface $pageRepository,
        private readonly SearchCriteriaBuilderFactory $searchCriteriaBuilderFactory,
    ) {
    }

    public function resolve($field, $context, $info, ?array $value = null, ?array $args = null)
    {
        $criteria = $this->searchCriteriaBuilderFactory->create()
            ->addFilter(PageInterface::IS_ACTIVE, 1)
            ->create();

        return $this->pageRepository->getList($criteria)->getItems();
    }
}
