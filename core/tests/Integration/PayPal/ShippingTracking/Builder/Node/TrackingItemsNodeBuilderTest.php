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

namespace PsCheckout\Core\Tests\Integration\PayPal\ShippingTracking\Builder\Node;

use PsCheckout\Core\PayPal\ShippingTracking\Builder\Node\TrackingItemsNodeBuilder;
use PsCheckout\Core\Tests\Integration\BaseTestCase;
use Psr\Log\LoggerInterface;

class TrackingItemsNodeBuilderTest extends BaseTestCase
{
    /** @var TrackingItemsNodeBuilder */
    private $builder;

    protected function setUp(): void
    {
        parent::setUp();

        // getProductUrl() and getProductImageUrl() need a Link in the context
        $context = \Context::getContext();
        $this->assertNotNull($context);

        if ($context->link === null) {
            $context->link = new \Link();
        }

        $this->builder = new TrackingItemsNodeBuilder($this->createMock(LoggerInterface::class));
    }

    /**
     * XO-3255: an order line whose product was deleted from the catalog (or a line not linked to a product)
     * made build() pass null to getProductUrl(\Product), and the TypeError aborted the partial refund.
     */
    public function testItBuildsItemsWithoutUrlsWhenTheProductCannotBeLoaded(): void
    {
        $existingProductId = (int) \Db::getInstance()->getValue(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product` ORDER BY `id_product` ASC'
        );
        $this->assertGreaterThan(0, $existingProductId, 'The test database must contain at least one product');

        $deletedProductId = (int) \Db::getInstance()->getValue(
            'SELECT MAX(`id_product`) FROM `' . _DB_PREFIX_ . 'product`'
        ) + 1000;

        $result = $this->builder
            ->setOrderContext((int) \Configuration::get('PS_LANG_DEFAULT'), (int) \Configuration::get('PS_SHOP_DEFAULT'))
            ->setProducts([
                ['id_product' => $existingProductId, 'id_product_attribute' => 0, 'reference' => 'REF-EXISTING', 'quantity' => 1, 'name' => 'Existing product'],
                ['id_product' => $deletedProductId, 'id_product_attribute' => 0, 'reference' => 'REF-DELETED', 'quantity' => 2, 'name' => 'Deleted product'],
                ['id_product' => 0, 'id_product_attribute' => 0, 'reference' => '', 'quantity' => 1, 'name' => 'Free gift'],
            ])
            ->build();

        /** @var array<int, array<string, mixed>> $items */
        $items = $result['items'];
        $this->assertCount(3, $items);

        $this->assertArrayHasKey('url', $items[0]);
        $this->assertArrayHasKey('image_url', $items[0]);

        $this->assertSame(['name' => 'Deleted product', 'quantity' => '2', 'sku' => 'REF-DELETED'], $items[1]);
        $this->assertSame(['name' => 'Free gift', 'quantity' => '1'], $items[2]);
    }
}
