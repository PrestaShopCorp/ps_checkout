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

namespace PsCheckout\Utility\Payload;

class PayPalOrderDataUtility
{
    /**
     * Merges a fresh PayPal order into its cached copy.
     *
     * PayPal responses can be partial (no `status` or `intent` after a tracker is added),
     * so cached data is kept for keys the fresh order does not carry.
     * `payment_source` is the exception: when the fresh order carries it, it replaces the cached one,
     * so that no cached 3D Secure result can outlive the response it came from.
     *
     * The capture and authorize responses carry no `authentication_result`.
     * Pass the one the payment decision was taken on to keep it on the order.
     *
     * @param array<mixed> $cachedOrder
     * @param array<mixed> $freshOrder
     * @param string|null $fundingSource funding source the given authentication result belongs to
     * @param array<mixed>|null $authenticationResult
     *
     * @return array<mixed>
     */
    public static function mergeFreshOrder(array $cachedOrder, array $freshOrder, $fundingSource = null, $authenticationResult = null): array
    {
        $freshOrder = array_filter($freshOrder, static function ($value) {
            return $value !== null;
        });

        $order = array_replace_recursive($cachedOrder, $freshOrder);

        if (!isset($freshOrder['payment_source']) || !is_array($freshOrder['payment_source'])) {
            return $order;
        }

        $order['payment_source'] = $freshOrder['payment_source'];

        if ($fundingSource
            && $authenticationResult
            && isset($order['payment_source'][$fundingSource])
            && is_array($order['payment_source'][$fundingSource])
            && !isset($order['payment_source'][$fundingSource]['authentication_result'])
        ) {
            $order['payment_source'][$fundingSource]['authentication_result'] = $authenticationResult;
        }

        return $order;
    }
}
