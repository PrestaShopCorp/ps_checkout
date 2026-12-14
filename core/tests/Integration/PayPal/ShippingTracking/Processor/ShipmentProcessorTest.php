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

namespace PsCheckout\Core\Tests\Integration\PayPal\ShippingTracking\Processor;

use PsCheckout\Core\PayPal\Order\Entity\PayPalOrder;
use PsCheckout\Core\PayPal\Order\Entity\PayPalOrderCapture;
use PsCheckout\Core\PayPal\ShippingTracking\Builder\TrackingPayloadBuilderInterface;
use PsCheckout\Core\PayPal\ShippingTracking\Cache\ShippingTrackingCacheInterface;
use PsCheckout\Core\PayPal\ShippingTracking\Processor\ShipmentProcessor;
use PsCheckout\Core\PayPal\ShippingTracking\Repository\ShippingTrackingRepositoryInterface;
use PsCheckout\Core\PayPal\ShippingTracking\Service\TrackingApiService;
use PsCheckout\Core\PayPal\ShippingTracking\Service\TrackingDatabaseHandler;
use PsCheckout\Core\PayPal\ShippingTracking\Validator\OrderTrackerValidatorInterface;
use PsCheckout\Core\Tests\Integration\BaseTestCase;
use PsCheckout\Core\Tests\Integration\Factory\OrderFactory;
use PsCheckout\Infrastructure\Repository\CountryRepositoryInterface;
use PsCheckout\Infrastructure\Repository\StateRepositoryInterface;
use Psr\Log\LoggerInterface;

class ShipmentProcessorTest extends BaseTestCase
{
    /**
     * XO-3255: an \Error raised while building the payload was not caught by catch (\Exception),
     * so no failed tracking was recorded. It must be saved as PROCESSING_FAILED like any other failure.
     */
    public function testItSavesAFailedTrackingWhenTheBuilderThrowsAnError(): void
    {
        $order = OrderFactory::create();

        $orderCarrier = new \OrderCarrier();
        $orderCarrier->id_order = (int) $order->id;
        $orderCarrier->id_carrier = (int) $order->id_carrier;
        $orderCarrier->tracking_number = 'TRACK-XO-3255';
        $orderCarrier->add();

        $orderTrackerValidator = $this->createMock(OrderTrackerValidatorInterface::class);
        $orderTrackerValidator->method('validate')->willReturn([
            'paypal_order' => $this->createConfiguredMock(PayPalOrder::class, ['getId' => 'PAYPAL-XO-3255']),
            'capture' => $this->createConfiguredMock(PayPalOrderCapture::class, ['getId' => 'CAPTURE-XO-3255']),
        ]);

        $payloadBuilder = $this->createMock(TrackingPayloadBuilderInterface::class);
        foreach (['setOrderId', 'setCaptureId', 'setTrackingNumber', 'setProducts', 'setOrderContext', 'setAddress', 'setCarrierFromCarrierObject', 'setNotifyPayer'] as $setter) {
            $payloadBuilder->method($setter)->willReturnSelf();
        }
        $payloadBuilder->method('build')
            ->willThrowException(new \TypeError('Argument #1 ($product) must be of type Product, null given'));

        $shippingTrackingRepository = $this->createMock(ShippingTrackingRepositoryInterface::class);
        $shippingTrackingRepository->expects($this->once())
            ->method('saveComplete')
            ->with(
                (int) $order->id,
                'PAYPAL-XO-3255',
                'CAPTURE-XO-3255',
                'TRACK-XO-3255',
                $this->anything(),
                $this->anything(),
                [],
                $this->anything(),
                'PROCESSING_FAILED'
            );

        $countryRepository = $this->createMock(CountryRepositoryInterface::class);
        $countryRepository->method('getCountryIsoCodeById')->willReturn('FR');

        $stateRepository = $this->createMock(StateRepositoryInterface::class);
        $stateRepository->method('getNameById')->willReturn('');
        $stateRepository->method('getIsoById')->willReturn('');

        $processor = new ShipmentProcessor(
            $orderTrackerValidator,
            $payloadBuilder,
            $shippingTrackingRepository,
            $this->createMock(LoggerInterface::class),
            $this->createMock(ShippingTrackingCacheInterface::class),
            $this->createMock(TrackingApiService::class),
            $this->createMock(TrackingDatabaseHandler::class),
            $countryRepository,
            $stateRepository
        );

        $processor->process($orderCarrier);
    }
}
