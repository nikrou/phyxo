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

namespace Phyxo\Language;

use RuntimeException;
use Symfony\Component\Translation\TranslatableMessage;

class LanguageActionException extends RuntimeException
{
    private readonly TranslatableMessage $translatableMessage;

    /**
     * @param array<string, string> $parameters
     */
    public function __construct(string $message, array $parameters = [])
    {
        $placeholders = array_map(static fn (string $name): string => '{' . $name . '}', array_keys($parameters));
        parent::__construct(strtr($message, array_combine($placeholders, array_values($parameters))));

        $this->translatableMessage = new TranslatableMessage($message, $parameters, 'admin');
    }

    public function getTranslatableMessage(): TranslatableMessage
    {
        return $this->translatableMessage;
    }
}
