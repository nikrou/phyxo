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

namespace App\Repository\Criteria;

use InvalidArgumentException;
use SortDirection;

/**
 * Sort directions coming from the configuration or from the user ("ASC", "desc", ...) are strings,
 * whereas Doctrine expects a SortDirection: passing a string to QueryBuilder::orderBy() is deprecated.
 */
final class SortOrder
{
    /**
     * @param ?string $order "asc" or "desc", whatever the case; null: ascending
     *
     * @throws InvalidArgumentException for any other value, as Doctrine does
     */
    public static function toDirection(?string $order): SortDirection
    {
        if ($order === null) {
            return SortDirection::Ascending;
        }

        return match (strtolower($order)) {
            'asc' => SortDirection::Ascending,
            'desc' => SortDirection::Descending,
            default => throw new InvalidArgumentException(sprintf('Invalid sort direction "%s".', $order)),
        };
    }
}
