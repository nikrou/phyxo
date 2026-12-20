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

namespace App\Exception;

use RuntimeException;

final class CommentRejectedException extends RuntimeException
{
    /**
     * The reasons are translated: they are shown to the user.
     *
     * @param list<string> $reasons
     */
    public function __construct(private readonly array $reasons)
    {
        parent::__construct($reasons === [] ? 'Comment rejected.' : implode('; ', $reasons));
    }

    /**
     * @return list<string>
     */
    public function getReasons(): array
    {
        return $this->reasons;
    }
}
