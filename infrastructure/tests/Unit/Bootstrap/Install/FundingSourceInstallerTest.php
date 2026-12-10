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
use PsCheckout\Core\FundingSource\Repository\FundingSourceRepositoryInterface;
use PsCheckout\Infrastructure\Bootstrap\Install\FundingSourceInstaller;
use PsCheckout\Infrastructure\Repository\ShopRepositoryInterface;

class FundingSourceInstallerTest extends TestCase
{
    /** @var ShopRepositoryInterface|MockObject */
    private $shopRepository;

    /** @var FundingSourceRepositoryInterface|MockObject */
    private $fundingSourceRepository;

    protected function setUp(): void
    {
        $this->shopRepository = $this->createMock(ShopRepositoryInterface::class);
        $this->shopRepository->method('getAll')->willReturn([
            1 => ['id_shop' => '1'],
            3 => ['id_shop' => '3'],
        ]);
        $this->fundingSourceRepository = $this->createMock(FundingSourceRepositoryInterface::class);
    }

    public function testItResetsFundingSourcesOfEveryShopByDefault(): void
    {
        $this->fundingSourceRepository->expects($this->never())->method('populateMissingWithDefaultValues');
        $this->fundingSourceRepository->expects($this->exactly(2))
            ->method('populateWithDefaultValues')
            ->withConsecutive([1], [3]);

        $installer = new FundingSourceInstaller($this->shopRepository, $this->fundingSourceRepository);

        $this->assertTrue($installer->init());
    }

    public function testItOnlyAddsMissingFundingSourcesWhenExistingOnesAreKept(): void
    {
        $this->fundingSourceRepository->expects($this->never())->method('populateWithDefaultValues');
        $this->fundingSourceRepository->expects($this->exactly(2))
            ->method('populateMissingWithDefaultValues')
            ->withConsecutive([1], [3]);

        $installer = new FundingSourceInstaller($this->shopRepository, $this->fundingSourceRepository, true);

        $this->assertTrue($installer->init());
    }
}
