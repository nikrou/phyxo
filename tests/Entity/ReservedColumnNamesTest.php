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

namespace App\Tests\Entity;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ReservedColumnNamesTest extends KernelTestCase
{
    /**
     * MySQL 5.7 and MariaDB accept these words as column names without quotes.
     *
     * @see https://dev.mysql.com/doc/refman/9.7/en/keywords.html
     */
    private const array RESERVED_SINCE_MYSQL_8 = [
        'cube', 'cume_dist', 'dense_rank', 'empty', 'except', 'first_value', 'function', 'grouping', 'groups',
        'intersect', 'json_table', 'lag', 'last_value', 'lateral', 'lead', 'library', 'manual', 'nth_value', 'ntile',
        'of', 'over', 'parallel', 'percent_rank', 'qualify', 'rank', 'recursive', 'row', 'row_number', 'rows',
        'system', 'tablesample', 'window',
    ];

    public function testColumnNamesReservedByMySQLAreQuoted(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $unquoted = [];

        foreach ($entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->fieldMappings as $mapping) {
                if ($mapping->quoted !== true && in_array(strtolower($mapping->columnName), self::RESERVED_SINCE_MYSQL_8, true)) {
                    $unquoted[] = $metadata->getName() . '::' . $mapping->fieldName;
                }
            }
        }

        $this->assertSame([], $unquoted);
    }
}
