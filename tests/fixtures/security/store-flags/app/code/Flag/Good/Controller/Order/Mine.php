<?php
namespace Flag\Good\Controller\Order;

use Magento\Customer\Model\Session;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Sales\Api\OrderRepositoryInterface;

/** The owner check compares two ID variables, as Elgentos ServerSideAnalytics 2.0.8 does. */
class Mine implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly Session $session,
    ) {
    }

    public function execute()
    {
        $order = $this->orderRepository->get((int) $this->request->getParam('order_id'));
        $orderCustomerId = (int) $order->getCustomerId();
        $currentCustomerId = (int) $this->session->getCustomerId();
        if ($orderCustomerId !== $currentCustomerId) {
            return null;
        }

        return $order->getIncrementId();
    }
}
