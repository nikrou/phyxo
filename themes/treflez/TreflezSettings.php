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

namespace Themes\treflez;

use Phyxo\Extension\AbstractExtensionSettings;
use Symfony\Component\Validator\Constraints as Assert;

class TreflezSettings extends AbstractExtensionSettings
{
    public const ?string LEGACY_CONF_PARAM = 'treflez';

    public bool $fluid_width = false;

    public bool $fluid_width_col_xxl = true;

    #[Assert\Choice(choices: ['navbar-light', 'navbar-dark'])]
    public string $navbar_main_style = 'navbar-light';

    public string $navbar_main_bg = 'bg-light';

    #[Assert\Choice(choices: ['navbar-light', 'navbar-dark'])]
    public string $navbar_contextual_style = 'navbar-light';

    public string $navbar_contextual_bg = 'bg-light';

    public bool $slick_enabled = true;

    #[Assert\Choice(choices: ['ondemand', 'progressive'])]
    public string $slick_lazyload = 'ondemand';

    public bool $slick_infinite = false;

    public bool $slick_centered = false;

    #[Assert\Choice(choices: ['jumbotron', 'fancy', 'none'])]
    public string $page_header = 'jumbotron';

    public bool $page_header_full = false;

    public string $page_header_image = '';

    public bool $page_header_both_navs = true;

    #[Assert\Choice(choices: ['cards', 'tabs', 'sidebar', 'disabled'])]
    public string $picture_info = 'cards';

    public bool $photoswipe = true;

    public bool $loop = true;

    public bool $photoswipe_metadata = false;

    #[Assert\Choice(choices: ['picture', 'photoswipe', 'photoswipe_mobile_only'])]
    public string $thumbnail_linkto = 'picture';

    public bool $thumbnail_caption = true;

    #[Assert\Choice(choices: ['simple', 'advanced'])]
    public string $thumbnail_cat_desc = 'simple';

    #[Assert\Choice(choices: ['never', 'always', 'mobile_only'])]
    public string $category_wells = 'never';

    public bool $logo_image_enabled = false;

    public string $logo_image_path = '';

    public bool $quicksearch_navbar = false;

    public bool $cat_descriptions = false;

    public bool $cat_nb_images = true;

    public bool $social_enabled = true;

    public bool $social_buttons = false;

    public bool $social_twitter = true;

    public bool $social_facebook = true;

    public bool $social_pinterest = true;

    public bool $social_vk = true;

    #[Assert\Choice(choices: ['basic', 'html5'])]
    public string $tag_cloud_type = 'basic';
}
