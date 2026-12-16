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

    /**
     * XO-3255: OrderInvoice::getProducts() LEFT JOINs the product table, so the catalog reference is NULL
     * for a deleted product or a line not linked to a product. The item was then built without sku and the
     * tracking API rejected the whole payload with a 422. The reference of the order line must be used.
     */
    public function testItTakesTheReferenceFromTheOrderLineWhenTheProductNoLongerExists(): void
    {
        $order = OrderFactory::create();

        $orderInvoice = new \OrderInvoice();
        $orderInvoice->id_order = (int) $order->id;
        $orderInvoice->number = 1;
        $orderInvoice->add();

        $deletedProductId = (int) \Db::getInstance()->getValue(
            'SELECT MAX(`id_product`) FROM `' . _DB_PREFIX_ . 'product`'
        ) + 1000;

        $lines = [
            ['product_id' => $deletedProductId, 'product_name' => 'A deleted product', 'product_reference' => 'REF-DELETED', 'product_quantity' => 2],
            ['product_id' => 0, 'product_name' => 'B line without product', 'product_reference' => 'REF-NO-PRODUCT', 'product_quantity' => 1],
        ];
        foreach ($lines as $line) {
            $orderDetail = new \OrderDetail();
            $orderDetail->id_order = (int) $order->id;
            $orderDetail->id_order_invoice = (int) $orderInvoice->id;
            $orderDetail->id_warehouse = 0;
            $orderDetail->id_shop = (int) $order->id_shop;
            $orderDetail->product_id = $line['product_id'];
            $orderDetail->product_attribute_id = 0;
            $orderDetail->product_name = $line['product_name'];
            $orderDetail->product_reference = $line['product_reference'];
            $orderDetail->product_quantity = $line['product_quantity'];
            $orderDetail->product_price = 10;
            $orderDetail->add();
        }

        $orderCarrier = new \OrderCarrier();
        $orderCarrier->id_order = (int) $order->id;
        $orderCarrier->id_carrier = (int) $order->id_carrier;
        $orderCarrier->id_order_invoice = (int) $orderInvoice->id;
        $orderCarrier->tracking_number = 'TRACK-XO-3255-SKU';
        $orderCarrier->add();

        $orderTrackerValidator = $this->createMock(OrderTrackerValidatorInterface::class);
        $orderTrackerValidator->method('validate')->willReturn([
            'paypal_order' => $this->createConfiguredMock(PayPalOrder::class, ['getId' => 'PAYPAL-XO-3255-SKU']),
            'capture' => $this->createConfiguredMock(PayPalOrderCapture::class, ['getId' => 'CAPTURE-XO-3255-SKU']),
        ]);

        $products = null;
        $payloadBuilder = $this->createMock(TrackingPayloadBuilderInterface::class);
        foreach (['setOrderId', 'setCaptureId', 'setTrackingNumber', 'setOrderContext', 'setAddress', 'setCarrierFromCarrierObject', 'setNotifyPayer'] as $setter) {
            $payloadBuilder->method($setter)->willReturnSelf();
        }
        $payloadBuilder->expects($this->once())
            ->method('setProducts')
            ->willReturnCallback(function (array $value) use (&$products, $payloadBuilder) {
                $products = $value;

                return $payloadBuilder;
            });
        // Stop the flow once the products are captured: nothing after the payload is under test here.
        $payloadBuilder->method('build')->willThrowException(new \RuntimeException('stop after setProducts'));

        $countryRepository = $this->createMock(CountryRepositoryInterface::class);
        $countryRepository->method('getCountryIsoCodeById')->willReturn('FR');

        $stateRepository = $this->createMock(StateRepositoryInterface::class);
        $stateRepository->method('getNameById')->willReturn('');
        $stateRepository->method('getIsoById')->willReturn('');

        $processor = new ShipmentProcessor(
            $orderTrackerValidator,
            $payloadBuilder,
            $this->createMock(ShippingTrackingRepositoryInterface::class),
            $this->createMock(LoggerInterface::class),
            $this->createMock(ShippingTrackingCacheInterface::class),
            $this->createMock(TrackingApiService::class),
            $this->createMock(TrackingDatabaseHandler::class),
            $countryRepository,
            $stateRepository
        );

        $processor->process($orderCarrier);

        // id_product comes from the LEFT JOINed product table, so it is 0 for both lines.
        $this->assertSame(
            [
                ['id_product' => 0, 'id_product_attribute' => 0, 'reference' => 'REF-DELETED', 'quantity' => 2, 'name' => 'A deleted product'],
                ['id_product' => 0, 'id_product_attribute' => 0, 'reference' => 'REF-NO-PRODUCT', 'quantity' => 1, 'name' => 'B line without product'],
            ],
            $products
        );
    }
}
