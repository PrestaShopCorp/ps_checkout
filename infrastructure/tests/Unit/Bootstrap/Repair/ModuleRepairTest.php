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

namespace Tests\Unit\PsCheckout\Infrastructure\Bootstrap\Repair;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PsCheckout\Infrastructure\Adapter\ShopContextInterface;
use PsCheckout\Infrastructure\Bootstrap\Install\InstallerInterface;
use PsCheckout\Infrastructure\Bootstrap\Repair\ModuleRepair;
use Psr\Log\LoggerInterface;

class ModuleRepairTest extends TestCase
{
    private const HOOKS = ['paymentOptions', 'displayHeader'];

    private const PAYMENT_OPTIONS_HOOK_ID = 7;

    private const MODULE_ID = 12;

    private const SHOP_CONTEXT = ['context' => 1, 'shop_id' => 1, 'group_shop_id' => 1];

    /** @var \Module|MockObject */
    private $module;

    /** @var \Db|MockObject */
    private $db;

    /** @var InstallerInterface|MockObject */
    private $installer;

    /** @var InstallerInterface|MockObject */
    private $nextInstaller;

    /** @var ShopContextInterface|MockObject */
    private $shopContext;

    /** @var LoggerInterface|MockObject */
    private $logger;

    /** @var ModuleRepair */
    private $moduleRepair;

    protected function setUp(): void
    {
        $this->module = $this->createMock(\Module::class);
        $this->module->id = self::MODULE_ID;
        $this->module->name = 'ps_checkout';
        $this->module->method('getTabs')->willReturn([
            ['class_name' => 'AdminAjaxPrestashopCheckout', 'visible' => false],
        ]);

        $this->db = $this->createMock(\Db::class);
        $this->db->method('escape')->willReturnArgument(0);
        $this->installer = $this->createMock(InstallerInterface::class);
        $this->nextInstaller = $this->createMock(InstallerInterface::class);
        $this->nextInstaller->method('init')->willReturn(true);
        $this->shopContext = $this->createMock(ShopContextInterface::class);
        $this->shopContext->method('getCurrent')->willReturn(self::SHOP_CONTEXT);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->moduleRepair = new ModuleRepair(
            $this->module,
            $this->db,
            ['database tables' => $this->installer, 'default configuration' => $this->nextInstaller],
            $this->shopContext,
            $this->logger
        );
    }

    public function testRepairIsNotNeededWhenTabAndHooksAreRegistered(): void
    {
        $this->mockDatabaseState(true, 25);

        $this->assertFalse($this->moduleRepair->isRepairNeeded());
    }

    public function testRepairIsNeededWhenTabIsMissing(): void
    {
        $this->mockDatabaseState(false, 25);

        $this->assertTrue($this->moduleRepair->isRepairNeeded());
    }

    public function testRepairIsNeededWhenNoHookIsRegistered(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->assertTrue($this->moduleRepair->isRepairNeeded());
    }

    public function testRepairRunsInstallersAndRegistersTabsAndHooks(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->shopContext->expects($this->once())->method('setAllShopContext');
        $this->installer->expects($this->once())->method('init')->willReturn(true);
        $this->nextInstaller->expects($this->once())->method('init');
        $this->module->expects($this->once())->method('registerHook')->with(self::HOOKS, [1, 2])->willReturn(true);

        $this->assertTrue($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame([], $this->moduleRepair->getErrors());
    }

    public function testRepairRestoresTheShopContext(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willReturn(true);
        $this->module->method('registerHook')->willReturn(true);
        $contexts = [];
        $this->shopContext->method('setContext')->willReturnCallback(function (array $context) use (&$contexts) {
            $contexts[] = $context;
        });

        $this->moduleRepair->repair(self::HOOKS);

        $this->assertSame(self::SHOP_CONTEXT, end($contexts));
    }

    public function testRepairRunsTheNextInstallersWhenOneFails(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willReturn(false);
        $this->nextInstaller->expects($this->once())->method('init');
        $this->logger->expects($this->once())->method('error')->with('Module repair failed: installer execution: database tables');

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame(['installer execution: database tables'], $this->moduleRepair->getErrors());
    }

    public function testRepairRunsTheNextInstallersWhenOneThrows(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willThrowException(new \RuntimeException('Table creation failed'));
        $this->nextInstaller->expects($this->once())->method('init');
        $this->shopContext->expects($this->once())->method('setContext')->with(self::SHOP_CONTEXT);

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame(['installer execution: database tables: Table creation failed'], $this->moduleRepair->getErrors());
    }

    public function testRepairDoesNotRegisterTabsAndHooksWhenAnInstallerFails(): void
    {
        // Tab missing: registering it would need the database, so the test fails if the step runs
        $this->mockDatabaseState(false, 0);

        $this->installer->method('init')->willReturn(false);
        $this->module->expects($this->never())->method('getTabs')->willReturn([]);
        $this->module->expects($this->never())->method('registerHook');
        $this->module->expects($this->never())->method('updatePosition');

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
    }

    public function testRepairFailsWhenHookRegistrationFails(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willReturn(true);
        $this->module->method('registerHook')->willReturn(false);
        $this->module->expects($this->never())->method('updatePosition');

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame(['hooks registration'], $this->moduleRepair->getErrors());
    }

    public function testRepairFailsAndRestoresTheShopContextWhenItCannotBePrepared(): void
    {
        $this->db->method('executeS')->willThrowException(new \RuntimeException('Query failed'));

        $this->installer->expects($this->never())->method('init');
        $this->module->expects($this->never())->method('registerHook');
        $this->shopContext->expects($this->once())->method('setContext')->with(self::SHOP_CONTEXT);
        $this->logger->expects($this->once())->method('error')->with('Module repair failed: preparation');

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame(['preparation: Query failed'], $this->moduleRepair->getErrors());
    }

    public function testErrorsOfAPreviousRepairAreCleared(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willReturnOnConsecutiveCalls(false, true);
        $this->module->method('registerHook')->willReturn(true);

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
        $this->assertTrue($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame([], $this->moduleRepair->getErrors());
    }

    public function testRepairMovesTheModuleFirstAmongPaymentOptionsInEveryShop(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willReturn(true);
        $this->module->method('registerHook')->willReturn(true);
        $contexts = [];
        $this->shopContext->method('setContext')->willReturnCallback(function (array $context) use (&$contexts) {
            $contexts[] = $context;
        });
        $this->module->expects($this->exactly(2))->method('updatePosition')->with(self::PAYMENT_OPTIONS_HOOK_ID, false, 1);

        $this->assertTrue($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame(
            [['context' => \Shop::CONTEXT_SHOP, 'shop_id' => 1], ['context' => \Shop::CONTEXT_SHOP, 'shop_id' => 2], self::SHOP_CONTEXT],
            $contexts
        );
    }

    public function testRepairKeepsHooksAndPositionWhenEveryShopStillHasHooks(): void
    {
        $this->mockDatabaseState(true, 25);

        $this->installer->method('init')->willReturn(true);
        // Hooks removed on purpose by the merchant must not come back
        $this->module->expects($this->never())->method('registerHook');
        $this->module->expects($this->never())->method('updatePosition');

        $this->assertTrue($this->moduleRepair->repair(self::HOOKS));
    }

    public function testRepairOnlyRegistersHooksInTheShopsWithoutAnyHook(): void
    {
        $this->mockDatabaseState(true, 25, self::MODULE_ID, [2]);

        $this->installer->method('init')->willReturn(true);
        $contexts = [];
        $this->shopContext->method('setContext')->willReturnCallback(function (array $context) use (&$contexts) {
            $contexts[] = $context;
        });
        $this->module->expects($this->once())->method('registerHook')->with(self::HOOKS, [2])->willReturn(true);
        $this->module->expects($this->once())->method('updatePosition')->with(self::PAYMENT_OPTIONS_HOOK_ID, false, 1);

        $this->assertTrue($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame([['context' => \Shop::CONTEXT_SHOP, 'shop_id' => 2], self::SHOP_CONTEXT], $contexts);
    }

    public function testRepairSucceedsWhenTheModuleIsAloneOnPaymentOptions(): void
    {
        $this->mockDatabaseState(true, 0);

        $this->installer->method('init')->willReturn(true);
        $this->module->method('registerHook')->willReturn(true);
        // PrestaShop returns false when there is nothing to move
        $this->module->method('updatePosition')->willReturn(false);
        $this->logger->expects($this->never())->method('error');

        $this->assertTrue($this->moduleRepair->repair(self::HOOKS));
    }

    public function testRepairFailsWhenTheModuleIsNotFirstAmongPaymentOptions(): void
    {
        $this->mockDatabaseState(true, 0, 34);

        $this->installer->method('init')->willReturn(true);
        $this->module->method('registerHook')->willReturn(true);

        $this->assertFalse($this->moduleRepair->repair(self::HOOKS));
        $this->assertSame(['payment options position'], $this->moduleRepair->getErrors());
    }

    /**
     * @param int[]|null $shopsWithoutHooks Defaults to both shops when no hook is registered, to none otherwise
     */
    private function mockDatabaseState(bool $tabExists, int $registeredHooks, int $firstPaymentModuleId = self::MODULE_ID, ?array $shopsWithoutHooks = null): void
    {
        $shopsWithoutHooks = $shopsWithoutHooks ?? ($registeredHooks ? [] : [1, 2]);
        $this->db->method('executeS')->willReturn(array_map(function (int $shopId) {
            return ['id_shop' => (string) $shopId];
        }, $shopsWithoutHooks));
        $this->db->method('getValue')->willReturnCallback(
            function (string $query) use ($tabExists, $registeredHooks, $firstPaymentModuleId) {
                if (strpos($query, 'COUNT(*)') !== false) {
                    return (string) $registeredHooks;
                }

                if (strpos($query, 'paymentOptions') !== false) {
                    return (string) self::PAYMENT_OPTIONS_HOOK_ID;
                }

                if (strpos($query, 'ORDER BY `position`') !== false) {
                    return (string) $firstPaymentModuleId;
                }

                return $tabExists ? '99' : false;
            }
        );
    }
}
