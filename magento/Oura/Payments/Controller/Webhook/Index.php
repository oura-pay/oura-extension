<?php
namespace Oura\Payments\Controller\Webhook;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Oura\Payments\Model\OuraClient;
use Oura\Payments\Model\OrderFinalizer;

/** Authoritative server-to-server confirmation from Oura. CSRF-exempt (signed by HMAC). */
class Index extends Action implements CsrfAwareActionInterface
{
    /** @var OuraClient */
    private $client;
    /** @var OrderFinalizer */
    private $finalizer;

    public function __construct(Context $context, OuraClient $client, OrderFinalizer $finalizer)
    {
        parent::__construct($context);
        $this->client = $client;
        $this->finalizer = $finalizer;
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    public function execute()
    {
        $response = $this->getResponse();
        $raw = file_get_contents('php://input');
        $header = isset($_SERVER['HTTP_X_OURA_SIGNATURE']) ? $_SERVER['HTTP_X_OURA_SIGNATURE'] : '';

        if (!$this->client->verifyWebhook((string) $raw, (string) $header)) {
            $response->setHttpResponseCode(401);
            return $response;
        }

        $event = json_decode((string) $raw, true);
        $type = isset($event['type']) ? $event['type'] : '';
        $paymentId = isset($event['data']['payment_id'])
            ? $event['data']['payment_id']
            : (isset($event['id']) ? $event['id'] : '');

        $orderId = $this->client->lookupOrderId((string) $paymentId);
        if ($orderId) {
            if ($type === 'payment.succeeded') {
                $this->finalizer->finalize($orderId, true, (string) $paymentId);
            } elseif ($type === 'payment.failed' || $type === 'payment.expired') {
                $this->finalizer->finalize($orderId, false, (string) $paymentId);
            }
        }

        $response->setHttpResponseCode(200)->setBody('ok');
        return $response;
    }
}
