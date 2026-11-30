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

namespace Unit\Payload;

use PHPUnit\Framework\TestCase;
use PsCheckout\Utility\Payload\PayPalOrderDataUtility;

class PayPalOrderDataUtilityTest extends TestCase
{
    private const AUTHENTICATION_RESULT = [
        'liability_shift' => 'POSSIBLE',
        'three_d_secure' => ['enrollment_status' => 'Y', 'authentication_status' => 'Y'],
    ];

    public function testItDropsCachedAuthenticationResultMissingFromFreshPaymentSource(): void
    {
        $cached = $this->cardOrder('CREATED', ['authentication_result' => self::AUTHENTICATION_RESULT]);
        $fresh = $this->cardOrder('CREATED');

        $merged = PayPalOrderDataUtility::mergeFreshOrder($cached, $fresh);

        $this->assertSame($fresh['payment_source'], $merged['payment_source']);
    }

    public function testItDoesNotMixTwoAuthenticationResults(): void
    {
        $cached = $this->cardOrder('CREATED', ['authentication_result' => [
            'liability_shift' => 'NO',
            'three_d_secure' => ['enrollment_status' => 'Y', 'authentication_status' => 'N'],
        ]]);
        $freshResult = ['liability_shift' => 'NO', 'three_d_secure' => ['enrollment_status' => 'N']];
        $fresh = $this->cardOrder('CREATED', ['authentication_result' => $freshResult]);

        $merged = PayPalOrderDataUtility::mergeFreshOrder($cached, $fresh);

        $this->assertSame($fresh['payment_source'], $merged['payment_source']);
    }

    public function testItDropsCachedFundingSourceMissingFromFreshPaymentSource(): void
    {
        $cached = $this->cardOrder('CREATED', ['authentication_result' => self::AUTHENTICATION_RESULT]);
        $fresh = ['id' => 'ORDER-123', 'status' => 'APPROVED', 'payment_source' => ['paypal' => ['email_address' => 'buyer@example.com']]];

        $merged = PayPalOrderDataUtility::mergeFreshOrder($cached, $fresh);

        $this->assertSame($fresh['payment_source'], $merged['payment_source']);
    }

    public function testItKeepsCachedDataWhenFreshOrderIsPartial(): void
    {
        $cached = $this->cardOrder('APPROVED', ['authentication_result' => self::AUTHENTICATION_RESULT]);
        $cached['purchase_units'] = [['reference_id' => 'default', 'amount' => ['value' => '10.00']]];
        $fresh = [
            'id' => 'ORDER-123',
            'status' => null,
            'purchase_units' => [['shipping' => ['trackers' => [['id' => 'TRACKER-1']]]]],
        ];

        $merged = PayPalOrderDataUtility::mergeFreshOrder($cached, $fresh);

        $this->assertSame('APPROVED', $merged['status']);
        $this->assertSame($cached['payment_source'], $merged['payment_source']);
        $this->assertSame(
            [[
                'reference_id' => 'default',
                'amount' => ['value' => '10.00'],
                'shipping' => ['trackers' => [['id' => 'TRACKER-1']]],
            ]],
            $merged['purchase_units']
        );
    }

    public function testItReattachesGivenAuthenticationResultWhenFreshPaymentSourceHasNone(): void
    {
        $cached = $this->cardOrder('APPROVED', ['authentication_result' => self::AUTHENTICATION_RESULT, 'stale_field' => 'x']);
        $fresh = $this->cardOrder('COMPLETED');

        $merged = PayPalOrderDataUtility::mergeFreshOrder($cached, $fresh, 'card', self::AUTHENTICATION_RESULT);

        $this->assertSame('COMPLETED', $merged['status']);
        $this->assertSame(
            ['card' => ['last_digits' => '1368', 'brand' => 'VISA', 'authentication_result' => self::AUTHENTICATION_RESULT]],
            $merged['payment_source']
        );
    }

    public function testItKeepsFreshAuthenticationResultOverGivenOne(): void
    {
        $freshResult = ['liability_shift' => 'NO', 'three_d_secure' => ['enrollment_status' => 'N']];
        $fresh = $this->cardOrder('COMPLETED', ['authentication_result' => $freshResult]);

        $merged = PayPalOrderDataUtility::mergeFreshOrder([], $fresh, 'card', self::AUTHENTICATION_RESULT);

        $this->assertSame($fresh['payment_source'], $merged['payment_source']);
    }

    public function testItDoesNotReattachAuthenticationResultToAnotherFundingSource(): void
    {
        $fresh = ['id' => 'ORDER-123', 'status' => 'COMPLETED', 'payment_source' => ['paypal' => ['email_address' => 'buyer@example.com']]];

        $merged = PayPalOrderDataUtility::mergeFreshOrder([], $fresh, 'card', self::AUTHENTICATION_RESULT);

        $this->assertSame($fresh['payment_source'], $merged['payment_source']);
    }

    /**
     * @param array<string, mixed> $cardExtra
     *
     * @return array<string, mixed>
     */
    private function cardOrder(string $status, array $cardExtra = []): array
    {
        return [
            'id' => 'ORDER-123',
            'status' => $status,
            'intent' => 'CAPTURE',
            'payment_source' => ['card' => ['last_digits' => '1368', 'brand' => 'VISA'] + $cardExtra],
        ];
    }
}
