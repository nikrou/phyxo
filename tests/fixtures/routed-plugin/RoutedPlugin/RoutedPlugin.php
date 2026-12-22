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

namespace Plugins\RoutedPlugin;

use App\Events\AdminTabsEvent;
use App\Events\AlbumsDeletedEvent;
use App\Events\BlockEvent;
use App\Events\MenuLinksEvent;
use App\Services\AdminAlbumTabs;
use App\Services\AdminPhotoTabs;
use App\Services\AssetsManager;
use App\Twig\ThemeLoader;
use Override;
use Phyxo\Extension\AbstractPlugin;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class RoutedPlugin extends AbstractPlugin
{
    /** @var list<int> */
    public array $deletedAlbumIds = [];

    public function __construct(AssetsManager $assetsManager, ThemeLoader $themeLoader, private readonly UrlGeneratorInterface $urlGenerator)
    {
        parent::__construct($assetsManager, $themeLoader);
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            AdminTabsEvent::eventName(AdminPhotoTabs::TABS) => 'addPhotoTab',
            AdminTabsEvent::eventName(AdminAlbumTabs::TABS) => 'addAlbumTab',
            AlbumsDeletedEvent::class => 'recordDeletedAlbums',
            MenuLinksEvent::class => 'addMenuLink',
            BlockEvent::class => 'addDropdowns',
        ];
    }

    public function addPhotoTab(AdminTabsEvent $event): void
    {
        $context = $event->getContext();
        $event->getTabSheet()->add(
            'routed_plugin',
            'Location',
            $this->urlGenerator->generate('plugin_routed_plugin_photo', ['image_id' => $context['image_id'], 'category_id' => $context['album_id']]),
            'fa-map'
        );
    }

    public function addAlbumTab(AdminTabsEvent $event): void
    {
        $event->getTabSheet()->add('routed_plugin', 'Tracks', $this->urlGenerator->generate('plugin_routed_plugin_album', $event->getContext()), 'fa-map');
    }

    public function recordDeletedAlbums(AlbumsDeletedEvent $event): void
    {
        $this->deletedAlbumIds = $event->getAlbumIds();
    }

    public function addMenuLink(MenuLinksEvent $event): void
    {
        $event->addLink('routed_plugin', 'World map', $this->urlGenerator->generate('plugin_routed_plugin_map', ['album_id' => 0]));
        $event->addLink('about', 'Not the about page', '/elsewhere');
    }

    public function addDropdowns(BlockEvent $event): void
    {
        $event->addDropdown('mbRoutedPlugin', 'Places', [
            ['name' => 'Lakes & rivers', 'url' => '/routed-plugin/map/1', 'title' => 'Photos of lakes'],
            ['name' => 'Mountains', 'url' => '/routed-plugin/map/2'],
        ], self::getPluginId());
        $event->addDropdown('mbRoutedPluginEmpty', 'Nowhere', [], self::getPluginId());
    }
}
