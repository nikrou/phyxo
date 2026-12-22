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

namespace Plugins\RoutedPlugin\Controller;

use App\Services\AdminPhotoTabs;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MapController
{
    #[Route('/routed-plugin/map/{album_id}', name: 'plugin_routed_plugin_map', requirements: ['album_id' => '\d+'])]
    public function map(int $album_id, UrlGeneratorInterface $urlGenerator): Response
    {
        return new Response(sprintf('map of album %d at %s', $album_id, $urlGenerator->generate('plugin_routed_plugin_map', ['album_id' => $album_id])));
    }

    #[Route('/admin/routed-plugin', name: 'plugin_routed_plugin_admin')]
    public function admin(): Response
    {
        return new Response('admin of the plugin');
    }

    #[Route('/admin/routed-plugin/photo/{image_id}/{category_id}', name: 'plugin_routed_plugin_photo', defaults: ['category_id' => null], requirements: ['image_id' => '\d+', 'category_id' => '\d+'])]
    public function photo(int $image_id, ?int $category_id, AdminPhotoTabs $adminPhotoTabs): Response
    {
        $tabs = [];
        foreach ($adminPhotoTabs->create($image_id, $category_id, 'routed_plugin') as $name => $tab) {
            $tabs[] = $name . ($tab->getSelected() ? ' (selected)' : '');
        }

        return new Response(implode(', ', $tabs));
    }
}
