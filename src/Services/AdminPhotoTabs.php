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
 * A service rather than a method of AdminPhotoController, so that the page a plugin adds to a photo shows the same tabs.
 */
class AdminPhotoTabs
{
    public const string TABS = 'photo';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function create(int $imageId, ?int $albumId, string $selected): TabSheet
    {
        $params = ['image_id' => $imageId, 'category_id' => $albumId];

        $tabSheet = new TabSheet();
        $tabSheet->add('properties', $this->translator->trans('Properties', [], 'admin'), $this->urlGenerator->generate('admin_photo', $params));
        $tabSheet->add('coi', $this->translator->trans('Center of interest', [], 'admin'), $this->urlGenerator->generate('admin_photo_coi', $params), 'fa-crop');
        $tabSheet->add('rotate', $this->translator->trans('Orientation', [], 'admin'), $this->urlGenerator->generate('admin_photo_rotate', $params), 'fa-rotate-right');

        $this->eventDispatcher->dispatch(new AdminTabsEvent(self::TABS, $tabSheet, ['image_id' => $imageId, 'album_id' => $albumId]), AdminTabsEvent::eventName(self::TABS));
        $tabSheet->select($selected);

        return $tabSheet;
    }
}
