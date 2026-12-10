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

namespace PsCheckout\Core\PayPal\Order\Cache;

use PsCheckout\Core\PayPal\Order\Configuration\PayPalOrderStatus;
use PsCheckout\Core\PayPal\OrderStatus\Action\PayPalCheckOrderStatusActionInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\ChainAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

class PayPalOrderCache extends ChainAdapter implements PayPalOrderCacheInterface
{
    /**
     * @var PayPalCheckOrderStatusActionInterface
     */
    private $payPalCheckOrderStatusAction;

    public function __construct(
        ArrayAdapter $arrayCache,
        FilesystemAdapter $filesystemCache,
        PayPalCheckOrderStatusActionInterface $payPalCheckOrderStatusAction
    ) {
        parent::__construct([$filesystemCache, $arrayCache]);
        $this->payPalCheckOrderStatusAction = $payPalCheckOrderStatusAction;
    }

    const CACHE_TTL = [
        PayPalOrderStatus::CREATED => 600,
        PayPalOrderStatus::PAYER_ACTION_REQUIRED => 600,
        PayPalOrderStatus::APPROVED => 600,
        PayPalOrderStatus::VOIDED => 3600,
        PayPalOrderStatus::SAVED => 3600,
        PayPalOrderStatus::CANCELED => 3600,
        PayPalOrderStatus::COMPLETED => 3600,
    ];

    /**
     * {@inheritdoc}
     */
    public function updateOrderCache($orderResponse)
    {
        $currentOrderPayPal = $this->getValue($orderResponse->getId());

        if ($currentOrderPayPal && !$this->payPalCheckOrderStatusAction->execute($currentOrderPayPal['status'], $orderResponse->getStatus())) {
            return;
        }

        $this->set($orderResponse->getId(), $orderResponse->toArray());
    }

    /**
     * {@inheritdoc}
     */
    public function refresh(string $id, array $freshOrder, $fundingSource = null, $authenticationResult = null): array
    {
        $cachedOrder = $this->getValue($id);

        $freshOrder = array_filter($freshOrder, static function ($value) {
            return $value !== null;
        });

        $order = array_replace_recursive(is_array($cachedOrder) ? $cachedOrder : [], $freshOrder);

        if (isset($freshOrder['payment_source']) && is_array($freshOrder['payment_source'])) {
            $order['payment_source'] = $freshOrder['payment_source'];

            if ($fundingSource
                && $authenticationResult
                && isset($order['payment_source'][$fundingSource])
                && is_array($order['payment_source'][$fundingSource])
                && !isset($order['payment_source'][$fundingSource]['authentication_result'])
            ) {
                $order['payment_source'][$fundingSource]['authentication_result'] = $authenticationResult;
            }
        }

        $this->set($id, $order);

        return $order;
    }

    /**
     * {@inheritdoc}
     */
    public function has($key): bool
    {
        return parent::hasItem($key);
    }

    /**
     * {@inheritdoc}
     */
    public function getValue($key)
    {
        return parent::getItem($key)->get();
    }

    /**
     * {@inheritdoc}
     *
     * @return bool
     */
    public function set(string $key, $value, $ttl = null): bool
    {
        if (!$ttl && isset($value['status']) && isset(self::CACHE_TTL[$value['status']])) {
            $ttl = self::CACHE_TTL[$value['status']];
        }

        $cacheItem = $this->getItem($key)->set($value)->expiresAfter($ttl);

        return $this->save($cacheItem);
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $key): bool
    {
        return parent::deleteItem($key);
    }
}
