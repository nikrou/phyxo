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

namespace App\Tests\Repository\Criteria;

use App\Repository\Criteria\SortOrder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use SortDirection;

class SortOrderTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, SortDirection}>
     */
    public static function directions(): iterable
    {
        yield 'upper case ascending' => ['ASC', SortDirection::Ascending];
        yield 'lower case ascending' => ['asc', SortDirection::Ascending];
        yield 'upper case descending' => ['DESC', SortDirection::Descending];
        yield 'mixed case descending' => ['Desc', SortDirection::Descending];
        yield 'no direction' => [null, SortDirection::Ascending];
    }

    #[DataProvider('directions')]
    public function testToDirection(?string $order, SortDirection $expected): void
    {
        $this->assertSame($expected, SortOrder::toDirection($order));
    }

    #[TestWith([''])]
    #[TestWith(['descending'])]
    #[TestWith(['1; DROP TABLE phyxo_images'])]
    public function testInvalidDirection(string $order): void
    {
        $this->expectException(InvalidArgumentException::class);

        SortOrder::toDirection($order);
    }
}
