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

namespace App\Enum;

enum ApiTokenScope: string
{
    case READ = 'read';
    case WRITE = 'write';
    case ADMIN = 'admin';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The scope admin only opens /api/admin: reading or changing something there also needs read or write.
     *
     * @param array<self> $scopes
     */
    public static function allowAnyRequest(array $scopes): bool
    {
        return in_array(self::READ, $scopes, true) || in_array(self::WRITE, $scopes, true);
    }
}
