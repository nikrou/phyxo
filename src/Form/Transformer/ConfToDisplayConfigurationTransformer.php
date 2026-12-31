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

namespace App\Form\Transformer;

use App\Enum\ConfEnum;
use App\Form\Model\DisplayConfigurationModel;
use Phyxo\Conf;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * @implements DataTransformerInterface<mixed, DisplayConfigurationModel>
 */
class ConfToDisplayConfigurationTransformer implements DataTransformerInterface
{
    /**
     * @param Conf $conf
     */
    public function transform($conf): DisplayConfigurationModel
    {
        $model = new DisplayConfigurationModel();
        $model->setMenubarFilterIcon($conf['menubar_filter_icon']);
        $model->setIndexNewIcon($conf['index_new_icon']);
        $model->setIndexFlatIcon($conf['index_flat_icon']);
        $model->setIndexSortOrderInput($conf['index_sort_order_input']);
        $model->setIndexPostedDateIcon($conf['index_posted_date_icon']);
        $model->setIndexCreatedDateIcon($conf['index_created_date_icon']);
        $model->setNbAlbumsPage($conf['nb_albums_page']);

        $model->setPictureMetadataIcon($conf['picture_metadata_icon']);
        $model->setPictureDownloadIcon($conf['picture_download_icon']);
        $model->setPictureFavoriteIcon($conf['picture_favorite_icon']);
        $model->setPictureNavigationIcons($conf['picture_navigation_icons']);
        $model->setPictureNavigationThumb($conf['picture_navigation_thumb']);
        $model->setPictureMenu($conf['picture_menu']);

        $model->setPictureInformations($conf['picture_informations']);

        $model->show_thumbnail_caption = $conf['show_thumbnail_caption'];
        $model->show_exif = $conf['show_exif'];
        $model->show_iptc = $conf['show_iptc'];
        $model->top_number = $conf['top_number'];
        $model->paginate_pages_around = $conf['paginate_pages_around'];
        $model->menubar_tag_cloud_items_number = $conf['menubar_tag_cloud_items_number'];
        $model->content_tag_cloud_items_number = $conf['content_tag_cloud_items_number'];
        $model->full_tag_cloud_items_number = $conf['full_tag_cloud_items_number'];
        $model->tag_letters_column_number = $conf['tag_letters_column_number'];
        $model->level_separator = $conf['level_separator'];
        $model->derivative_default_size = $conf['derivative_default_size'];
        $model->tags_default_display_mode = $conf['tags_default_display_mode'];

        return $model;
    }

    /**
     * @param DisplayConfigurationModel $displayConfigurationModel
     */
    public function reverseTransform(mixed $displayConfigurationModel): mixed
    {
        return [
            'menubar_filter_icon' => ['value' => $displayConfigurationModel->getMenubarFilterIcon(), 'type' => ConfEnum::BOOLEAN],
            'index_new_icon' => ['value' => $displayConfigurationModel->getIndexNewIcon(), 'type' => ConfEnum::BOOLEAN],
            'index_flat_icon' => ['value' => $displayConfigurationModel->getIndexFlatIcon(), 'type' => ConfEnum::BOOLEAN],
            'index_sort_order_input' => ['value' => $displayConfigurationModel->getIndexSortOrderInput(), 'type' => ConfEnum::BOOLEAN],
            'index_posted_date_icon' => ['value' => $displayConfigurationModel->getIndexPostedDateIcon(), 'type' => ConfEnum::BOOLEAN],
            'index_created_date_icon' => ['value' => $displayConfigurationModel->getIndexCreatedDateIcon(), 'type' => ConfEnum::BOOLEAN],
            'nb_albums_page' => ['value' => $displayConfigurationModel->getNbAlbumsPage(), 'type' => ConfEnum::INTEGER],
            'picture_metadata_icon' => ['value' => $displayConfigurationModel->getPictureMetadataIcon(), 'type' => ConfEnum::BOOLEAN],
            'picture_download_icon' => ['value' => $displayConfigurationModel->getPictureDownloadIcon(), 'type' => ConfEnum::BOOLEAN],
            'picture_favorite_icon' => ['value' => $displayConfigurationModel->getPictureFavoriteIcon(), 'type' => ConfEnum::BOOLEAN],
            'picture_navigation_icons' => ['value' => $displayConfigurationModel->getPictureNavigationIcons(), 'type' => ConfEnum::BOOLEAN],
            'picture_navigation_thumb' => ['value' => $displayConfigurationModel->getPictureNavigationThumb(), 'type' => ConfEnum::BOOLEAN],
            'picture_menu' => ['value' => $displayConfigurationModel->getPictureMenu(), 'type' => ConfEnum::BOOLEAN],
            'picture_informations' => ['value' => $displayConfigurationModel->getPictureInformations(), 'type' => ConfEnum::JSON],
            'show_thumbnail_caption' => ['value' => $displayConfigurationModel->show_thumbnail_caption, 'type' => ConfEnum::BOOLEAN],
            'show_exif' => ['value' => $displayConfigurationModel->show_exif, 'type' => ConfEnum::BOOLEAN],
            'show_iptc' => ['value' => $displayConfigurationModel->show_iptc, 'type' => ConfEnum::BOOLEAN],
            'top_number' => ['value' => $displayConfigurationModel->top_number, 'type' => ConfEnum::INTEGER],
            'paginate_pages_around' => ['value' => $displayConfigurationModel->paginate_pages_around, 'type' => ConfEnum::INTEGER],
            'menubar_tag_cloud_items_number' => ['value' => $displayConfigurationModel->menubar_tag_cloud_items_number, 'type' => ConfEnum::INTEGER],
            'content_tag_cloud_items_number' => ['value' => $displayConfigurationModel->content_tag_cloud_items_number, 'type' => ConfEnum::INTEGER],
            'full_tag_cloud_items_number' => ['value' => $displayConfigurationModel->full_tag_cloud_items_number, 'type' => ConfEnum::INTEGER],
            'tag_letters_column_number' => ['value' => $displayConfigurationModel->tag_letters_column_number, 'type' => ConfEnum::INTEGER],
            'level_separator' => ['value' => $displayConfigurationModel->level_separator ?? '', 'type' => ConfEnum::STRING],
            'derivative_default_size' => ['value' => $displayConfigurationModel->derivative_default_size, 'type' => ConfEnum::STRING],
            'tags_default_display_mode' => ['value' => $displayConfigurationModel->tags_default_display_mode, 'type' => ConfEnum::STRING],
        ];
    }
}
