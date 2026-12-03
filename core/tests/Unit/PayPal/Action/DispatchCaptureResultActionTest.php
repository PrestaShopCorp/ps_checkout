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

namespace PsCheckout\Core\Tests\Unit\PayPal\Action;

use PHPUnit\Framework\TestCase;
use PsCheckout\Api\ValueObject\PayPalOrderResponse;
use PsCheckout\Core\PayPal\Order\Action\DispatchCaptureResultAction;
use PsCheckout\Core\PayPal\Order\Handler\EventHandlerInterface;

class DispatchCaptureResultActionTest extends TestCase
{
    /**
     * @dataProvider provideCaptureResults
     *
     * @param array<int, string> $expectedHandlers
     */
    public function testCallsTheHandlersOfTheCaptureResult(string $orderStatus, ?string $captureStatus, array $expectedHandlers): void
    {
        $called = [];
        $handlers = [];

        foreach (['orderCompleted', 'paymentPending', 'paymentCompleted', 'paymentDenied'] as $name) {
            $handler = $this->createMock(EventHandlerInterface::class);
            $handler->method('handle')->willReturnCallback(function () use (&$called, $name): void { $called[] = $name; });
            $handlers[] = $handler;
        }

        $response = $this->createMock(PayPalOrderResponse::class);
        $response->method('getStatus')->willReturn($orderStatus);
        $response->method('getCapture')->willReturn($captureStatus ? ['id' => 'CAPTURE-A', 'status' => $captureStatus] : null);

        (new DispatchCaptureResultAction($handlers[0], $handlers[1], $handlers[2], $handlers[3]))->execute($response);

        $this->assertSame($expectedHandlers, $called);
    }

    /**
     * @return array<string, array{string, string|null, array<int, string>}>
     */
    public function provideCaptureResults(): array
    {
        return [
            'capture completed' => ['COMPLETED', 'COMPLETED', ['orderCompleted', 'paymentCompleted']],
            'capture pending' => ['COMPLETED', 'PENDING', ['orderCompleted', 'paymentPending']],
            'capture declined' => ['COMPLETED', 'DECLINED', ['orderCompleted', 'paymentDenied']],
            'capture failed' => ['COMPLETED', 'FAILED', ['orderCompleted', 'paymentDenied']],
            'no capture (authorization)' => ['COMPLETED', null, ['orderCompleted']],
            'order not completed' => ['APPROVED', null, []],
        ];
    }
}
