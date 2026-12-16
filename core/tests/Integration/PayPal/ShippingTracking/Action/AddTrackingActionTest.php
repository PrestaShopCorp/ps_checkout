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

namespace PsCheckout\Core\Tests\Integration\PayPal\ShippingTracking\Action;

use PsCheckout\Core\PayPal\ShippingTracking\Action\AddTrackingAction;
use PsCheckout\Core\PayPal\ShippingTracking\Processor\ShipmentProcessorInterface;
use PsCheckout\Core\Tests\Integration\BaseTestCase;
use PsCheckout\Core\Tests\Integration\Factory\OrderFactory;
use Psr\Log\LoggerInterface;

class AddTrackingActionTest extends BaseTestCase
{
    /**
     * XO-3255: AddTrackingAction runs inside back-office actions that update an order carrier
     * (partial refund, tracking number edit). An \Error raised while processing the tracking
     * must be logged, not thrown, or it aborts that action.
     */
    public function testItLogsAnErrorThrownByTheProcessorInsteadOfThrowingIt(): void
    {
        $order = OrderFactory::create();

        $orderCarrier = new \OrderCarrier();
        $orderCarrier->id_order = (int) $order->id;
        $orderCarrier->id_carrier = (int) $order->id_carrier;
        $orderCarrier->tracking_number = 'TRACK-XO-3255';
        $orderCarrier->add();

        $shipmentProcessor = $this->createMock(ShipmentProcessorInterface::class);
        $shipmentProcessor->expects($this->once())
            ->method('process')
            ->willThrowException(new \TypeError('Argument #1 ($product) must be of type Product, null given'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('Unexpected shipping tracking error'));

        $action = new AddTrackingAction($shipmentProcessor, $logger);
        $action->execute($order, new \Carrier((int) $order->id_carrier));
    }
}
