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

namespace Themes\treflez\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Themes\treflez\TreflezSettings;

class TreflezSettingsType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->addCheckbox($builder, 'fluid_width', 'Enabled', 'Use full width containers that span the entire width of the viewport');
        $this->addCheckbox($builder, 'fluid_width_col_xxl', 'Use 6 colums for viewports >= 1680px');

        $this->addCheckbox($builder, 'logo_image_enabled', 'Enabled', 'Display a site logo image instead of plain text');
        $this->addText($builder, 'logo_image_path', 'Path', 'The path to the image, relative to your Phyxo installation folder');

        $this->addChoice($builder, 'page_header', 'Banner style', ['Jumbotron' => 'jumbotron', 'Hero image' => 'fancy', 'Disabled' => 'none']);
        $this->addText($builder, 'page_header_image', 'Background image', 'URL or releative path to the image');
        $this->addCheckbox($builder, 'page_header_both_navs', 'Integrate lower navbar');
        $this->addCheckbox($builder, 'page_header_full', 'Span the full viewport height');

        $this->addChoice(
            $builder,
            'category_wells',
            'Display categories as Bootstrap media wells',
            ['Never' => 'never', 'Always' => 'always', 'On mobile devices only' => 'mobile_only'],
            'This will display categories as media wells with squared thumbnails, similar to the smartpocket mobile theme.'
        );
        $this->addCheckbox($builder, 'cat_descriptions', 'Display category description in grid view');
        $this->addCheckbox($builder, 'cat_nb_images', 'Display number of images in album and subalbums');

        $this->addCheckbox($builder, 'thumbnail_caption', 'Show image caption');
        $this->addChoice($builder, 'thumbnail_linkto', 'Link thumbnail to', [
            'Picture details page' => 'picture',
            'PhotoSwipe Slideshow' => 'photoswipe',
            'Photoswipe Slideshow (Mobile devices only)' => 'photoswipe_mobile_only',
        ]);
        $this->addChoice($builder, 'thumbnail_cat_desc', 'Description display style', ['Simple' => 'simple', 'Advanced' => 'advanced'], expanded: true);

        $this->addChoice($builder, 'picture_info', 'Picture info display position', [
            'Card grid below the image' => 'cards',
            'Tabs below the image' => 'tabs',
            'Sidebar (like Boostrap Default)' => 'sidebar',
            'Disabled' => 'disabled',
        ]);

        $this->addCheckbox($builder, 'slick_enabled', 'Enabled', 'Enable the slick carousel below the main image on the picture page');
        $this->addChoice($builder, 'slick_lazyload', 'lazyLoad method', ['ondemand' => 'ondemand', 'progressive' => 'progressive']);
        $this->addCheckbox($builder, 'slick_infinite', 'Infinite looping', 'Endlessly scroll through album images');
        $this->addCheckbox($builder, 'slick_centered', 'Center mode', 'Display the currently selected image in the middle. Works best with infinite looping enabled.');

        $this->addCheckbox($builder, 'photoswipe', 'Enabled', "Enable PhotoSwipe fullscreen slideshow. Disable if you prefer to use Plugins like Fotorama or Phyxo's default slideshow.");
        $this->addCheckbox($builder, 'loop', 'Infinite looping', 'Endlessly scroll through album images');
        $this->addCheckbox($builder, 'photoswipe_metadata', 'Show basic EXIF metadata');

        $this->addCheckbox($builder, 'quicksearch_navbar', 'Quick search directly in the navigation bar');

        $this->addChoice($builder, 'tag_cloud_type', 'Tag cloud', ['Basic' => 'basic', 'HTML 5 canvas' => 'html5'], expanded: true);

        $this->addCheckbox($builder, 'social_enabled', 'Enabled');
        $this->addCheckbox($builder, 'social_twitter', 'Twitter');
        $this->addCheckbox($builder, 'social_facebook', 'Facebook');
        $this->addCheckbox($builder, 'social_pinterest', 'Pinterest');
        $this->addCheckbox($builder, 'social_vk', 'VK');
        $this->addCheckbox($builder, 'social_buttons', 'Use colored share buttons instead of icons');
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TreflezSettings::class,
            'translation_domain' => 'admin',
        ]);
    }

    /**
     * Without prefix, the fields keep the names used by the theme admin script.
     */
    #[Override]
    public function getBlockPrefix(): string
    {
        return '';
    }

    private function addCheckbox(FormBuilderInterface $builder, string $name, string $label, ?string $help = null): void
    {
        $builder->add($name, CheckboxType::class, ['label' => $label, 'help' => $help, 'required' => false]);
    }

    private function addText(FormBuilderInterface $builder, string $name, string $label, ?string $help = null): void
    {
        $builder->add($name, TextType::class, ['label' => $label, 'help' => $help, 'required' => false, 'empty_data' => '']);
    }

    /**
     * @param array<string, string> $choices
     */
    private function addChoice(FormBuilderInterface $builder, string $name, string $label, array $choices, ?string $help = null, bool $expanded = false): void
    {
        $builder->add($name, ChoiceType::class, ['label' => $label, 'help' => $help, 'choices' => $choices, 'expanded' => $expanded]);
    }
}
