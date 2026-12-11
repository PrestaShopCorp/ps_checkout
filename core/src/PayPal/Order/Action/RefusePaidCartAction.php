<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

namespace PsCheckout\Core\PayPal\Order\Action;

use Exception;
use PsCheckout\Api\ValueObject\PayPalOrderResponse;
use PsCheckout\Core\Exception\PsCheckoutException;
use PsCheckout\Core\Order\Action\CreateOrderActionInterface;
use PsCheckout\Core\PayPal\Order\Exception\CartAlreadyPaidException;
use PsCheckout\Core\PayPal\Order\Validator\PaidCartValidatorInterface;
use Psr\Log\LoggerInterface;

class RefusePaidCartAction implements RefusePaidCartActionInterface
{
    /**
     * @var PaidCartValidatorInterface
     */
    private $paidCartValidator;

    /**
     * @var CreateOrderActionInterface
     */
    private $createOrderAction;

    /**
     * @var UpdatePayPalOrderPurchaseUnitActionInterface
     */
    private $updatePayPalOrderPurchaseUnitAction;

    /**
     * @var DispatchCaptureResultActionInterface
     */
    private $dispatchCaptureResultAction;

    /**
     * @var LoggerInterface
     */
    private $logger;

    public function __construct(
        PaidCartValidatorInterface $paidCartValidator,
        CreateOrderActionInterface $createOrderAction,
        UpdatePayPalOrderPurchaseUnitActionInterface $updatePayPalOrderPurchaseUnitAction,
        DispatchCaptureResultActionInterface $dispatchCaptureResultAction,
        LoggerInterface $logger
    ) {
        $this->paidCartValidator = $paidCartValidator;
        $this->createOrderAction = $createOrderAction;
        $this->updatePayPalOrderPurchaseUnitAction = $updatePayPalOrderPurchaseUnitAction;
        $this->dispatchCaptureResultAction = $dispatchCaptureResultAction;
        $this->logger = $logger;
    }

    /**
     * {@inheritDoc}
     */
    public function execute(int $cartId)
    {
        try {
            $this->paidCartValidator->validate($cartId);
        } catch (CartAlreadyPaidException $exception) {
            $paidPayPalOrder = $exception->getPaidPayPalOrder();

            if ($paidPayPalOrder) {
                $this->recoverPaidOrder($cartId, $paidPayPalOrder);
            }

            throw $exception;
        }
    }

    /**
     * The customer paid but the capture answer never reached the module: apply it now, as the
     * capture path does, instead of waiting for the webhook. A failure here is logged and must
     * not stop the refusal.
     *
     * @param int $cartId
     * @param PayPalOrderResponse $paidPayPalOrder
     *
     * @return void
     */
    private function recoverPaidOrder(int $cartId, PayPalOrderResponse $paidPayPalOrder)
    {
        $context = ['cart_id' => $cartId, 'paypal_order_id' => $paidPayPalOrder->getId()];

        // Saved here too: OrderCompletedEventHandler leaves a locally CANCELED PayPal order
        // untouched (no transition from CANCELED), and its payments would not be saved.
        try {
            $this->updatePayPalOrderPurchaseUnitAction->execute($paidPayPalOrder);
        } catch (Exception $saveException) {
            $this->logger->error(
                'Payments of an already paid PayPal order could not be saved',
                $context + ['exception' => $saveException]
            );
        }

        try {
            $this->dispatchCaptureResultAction->execute($paidPayPalOrder);

            // Paid by an authorization: no capture to dispatch, the order is still created.
            if (!$paidPayPalOrder->getCapture()) {
                $this->createOrderAction->execute($paidPayPalOrder);
            }
        } catch (Exception $syncException) {
            if ($syncException->getCode() !== PsCheckoutException::PRESTASHOP_ORDER_ALREADY_EXISTS) {
                $this->logger->error(
                    'Order could not be created for an already paid PayPal order',
                    $context + ['exception' => $syncException]
                );
            }
        }
    }
}
