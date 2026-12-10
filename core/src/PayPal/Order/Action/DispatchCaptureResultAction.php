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

use PsCheckout\Api\ValueObject\PayPalOrderResponse;
use PsCheckout\Core\PayPal\Order\Configuration\PayPalCaptureStatus;
use PsCheckout\Core\PayPal\Order\Handler\EventHandlerInterface;

/**
 * Shared by the capture path and by the refusal of a paid cart, so that both leave the same state.
 */
class DispatchCaptureResultAction implements DispatchCaptureResultActionInterface
{
    /**
     * @var EventHandlerInterface
     */
    private $orderCompletedEventHandler;

    /**
     * @var EventHandlerInterface
     */
    private $paymentPendingEventHandler;

    /**
     * @var EventHandlerInterface
     */
    private $paymentCompletedEventHandler;

    /**
     * @var EventHandlerInterface
     */
    private $paymentDeniedEventHandler;

    public function __construct(
        EventHandlerInterface $orderCompletedEventHandler,
        EventHandlerInterface $paymentPendingEventHandler,
        EventHandlerInterface $paymentCompletedEventHandler,
        EventHandlerInterface $paymentDeniedEventHandler
    ) {
        $this->orderCompletedEventHandler = $orderCompletedEventHandler;
        $this->paymentPendingEventHandler = $paymentPendingEventHandler;
        $this->paymentCompletedEventHandler = $paymentCompletedEventHandler;
        $this->paymentDeniedEventHandler = $paymentDeniedEventHandler;
    }

    /**
     * {@inheritDoc}
     */
    public function execute(PayPalOrderResponse $payPalOrderResponse)
    {
        if ($payPalOrderResponse->getStatus() === PayPalCaptureStatus::COMPLETED) {
            $this->orderCompletedEventHandler->handle($payPalOrderResponse);
        }

        $captureStatus = $payPalOrderResponse->getCapture()['status'] ?? null;

        if ($captureStatus === PayPalCaptureStatus::PENDING) {
            $this->paymentPendingEventHandler->handle($payPalOrderResponse);
        }

        if ($captureStatus === PayPalCaptureStatus::COMPLETED) {
            $this->paymentCompletedEventHandler->handle($payPalOrderResponse);
        }

        if ($captureStatus === PayPalCaptureStatus::DECLINED || $captureStatus === PayPalCaptureStatus::FAILED) {
            $this->paymentDeniedEventHandler->handle($payPalOrderResponse);
        }
    }
}
