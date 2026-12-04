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

namespace Tests\Unit\PsCheckout\Infrastructure\Bootstrap\Install;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PsCheckout\Core\Settings\Configuration\DefaultConfiguration;
use PsCheckout\Infrastructure\Adapter\ConfigurationInterface;
use PsCheckout\Infrastructure\Bootstrap\Install\ConfigurationInstaller;
use PsCheckout\Infrastructure\Repository\ShopRepositoryInterface;

class ConfigurationInstallerTest extends TestCase
{
    /** @var ShopRepositoryInterface|MockObject */
    private $shopRepository;

    /** @var ConfigurationInterface|MockObject */
    private $configuration;

    /** @var ConfigurationInstaller */
    private $installer;

    protected function setUp(): void
    {
        $this->shopRepository = $this->createMock(ShopRepositoryInterface::class);
        $this->configuration = $this->createMock(ConfigurationInterface::class);
        $this->installer = new ConfigurationInstaller($this->shopRepository, $this->configuration);
    }

    public function testItWritesEveryDefaultValueWhenNothingIsStored(): void
    {
        $this->shopRepository->method('getAll')->willReturn([1 => ['id_shop' => '1']]);
        $this->configuration->method('existsForSpecificShop')->willReturn(false);

        $this->configuration->expects($this->exactly(count(DefaultConfiguration::DEFAULT_CONFIGURATION_VALUES)))
            ->method('setForSpecificShop')
            ->willReturn(true);

        $this->assertTrue($this->installer->init());
    }

    public function testItKeepsStoredValuesEvenWhenTheyAreFalsy(): void
    {
        $this->shopRepository->method('getAll')->willReturn([1 => ['id_shop' => '1']]);
        // A setting disabled by the merchant is stored but reads as a falsy value
        $this->configuration->method('existsForSpecificShop')->willReturn(true);
        $this->configuration->method('getForSpecificShop')->willReturn(null);

        $this->configuration->expects($this->never())->method('setForSpecificShop');

        $this->assertTrue($this->installer->init());
    }

    public function testItWritesOnlyTheMissingValues(): void
    {
        $this->shopRepository->method('getAll')->willReturn([1 => ['id_shop' => '1']]);
        $this->configuration->method('existsForSpecificShop')->willReturnCallback(
            function (string $name): bool {
                return $name !== 'PS_CHECKOUT_CARD_PAYMENT_ENABLED';
            }
        );

        $this->configuration->expects($this->once())
            ->method('setForSpecificShop')
            ->with('PS_CHECKOUT_CARD_PAYMENT_ENABLED', true, 1)
            ->willReturn(true);

        $this->assertTrue($this->installer->init());
    }

    public function testItUsesTheIdOfEveryShop(): void
    {
        $this->shopRepository->method('getAll')->willReturn([
            1 => ['id_shop' => '1'],
            3 => ['id_shop' => '3'],
        ]);
        $this->configuration->method('existsForSpecificShop')->willReturn(false);

        $shopIds = [];
        $this->configuration->method('setForSpecificShop')->willReturnCallback(
            function (string $name, $value, int $shopId) use (&$shopIds): bool {
                $shopIds[$shopId] = true;

                return true;
            }
        );

        $this->installer->init();

        $this->assertSame([1, 3], array_keys($shopIds));
    }

    public function testItFailsWhenAValueCannotBeWritten(): void
    {
        $this->shopRepository->method('getAll')->willReturn([1 => ['id_shop' => '1']]);
        $this->configuration->method('existsForSpecificShop')->willReturn(false);
        $this->configuration->method('setForSpecificShop')->willReturn(false);

        $this->assertFalse($this->installer->init());
    }

    public function testItKeepsWritingAfterAFailedWrite(): void
    {
        $this->shopRepository->method('getAll')->willReturn([1 => ['id_shop' => '1'], 2 => ['id_shop' => '2']]);
        $this->configuration->method('existsForSpecificShop')->willReturn(false);
        $this->configuration->expects($this->exactly(2 * count(DefaultConfiguration::DEFAULT_CONFIGURATION_VALUES)))
            ->method('setForSpecificShop')
            ->willReturn(false);

        $this->assertFalse($this->installer->init());
    }
}
