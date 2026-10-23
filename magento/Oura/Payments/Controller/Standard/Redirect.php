<?php
namespace Oura\Payments\Controller\Standard;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Checkout\Model\Session as CheckoutSession;
use Oura\Payments\Model\OuraClient;

/** Creates the Oura payment for the just-placed order and redirects to checkout. */
class Redirect extends Action
{
    /** @var CheckoutSession */
    private $checkoutSession;
    /** @var OuraClient */
    private $client;

    public function __construct(Context $context, CheckoutSession $checkoutSession, OuraClient $client)
    {
        parent::__construct($context);
        $this->checkoutSession = $checkoutSession;
        $this->client = $client;
    }

    public function execute()
    {
        $order = $this->checkoutSession->getLastRealOrder();
        $resultRedirect = $this->resultRedirectFactory->create();

        if (!$order || !$order->getId() || $order->getOrderCurrencyCode() !== 'NPR') {
            $this->messageManager->addErrorMessage(__('Oura only supports NPR orders.'));
            return $resultRedirect->setPath('checkout/cart');
        }

        $amount = (int) round((float) $order->getGrandTotal() * 100); // paisa

        try {
            $payment = $this->client->createPayment([
                'amount' => $amount,
                'methods' => $this->client->getMethods(),
                'reference' => $order->getIncrementId(),
                'description' => 'Order ' . $order->getIncrementId(),
                'return_url' => $this->_url->getUrl('oura/standard/response', ['_secure' => true]),
                'metadata' => ['order_id' => $order->getId(), 'increment_id' => $order->getIncrementId()],
                'idempotency_key' => 'mage_' . $order->getId(),
            ]);
        } catch (\Exception $e) {
            $this->messageManager->addErrorMessage(__('Payment error: %1', $e->getMessage()));
            $this->checkoutSession->restoreQuote();
            return $resultRedirect->setPath('checkout/cart');
        }

        $this->client->mapPayment($payment['id'], $order->getId());

        $this->getResponse()->setRedirect($payment['checkout_url']);
    }
}
