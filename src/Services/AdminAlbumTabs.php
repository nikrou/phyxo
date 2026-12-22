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

namespace App\Services;

use App\Events\AdminTabsEvent;
use Phyxo\TabSheet\TabSheet;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A service rather than a method of AdminAlbumController, so that the page a plugin adds to an album shows the same tabs.
 */
class AdminAlbumTabs
{
    public const string TABS = 'album';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function create(int $albumId, ?int $parentId, string $selected): TabSheet
    {
        $params = ['album_id' => $albumId, 'parent_id' => $parentId];

        $tabSheet = new TabSheet();
        $tabSheet->add('properties', $this->translator->trans('Properties', [], 'admin'), $this->urlGenerator->generate('admin_album', $params), 'fa-pencil');
        $tabSheet->add('sort_order', $this->translator->trans('Manage photo ranks', [], 'admin'), $this->urlGenerator->generate('admin_album_sort_order', $params), 'fa-random');
        $tabSheet->add('permissions', $this->translator->trans('Permissions', [], 'admin'), $this->urlGenerator->generate('admin_album_permissions', $params), 'fa-lock');
        $tabSheet->add('notification', $this->translator->trans('Notification', [], 'admin'), $this->urlGenerator->generate('admin_album_notification', $params), 'fa-envelope');

        $this->eventDispatcher->dispatch(new AdminTabsEvent(self::TABS, $tabSheet, $params), AdminTabsEvent::eventName(self::TABS));
        $tabSheet->select($selected);

        return $tabSheet;
    }
}
