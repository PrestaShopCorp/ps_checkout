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

namespace PsCheckout\Infrastructure\Bootstrap\Repair;

use PsCheckout\Infrastructure\Adapter\ShopContextInterface;
use PsCheckout\Infrastructure\Bootstrap\Install\InstallerInterface;
use Psr\Log\LoggerInterface;

/**
 * Detects and repairs an incomplete module installation.
 *
 * PrestaShop resets a module by uninstalling then installing it. When the install step fails,
 * the module stays flagged as installed but its admin tabs and hooks are gone, which makes
 * the configuration page unusable.
 */
class ModuleRepair implements ModuleRepairInterface
{
    /**
     * @var \Module
     */
    private $module;

    /**
     * @var \Db
     */
    private $db;

    /**
     * @var array<string, InstallerInterface> Installers to run, indexed by the step name used in logs
     */
    private $installers;

    /**
     * @var ShopContextInterface
     */
    private $shopContext;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param \Module $module
     * @param \Db $db
     * @param array<string, InstallerInterface> $installers
     * @param ShopContextInterface $shopContext
     * @param LoggerInterface $logger
     */
    public function __construct(
        \Module $module,
        \Db $db,
        array $installers,
        ShopContextInterface $shopContext,
        LoggerInterface $logger
    ) {
        $this->module = $module;
        $this->db = $db;
        $this->installers = $installers;
        $this->shopContext = $shopContext;
        $this->logger = $logger;
    }

    /**
     * {@inheritdoc}
     */
    public function isRepairNeeded(): bool
    {
        return !empty($this->getMissingTabs()) || !$this->hasRegisteredHooks();
    }

    /**
     * {@inheritdoc}
     */
    public function repair(array $hooks): bool
    {
        $currentShopContext = $this->shopContext->getCurrent();
        $this->shopContext->setAllShopContext();
        $hadRegisteredHooks = $this->hasRegisteredHooks();

        try {
            // Every step runs even if a previous one failed, to restore as much as possible
            $tabsRegistered = $this->runStep('admin tabs registration', function () {
                return $this->registerMissingTabs();
            });
            $installerExecuted = $this->runInstallers();
            $hooksRegistered = $this->runStep('hooks registration', function () use ($hooks) {
                return (bool) $this->module->registerHook($hooks);
            });

            // Hooks registered again are added last. When they were still there, the position chosen by the merchant is kept.
            if (!$hadRegisteredHooks) {
                $this->moveToFirstPaymentOption();
            }
        } finally {
            $this->shopContext->setContext($currentShopContext);
        }

        $result = $tabsRegistered && $installerExecuted && $hooksRegistered;

        $this->logger->info('Module repair finished', [
            'success' => $result,
            'tabsRegistered' => $tabsRegistered,
            'installerExecuted' => $installerExecuted,
            'hooksRegistered' => $hooksRegistered,
        ]);

        return $result;
    }

    /**
     * Each installer runs on its own, so a failing one does not prevent the next ones from running.
     *
     * @return bool
     */
    private function runInstallers(): bool
    {
        $result = true;

        foreach ($this->installers as $name => $installer) {
            $result = $this->runStep('installer execution: ' . $name, function () use ($installer) {
                return $installer->init();
            }) && $result;
        }

        return $result;
    }

    /**
     * @param string $name
     * @param callable $step
     *
     * @return bool
     */
    private function runStep(string $name, callable $step): bool
    {
        try {
            $result = (bool) $step();
        } catch (\Throwable $exception) {
            $this->logger->error('Module repair failed: ' . $name, [
                'exception' => get_class($exception),
                'exceptionCode' => $exception->getCode(),
                'exceptionMessage' => $exception->getMessage(),
            ]);

            return false;
        }

        if (!$result) {
            $this->logger->error('Module repair failed: ' . $name);
        }

        return $result;
    }

    /**
     * @return array<int, array{class_name: string, visible: bool}> Tabs declared by the module that are not in database
     */
    private function getMissingTabs(): array
    {
        $missingTabs = [];

        foreach ($this->module->getTabs() as $tab) {
            if (!is_array($tab) || empty($tab['class_name']) || !is_string($tab['class_name'])) {
                continue;
            }

            $tabId = $this->db->getValue(
                'SELECT `id_tab` FROM `' . _DB_PREFIX_ . 'tab` WHERE `class_name` = "' . $this->db->escape($tab['class_name']) . '"'
            );

            if (!$tabId) {
                $missingTabs[] = [
                    'class_name' => $tab['class_name'],
                    'visible' => !isset($tab['visible']) || $tab['visible'],
                ];
            }
        }

        return $missingTabs;
    }

    /**
     * A failed installation leaves the module without any hook, hooks unregistered
     * on purpose by the merchant must not be seen as a broken installation.
     *
     * @return bool
     */
    private function hasRegisteredHooks(): bool
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module` WHERE `id_module` = ' . (int) $this->module->id
        ) > 0;
    }

    /**
     * Same as install(), which puts the module first among the payment options.
     *
     * This is not a repair failure: PrestaShop returns false when the module is the only one
     * on the hook, so there is nothing to move.
     *
     * @return void
     */
    private function moveToFirstPaymentOption()
    {
        try {
            $hookId = (int) $this->db->getValue(
                'SELECT `id_hook` FROM `' . _DB_PREFIX_ . 'hook` WHERE `name` = "paymentOptions"'
            );

            if ($hookId > 0 && $this->module->updatePosition($hookId, false, 1)) {
                return;
            }

            $this->logger->info('Module repair: payment options position not changed');
        } catch (\Throwable $exception) {
            $this->logger->warning('Module repair: payment options position not changed', [
                'exception' => get_class($exception),
                'exceptionCode' => $exception->getCode(),
                'exceptionMessage' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * PrestaShop ModuleTabRegister only runs on a successful installation, so missing tabs are created here.
     *
     * Only tabs without a parent are supported, which is the case of the single hidden tab of the module.
     * A tab declared with parent_class_name, route_name, icon or translated names would need
     * the same handling as ModuleTabRegister.
     *
     * @return bool
     */
    private function registerMissingTabs(): bool
    {
        $result = true;

        foreach ($this->getMissingTabs() as $tabDetails) {
            $names = [];

            foreach (\Language::getIDs(false) as $languageId) {
                if (is_numeric($languageId)) {
                    $names[(int) $languageId] = $tabDetails['class_name'];
                }
            }

            $tab = new \Tab();
            $tab->class_name = $tabDetails['class_name'];
            $tab->module = $this->module->name;
            $tab->active = $tabDetails['visible'];
            $tab->enabled = true;
            $tab->id_parent = 0;
            $tab->name = $names;

            $result = $tab->save() && $result;
        }

        return $result;
    }
}
