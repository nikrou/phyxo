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

namespace App\Tests\Phyxo\Image;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phyxo\Image\DerivativeParams;

class DerivativeParamsTest extends TestCase
{
    /**
     * @return iterable<string, array{float, string}>
     */
    public static function fractionProvider(): iterable
    {
        yield 'zero' => [0.0, 'a'];
        yield 'half' => [0.5, 'n'];
        yield 'one' => [1.0, 'z'];
        yield 'below zero is clamped' => [-3.0, 'a'];
        yield 'above one is clamped' => [42.0, 'z'];
    }

    #[DataProvider('fractionProvider')]
    public function testFractionToChar(float $fraction, string $expected): void
    {
        $this->assertSame($expected, DerivativeParams::fractionToChar($fraction));
    }

    public function testCharToFractionIsInverseOfFractionToChar(): void
    {
        foreach (range('a', 'z') as $char) {
            $this->assertSame($char, DerivativeParams::fractionToChar(DerivativeParams::charToFraction($char)));
        }
    }
}
