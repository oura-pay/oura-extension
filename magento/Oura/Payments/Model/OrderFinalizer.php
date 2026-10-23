<?php
namespace Oura\Payments\Model;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;

/** Idempotently moves an order out of pending_payment based on the Oura result. */
class OrderFinalizer
{
    /** @var OrderRepositoryInterface */
    private $orderRepository;

    public function __construct(OrderRepositoryInterface $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }

    public function finalize($orderId, $succeeded, $paymentId)
    {
        $order = $this->orderRepository->get((int) $orderId);

        // Only the first transition acts; webhook + browser return can both call this.
        if ($order->getState() !== Order::STATE_PENDING_PAYMENT) {
            return;
        }

        if ($succeeded) {
            $order->setState(Order::STATE_PROCESSING)->setStatus('processing');
            $order->addCommentToStatusHistory('Oura payment ' . $paymentId . ' succeeded.');
        } else {
            $order->registerCancellation('Oura payment ' . $paymentId . ' was not completed.');
        }

        $this->orderRepository->save($order);
    }
}
