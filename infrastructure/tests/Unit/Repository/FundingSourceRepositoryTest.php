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

namespace Tests\Unit\PsCheckout\Infrastructure\Repository;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PsCheckout\Core\Settings\Configuration\FundingSourceConfig;
use PsCheckout\Infrastructure\Repository\FundingSourceRepository;

class FundingSourceRepositoryTest extends TestCase
{
    /** @var \Db|MockObject */
    private $db;

    /** @var FundingSourceRepository */
    private $repository;

    protected function setUp(): void
    {
        $this->db = $this->createMock(\Db::class);
        $this->db->method('escape')->willReturnArgument(0);
        $this->repository = new FundingSourceRepository($this->db);
    }

    public function testMissingFundingSourcesAreAddedAfterTheLastPosition(): void
    {
        $missing = array_slice(FundingSourceConfig::FUNDING_SOURCES, 1, 2);
        $this->db->method('getValue')->willReturn('20');
        $this->db->method('getRow')->willReturnCallback(function (\DbQuery $query) use ($missing) {
            foreach ($missing as $name) {
                if (strpos((string) $query, "'" . $name . "'") !== false) {
                    return false;
                }
            }

            return ['name' => 'existing'];
        });
        $inserted = [];
        $this->db->method('insert')->willReturnCallback(function (string $table, array $data) use (&$inserted) {
            $this->assertIsString($data['name']);
            $inserted[$data['name']] = $data['position'];

            return true;
        });
        $this->db->expects($this->never())->method('update');

        $this->repository->populateMissingWithDefaultValues(1);

        $this->assertSame([$missing[0] => 21, $missing[1] => 22], $inserted);
    }

    public function testDefaultValuesResetThePositionOfExistingFundingSources(): void
    {
        $this->db->method('getRow')->willReturn(['name' => 'existing']);
        $this->db->expects($this->never())->method('insert');
        $positions = [];
        $this->db->method('update')->willReturnCallback(function (string $table, array $data) use (&$positions) {
            $positions[] = $data['position'];

            return true;
        });

        $this->repository->populateWithDefaultValues(1);

        $this->assertSame(range(1, count(FundingSourceConfig::FUNDING_SOURCES)), $positions);
    }
}
