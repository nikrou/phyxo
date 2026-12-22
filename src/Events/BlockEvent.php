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

use Phyxo\Block\BlockManager;
use Phyxo\Block\DisplayBlock;
use Phyxo\Block\RegisteredBlock;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when the blocks of the menubar are registered, so that a plugin can add its own: a dropdown of links laid
 * out by the theme (addDropdown()), or a block with its own template (getMenu()->registerBlock()).
 */
class BlockEvent extends Event
{
    public function __construct(private readonly BlockManager $menu)
    {
    }

    public function getMenu(): BlockManager
    {
        return $this->menu;
    }

    /**
     * The title is a key of the translations: the theme and the page of the menu in the admin area translate it. That
     * page also shows the owner. A dropdown without link is not displayed.
     *
     * @param list<array{name: string, url: string, title?: string, new_window?: bool}> $links
     */
    public function addDropdown(string $id, string $title, array $links, string $owner): void
    {
        $this->menu->registerBlock(new RegisteredBlock($id, $title, $owner, static function (DisplayBlock $block) use ($links): void {
            if ($links !== []) {
                $block->setData(['links' => $links]);
                $block->setTemplate('menubar_dropdown');
            }
        }));
    }
}
