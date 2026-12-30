<?php
/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Phyxo;

use App\Entity\Config;
use App\Enum\ConfEnum;
use App\Repository\ConfigRepository;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

class ConfTest extends TestCase
{
    use ProphecyTrait;

    public function testLoadFromDB(): void
    {
        $conf = $this->createConf();

        $this->assertSame('value', $conf['simple_value']);
        $this->assertTrue($conf['boolean_true']);
        $this->assertFalse($conf['boolean_false']);
        $this->assertSame(15, $conf['integer']);
        $this->assertSame(0.8, $conf['float']);
        $this->assertSame(['one', 'two', 'three'], $conf['array']);
        $this->assertSame(['key1' => 'value1', 'key2' => 'value2'], $conf['hash']);
        $this->assertTrue(isset($conf['simple_value']));
        $this->assertFalse(isset($conf['unknown']));
        $this->assertNull($conf['unknown']);
    }

    public function testLoadFromDBWithoutTable(): void
    {
        $configRepository = $this->prophesize(ConfigRepository::class);
        $configRepository->findAll()->willThrow(new TableNotFoundException($this->prophesize(DriverException::class)->reveal(), null));
        $conf = new Conf($configRepository->reveal());

        $conf->loadFromDB();

        $this->assertNull($conf['simple_value']);
    }

    public function testUpdateConfValue(): void
    {
        $conf = $this->createConf();

        $conf->addOrUpdateParam('simple_value', 'another value', ConfEnum::STRING);

        $this->assertEquals('another value', $conf['simple_value']);
        $this->assertTrue($conf['boolean_true']);
        $this->assertFalse($conf['boolean_false']);
        $this->assertEquals(['one', 'two', 'three'], $conf['array']);
        $this->assertEquals(['key1' => 'value1', 'key2' => 'value2'], $conf['hash']);
    }

    public function testDeleteConfParam(): void
    {
        $conf = $this->createConf();

        unset($conf['simple_value']);

        $this->assertNull($conf['simple_value']);
        $this->assertTrue($conf['boolean_true']);
        $this->assertFalse($conf['boolean_false']);
        $this->assertEquals(['one', 'two', 'three'], $conf['array']);
        $this->assertEquals(['key1' => 'value1', 'key2' => 'value2'], $conf['hash']);
    }

    public function testDeleteMultipleConfParams(): void
    {
        $conf = $this->createConf();

        unset($conf['simple_value'], $conf['boolean_true']);

        $this->assertNull($conf['simple_value']);
        $this->assertNull($conf['boolean_true']);
        $this->assertFalse($conf['boolean_false']);
        $this->assertEquals(['one', 'two', 'three'], $conf['array']);
        $this->assertEquals(['key1' => 'value1', 'key2' => 'value2'], $conf['hash']);
    }

    public function testAddNewKey(): void
    {
        $conf = $this->createConf();

        $conf->addOrUpdateParam('new_key', 'new value', ConfEnum::STRING);

        $this->assertEquals('new value', $conf['new_key']);
        $this->assertEquals('value', $conf['simple_value']);
        $this->assertTrue($conf['boolean_true']);
        $this->assertFalse($conf['boolean_false']);
        $this->assertEquals(['one', 'two', 'three'], $conf['array']);
        $this->assertEquals(['key1' => 'value1', 'key2' => 'value2'], $conf['hash']);
    }

    private function createConf(): Conf
    {
        $configRepository = $this->prophesize(ConfigRepository::class);
        $configRepository->findOneBy(Argument::any())->willReturn(null);
        $configRepository->addOrUpdateConfig(Argument::any())->will(static function (): void {});
        $configRepository->delete(Argument::any())->will(static function (): void {});
        $configRepository->findAll()->willReturn([
            new Config()->setParam('simple_value')->setValue('value'),
            new Config()->setParam('boolean_true')->setValue('true')->setType(ConfEnum::BOOLEAN),
            new Config()->setParam('boolean_false')->setValue('false')->setType(ConfEnum::BOOLEAN),
            new Config()->setParam('integer')->setValue('15')->setType(ConfEnum::INTEGER),
            new Config()->setParam('float')->setValue('0.8')->setType(ConfEnum::JSON),
            new Config()->setParam('array')->setValue('["one","two","three"]')->setType(ConfEnum::JSON),
            new Config()->setParam('hash')->setValue('{"key1":"value1","key2":"value2"}')->setType(ConfEnum::JSON),
        ]);
        $conf = new Conf($configRepository->reveal());
        $conf->loadFromDB();

        return $conf;
    }
}
