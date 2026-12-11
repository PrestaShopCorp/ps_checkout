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

namespace PsCheckout\Core\Tests\Unit\PayPal\Order\Handler;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PsCheckout\Core\PayPal\Card3DSecure\Card3DSecureValidator;
use PsCheckout\Core\PayPal\Order\Action\UpdatePayPalOrderPurchaseUnitActionInterface;
use PsCheckout\Core\PayPal\Order\Entity\PayPalOrder;
use PsCheckout\Core\PayPal\Order\Handler\OrderCompletedEventHandler;
use PsCheckout\Core\PayPal\Order\Repository\PayPalOrderRepositoryInterface;
use PsCheckout\Core\PayPal\OrderStatus\Action\PayPalCheckOrderStatusActionInterface;
use PsCheckout\Core\Tests\Integration\Factory\PayPalOrderFactory;
use PsCheckout\Core\Tests\Integration\Factory\PayPalOrderResponseFactory;
use PsCheckout\Infrastructure\Adapter\ConfigurationInterface;

class OrderCompletedEventHandlerTest extends TestCase
{
    private const CARD = ['last_digits' => '1368', 'brand' => 'VISA'];

    private const AUTHENTICATION_RESULT = [
        'liability_shift' => 'POSSIBLE',
        'three_d_secure' => ['enrollment_status' => 'Y', 'authentication_status' => 'Y'],
    ];

    /** @var MockObject&PayPalOrderRepositoryInterface */
    private $payPalOrderRepository;

    /** @var MockObject&ConfigurationInterface */
    private $configuration;

    /** @var OrderCompletedEventHandler */
    private $handler;

    protected function setUp(): void
    {
        $this->payPalOrderRepository = $this->createMock(PayPalOrderRepositoryInterface::class);
        $this->configuration = $this->createMock(ConfigurationInterface::class);

        $checkStatus = $this->createMock(PayPalCheckOrderStatusActionInterface::class);
        $checkStatus->method('execute')->willReturn(true);

        $this->handler = new OrderCompletedEventHandler(
            $this->payPalOrderRepository,
            $checkStatus,
            $this->createMock(UpdatePayPalOrderPurchaseUnitActionInterface::class),
            $this->configuration,
            new Card3DSecureValidator()
        );
    }

    public function testACardOrderThatKeptIts3DSecureResultIsNotTaggedAsNotRequired(): void
    {
        $saved = $this->handleCompletedCardOrder('SCA_WHEN_REQUIRED', self::CARD + ['authentication_result' => self::AUTHENTICATION_RESULT]);

        $this->assertFalse($saved->hasTag(PayPalOrder::THREE_D_SECURE_NOT_REQUIRED));
    }

    public function testACardOrderWithout3DSecureResultIsTaggedAsNotRequired(): void
    {
        $saved = $this->handleCompletedCardOrder('SCA_WHEN_REQUIRED', self::CARD);

        $this->assertTrue($saved->hasTag(PayPalOrder::THREE_D_SECURE_NOT_REQUIRED));
    }

    public function testNoTagWhen3DSecureIsAlwaysRequired(): void
    {
        $saved = $this->handleCompletedCardOrder('SCA_ALWAYS', self::CARD);

        $this->assertFalse($saved->hasTag(PayPalOrder::THREE_D_SECURE_NOT_REQUIRED));
    }

    /**
     * @param array<string, mixed> $card
     */
    private function handleCompletedCardOrder(string $contingencies, array $card): PayPalOrder
    {
        $payPalOrder = PayPalOrderFactory::create(['id' => 'ORDER-123', 'funding_source' => 'card']);
        $this->payPalOrderRepository->method('getOneBy')->willReturn($payPalOrder);
        $this->payPalOrderRepository->expects($this->once())->method('save')->with($payPalOrder);
        $this->configuration->method('get')->willReturn($contingencies);

        $this->handler->handle(PayPalOrderResponseFactory::create([
            'id' => 'ORDER-123',
            'status' => 'COMPLETED',
            'payment_source' => ['card' => $card],
        ]));

        return $payPalOrder;
    }
}
