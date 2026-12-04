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

interface ModuleRepairInterface
{
    /**
     * Checks if the module installation is incomplete: a declared admin tab is missing
     * or the module is not registered on any hook.
     *
     * @return bool
     */
    public function isRepairNeeded(): bool;

    /**
     * Runs the installers again, then registers missing admin tabs and the given hooks.
     * Hooks are only registered in the shops where the module has none, so a shop that still has hooks is not changed.
     * Every installer runs. Tabs and hooks are only registered when all installers succeeded,
     * so a failed repair is still detected by isRepairNeeded() and can be run again.
     *
     * Merchant settings are kept: stored configuration values, funding sources status and order,
     * and order state mappings to an existing order state. As on installation, countries and currencies not supported by PayPal
     * are removed from the module restrictions.
     *
     * It must only be called when isRepairNeeded() is true.
     *
     * @param string[] $hooks Hooks the module must be registered on
     *
     * @return bool
     */
    public function repair(array $hooks): bool;

    /**
     * @return string[] Failed steps of the last repair, with the exception message when there is one
     */
    public function getErrors(): array;
}
