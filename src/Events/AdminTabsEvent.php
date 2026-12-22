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

use Phyxo\TabSheet\TabSheet;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched under the name returned by eventName() when the tabs of a page of the admin area are built, before one
 * of them is selected, so that a plugin can add a tab leading to a page of its own.
 */
class AdminTabsEvent extends Event
{
    private const string EVENT_NAME_PREFIX = 'phyxo.admin_tabs.';

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(private readonly string $tabs, private readonly TabSheet $tabSheet, private readonly array $context = [])
    {
    }

    public static function eventName(string $tabs): string
    {
        return self::EVENT_NAME_PREFIX . $tabs;
    }

    public function getTabs(): string
    {
        return $this->tabs;
    }

    public function getTabSheet(): TabSheet
    {
        return $this->tabSheet;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }
}
