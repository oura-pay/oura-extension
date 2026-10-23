<?php
namespace Oura\Payments\Controller\Standard;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Checkout\Model\Session as CheckoutSession;
use Oura\Payments\Model\OuraClient;
use Oura\Payments\Model\OrderFinalizer;

/** Browser return from Oura checkout. */
class Response extends Action
{
    /** @var CheckoutSession */
    private $checkoutSession;
    /** @var OuraClient */
    private $client;
    /** @var OrderFinalizer */
    private $finalizer;

    public function __construct(
        Context $context,
        CheckoutSession $checkoutSession,
        OuraClient $client,
        OrderFinalizer $finalizer
    ) {
        parent::__construct($context);
        $this->checkoutSession = $checkoutSession;
        $this->client = $client;
        $this->finalizer = $finalizer;
    }

    public function execute()
    {
        $q = $this->getRequest()->getParams();
        $resultRedirect = $this->resultRedirectFactory->create();

        if (!$this->client->verifyReturn($q)) {
            $this->messageManager->addErrorMessage(__('Invalid Oura signature.'));
            return $resultRedirect->setPath('checkout/cart');
        }

        $orderId = $this->client->lookupOrderId((string) $q['payment_id']);
        if ($orderId) {
            $this->finalizer->finalize($orderId, $q['status'] === 'succeeded', (string) $q['payment_id']);
        }

        if ($q['status'] === 'succeeded') {
            return $resultRedirect->setPath('checkout/onepage/success');
        }

        $this->checkoutSession->restoreQuote();
        $this->messageManager->addErrorMessage(__('Your payment was not completed. Please try again.'));
        return $resultRedirect->setPath('checkout/cart');
    }
}
