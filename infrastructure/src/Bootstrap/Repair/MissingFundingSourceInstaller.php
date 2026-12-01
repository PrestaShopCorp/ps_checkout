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

use PsCheckout\Core\FundingSource\Repository\FundingSourceRepositoryInterface;
use PsCheckout\Infrastructure\Bootstrap\Install\InstallerInterface;
use PsCheckout\Infrastructure\Repository\ShopRepositoryInterface;

/**
 * Adds the funding sources missing from a shop without changing the ones the merchant already configured.
 */
class MissingFundingSourceInstaller implements InstallerInterface
{
    /**
     * @var ShopRepositoryInterface
     */
    private $shop;

    /**
     * @var FundingSourceRepositoryInterface
     */
    private $fundingSourceRepository;

    public function __construct(ShopRepositoryInterface $shop, FundingSourceRepositoryInterface $fundingSourceRepository)
    {
        $this->shop = $shop;
        $this->fundingSourceRepository = $fundingSourceRepository;
    }

    /**
     * {@inheritdoc}
     */
    public function init(): bool
    {
        foreach ($this->shop->getAll() as $shop) {
            if (!is_array($shop) || !isset($shop['id_shop']) || !is_numeric($shop['id_shop'])) {
                continue;
            }

            $this->fundingSourceRepository->populateMissingWithDefaultValues((int) $shop['id_shop']);
        }

        return true;
    }
}
