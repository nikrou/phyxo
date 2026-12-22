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

namespace App\Events;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when the links of the block "Menu" of the menubar are built, so that a plugin can add a link to one of
 * its pages. The links of Phyxo keep their place: a link with the id of one of them is ignored.
 */
class MenuLinksEvent extends Event
{
    /** @var array<string, array{NAME: string, TITLE: string, URL: string}> */
    private array $links = [];

    public function addLink(string $id, string $name, string $url, string $title = ''): void
    {
        $this->links[$id] = ['NAME' => $name, 'TITLE' => $title === '' ? $name : $title, 'URL' => $url];
    }

    /**
     * @return array<string, array{NAME: string, TITLE: string, URL: string}>
     */
    public function getLinks(): array
    {
        return $this->links;
    }
}
