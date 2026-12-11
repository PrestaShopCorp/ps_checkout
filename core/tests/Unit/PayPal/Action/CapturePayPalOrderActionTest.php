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

namespace PsCheckout\Core\Tests\Unit\PayPal\Order\Action;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PsCheckout\Api\Http\OrderHttpClientInterface;
use PsCheckout\Api\ValueObject\PayPalOrderResponse;
use PsCheckout\Core\Exception\PsCheckoutException;
use PsCheckout\Core\PayPal\Order\Action\CapturePayPalOrderAction;
use PsCheckout\Core\PayPal\Order\Action\DispatchCaptureResultAction;
use PsCheckout\Core\PayPal\Order\Cache\PayPalOrderCache;
use PsCheckout\Core\PayPal\Order\Configuration\PayPalCaptureStatus;
use PsCheckout\Core\PayPal\Order\Handler\EventHandlerInterface;
use PsCheckout\Core\PayPal\Order\Provider\PayPalOrderProviderInterface;
use PsCheckout\Core\PayPal\Order\Repository\PayPalOrderRepositoryInterface;
use PsCheckout\Core\Tests\Integration\Factory\PayPalOrderFactory;
use PsCheckout\Core\Tests\Integration\Factory\PayPalOrderResponseFactory;
use PsCheckout\Core\Tests\Integration\Response\CaptureOrderResponse;
use PsCheckout\Infrastructure\Adapter\ConfigurationInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

class CapturePayPalOrderActionTest extends TestCase
{
    /** @var MockObject&ConfigurationInterface */
    private $configuration;

    /** @var MockObject&PayPalOrderRepositoryInterface */
    private $payPalOrderRepository;

    /** @var MockObject&OrderHttpClientInterface */
    private $orderHttpClient;

    /** @var MockObject&PayPalOrderCache */
    private $payPalOrderCache;

    /** @var MockObject&EventHandlerInterface */
    private $orderCompletedEventHandler;

    /** @var MockObject&EventHandlerInterface */
    private $paymentPendingEventHandler;

    /** @var MockObject&EventHandlerInterface */
    private $paymentCompletedEventHandler;

    /** @var MockObject&EventHandlerInterface */
    private $paymentDeniedEventHandler;

    /** @var MockObject&PayPalOrderProviderInterface */
    private $payPalOrderProvider;

    private $action;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configuration = $this->createMock(ConfigurationInterface::class);
        $this->payPalOrderRepository = $this->createMock(PayPalOrderRepositoryInterface::class);
        $this->orderHttpClient = $this->createMock(OrderHttpClientInterface::class);
        // refresh() is the real one: it reads and writes through the mocked getValue() and set().
        $this->payPalOrderCache = $this->createPartialMock(PayPalOrderCache::class, ['has', 'getValue', 'set']);
        $this->orderCompletedEventHandler = $this->createMock(EventHandlerInterface::class);
        $this->paymentPendingEventHandler = $this->createMock(EventHandlerInterface::class);
        $this->paymentCompletedEventHandler = $this->createMock(EventHandlerInterface::class);
        $this->paymentDeniedEventHandler = $this->createMock(EventHandlerInterface::class);
        $this->payPalOrderProvider = $this->createMock(PayPalOrderProviderInterface::class);

        $this->action = new CapturePayPalOrderAction(
            $this->configuration,
            $this->payPalOrderRepository,
            $this->orderHttpClient,
            $this->payPalOrderCache,
            new DispatchCaptureResultAction(
                $this->orderCompletedEventHandler,
                $this->paymentPendingEventHandler,
                $this->paymentCompletedEventHandler,
                $this->paymentDeniedEventHandler
            ),
            $this->payPalOrderProvider
        );
    }

    public function testSuccessfulCapture(): void
    {
        // Create test PayPalOrder
        $payPalOrder = PayPalOrderFactory::create([
            'id' => 'TEST-ORDER-123',
            'funding_source' => 'paypal',
        ]);

        // Create initial PayPalOrderResponse
        $initialResponse = PayPalOrderResponseFactory::create();

        // Setup HTTP client response
        $responseBody = $this->createMock(StreamInterface::class);
        $responseBody->method('__toString')->willReturn(json_encode(CaptureOrderResponse::getSuccessResponse()));

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('getBody')->willReturn($responseBody);

        $this->orderHttpClient->expects($this->once())
            ->method('captureOrder')
            ->willReturn($httpResponse);

        // Setup cache expectations
        $this->payPalOrderCache->expects($this->once())
            ->method('getValue')
            ->willReturn([]);

        $this->payPalOrderCache->expects($this->once())
            ->method('set');

        // Setup provider response
        $capturedResponse = PayPalOrderResponseFactory::create([
            'status' => PayPalCaptureStatus::COMPLETED,
        ]);

        $this->payPalOrderProvider->expects($this->once())
            ->method('getById')
            ->willReturn($capturedResponse);

        // Setup event handler expectations
        $this->orderCompletedEventHandler->expects($this->once())
            ->method('handle')
            ->with($capturedResponse);

        $this->paymentCompletedEventHandler->expects($this->once())
            ->method('handle')
            ->with($capturedResponse);

        // Execute and verify
        $result = $this->action->execute($initialResponse);

        $this->assertInstanceOf(PayPalOrderResponse::class, $result);
        $this->assertEquals(PayPalCaptureStatus::COMPLETED, $result->getStatus());
    }

    public function testCaptureDeclined(): void
    {
        $initialResponse = PayPalOrderResponseFactory::create();
        $payPalOrder = PayPalOrderFactory::create();

        $this->payPalOrderRepository->method('getOneBy')->willReturn($payPalOrder);
        $this->configuration->method('get')->willReturn('TEST_MERCHANT_ID');

        $responseBody = $this->createMock(StreamInterface::class);
        $responseBody->method('__toString')->willReturn(json_encode(CaptureOrderResponse::getSuccessResponse()));

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('getBody')->willReturn($responseBody);

        $this->orderHttpClient->method('captureOrder')->willReturn($httpResponse);

        $this->payPalOrderCache->method('getValue')->willReturn([]);

        // Create a declined response instead of returning null
        $declinedResponse = PayPalOrderResponseFactory::create([
            'status' => PayPalCaptureStatus::DECLINED,
            'purchase_units' => [
                [
                    'payments' => [
                        'captures' => [
                            ['status' => PayPalCaptureStatus::DECLINED],
                        ],
                    ],
                ],
            ],
        ]);

        $this->payPalOrderProvider->method('getById')->willReturn($declinedResponse);

        $this->paymentDeniedEventHandler->expects($this->once())
            ->method('handle')
            ->with($declinedResponse);

        $this->expectException(PsCheckoutException::class);
        $this->expectExceptionCode(PsCheckoutException::PAYPAL_PAYMENT_CAPTURE_DECLINED);
        $this->expectExceptionMessage('PayPal declined the capture');

        $this->action->execute($initialResponse);
    }

    public function testCardCaptureDeclined(): void
    {
        $initialResponse = PayPalOrderResponseFactory::create();
        $payPalOrder = PayPalOrderFactory::create();

        $this->payPalOrderRepository->method('getOneBy')->willReturn($payPalOrder);
        $this->configuration->method('get')->willReturn('TEST_MERCHANT_ID');

        $responseBody = $this->createMock(StreamInterface::class);
        $responseBody->method('__toString')->willReturn(json_encode(CaptureOrderResponse::getSuccessResponse()));

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('getBody')->willReturn($responseBody);

        $this->orderHttpClient->method('captureOrder')->willReturn($httpResponse);

        $this->payPalOrderCache->method('getValue')->willReturn([]);

        // Create a declined response instead of returning null
        $declinedResponse = PayPalOrderResponseFactory::create([
            'status' => PayPalCaptureStatus::DECLINED,
            'payment_source' => [
                'card' => [
                    'name' => 'John Doe',
                    'last_digits' => '1111',
                    'brand' => 'VISA',
                    'type' => 'UNKNOWN',
                    'bin_details' => [],
                ]
            ],
            'purchase_units' => [
                [
                    'payments' => [
                        'captures' => [
                            [
                                'status' => PayPalCaptureStatus::DECLINED,
                                'processor_response' => [
                                    'avs_code' => 'N',
                                    'cvv_code' => 'N',
                                    'payment_advice_code' => '123',
                                    'response_code' => '2000',
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]);

        $this->payPalOrderProvider->method('getById')->willReturn($declinedResponse);

        $this->paymentDeniedEventHandler->expects($this->once())
            ->method('handle')
            ->with($declinedResponse);

        $this->expectException(PsCheckoutException::class);
        $this->expectExceptionCode(PsCheckoutException::PAYPAL_PAYMENT_CARD_ERROR);

        $this->action->execute($initialResponse);
    }

    public function testCapturePending(): void
    {
        $initialResponse = PayPalOrderResponseFactory::create();
        $payPalOrder = PayPalOrderFactory::create();

        $this->payPalOrderRepository->method('getOneBy')->willReturn($payPalOrder);

        $capturedResponse = PayPalOrderResponseFactory::create([
            'purchase_units' => [
                [
                    'payments' => [
                        'captures' => [
                            ['status' => PayPalCaptureStatus::PENDING],
                        ],
                    ],
                ],
            ],
        ]);

        $responseBody = $this->createMock(StreamInterface::class);
        $responseBody->method('__toString')->willReturn(json_encode(CaptureOrderResponse::getSuccessResponse()));

        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('getBody')->willReturn($responseBody);

        $this->orderHttpClient->method('captureOrder')->willReturn($httpResponse);

        // Fix: Return empty array instead of null for cache->getValue()
        $this->payPalOrderCache->method('getValue')->willReturn([]);

        $this->payPalOrderProvider->method('getById')->willReturn($capturedResponse);

        $this->paymentPendingEventHandler->expects($this->once())
            ->method('handle')
            ->with($capturedResponse);

        $result = $this->action->execute($initialResponse);
        $this->assertInstanceOf(PayPalOrderResponse::class, $result);
    }

    /**
     * The PayPal capture response never carries `authentication_result`.
     */
    public function testItKeepsTheDecidedAuthenticationResultInCacheAfterCapture(): void
    {
        $authenticationResult = [
            'liability_shift' => 'POSSIBLE',
            'three_d_secure' => ['enrollment_status' => 'Y', 'authentication_status' => 'Y'],
        ];
        $card = ['last_digits' => '1368', 'brand' => 'VISA'];
        $decidedOrder = PayPalOrderResponseFactory::create([
            'id' => 'ORDER-123',
            'payment_source' => ['card' => $card + ['authentication_result' => $authenticationResult]],
        ]);

        $responseBody = $this->createMock(StreamInterface::class);
        $responseBody->method('__toString')->willReturn(json_encode([
            'id' => 'ORDER-123',
            'status' => PayPalCaptureStatus::COMPLETED,
            'payment_source' => ['card' => $card],
        ]));
        $httpResponse = $this->createMock(ResponseInterface::class);
        $httpResponse->method('getBody')->willReturn($responseBody);
        $this->orderHttpClient->method('captureOrder')->willReturn($httpResponse);

        $this->payPalOrderCache->method('getValue')->willReturn([
            'id' => 'ORDER-123',
            'status' => 'CREATED',
            'payment_source' => ['card' => $card + ['authentication_result' => ['liability_shift' => 'NO'], 'stale_field' => 'x']],
        ]);

        $this->payPalOrderCache->expects($this->once())
            ->method('set')
            ->with('ORDER-123', $this->callback(function (array $data) use ($card, $authenticationResult): bool {
                return $data['status'] === PayPalCaptureStatus::COMPLETED
                    && $data['payment_source'] === ['card' => $card + ['authentication_result' => $authenticationResult]];
            }));

        $this->payPalOrderProvider->method('getById')->willReturn(PayPalOrderResponseFactory::create([
            'status' => PayPalCaptureStatus::COMPLETED,
        ]));

        /** @var CapturePayPalOrderAction $action */
        $action = $this->action;
        $action->execute($decidedOrder);
    }
}
