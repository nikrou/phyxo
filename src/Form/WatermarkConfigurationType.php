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

namespace App\Form;

use App\Enum\WatermarkPosition;
use App\Form\Model\WatermarkConfigurationModel;
use App\Services\WatermarkFiles;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

class WatermarkConfigurationType extends AbstractType
{
    use CollapsibleSettingsTrait;

    private const array COORDINATES = ['xpos', 'ypos'];
    private const int MAX_DIMENSION = 9999;
    // the whole image is loaded in memory each time a photo is marked
    private const int MAX_FILE_DIMENSION = 4000;

    public function __construct(private readonly WatermarkFiles $watermarkFiles, private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $integer = static fn (string $label, int $min, int $max, array $options = []): array => [
            'label' => $label,
            'constraints' => [new NotBlank(), new Range(min: $min, max: $max)],
            ...$options,
        ];

        $builder->add('image', FormGroupType::class, [
            'title' => 'Image',
            'help' => 'Drawn on the photos displayed in the gallery. The original photos are not marked, and their download stays without a watermark.',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('file', ChoiceType::class, [
                    'label' => 'Watermark',
                    'required' => false,
                    'placeholder' => 'No watermark',
                    'choices' => array_keys($this->watermarkFiles->getPathsByName()),
                    'choice_label' => static fn (string $name): string => basename($name),
                    'choice_attr' => fn (string $name): array => ['data-preview' => $this->urlGenerator->generate('admin_configuration_watermark_image', ['file' => $name])],
                    'choice_translation_domain' => false,
                ]);
                $builder->add('new_file', FileType::class, [
                    'label' => 'Add an image (PNG)',
                    'required' => false,
                    'attr' => ['accept' => 'image/png'],
                    'constraints' => [new Image(mimeTypes: ['image/png'], minWidth: 1, maxWidth: self::MAX_FILE_DIMENSION, maxHeight: self::MAX_FILE_DIMENSION)],
                ]);
            },
        ]);

        $builder->add('placement', FormGroupType::class, [
            'title' => 'Position',
            'fields' => static function (FormBuilderInterface $builder) use ($integer): void {
                $builder->add('position', EnumType::class, [
                    'class' => WatermarkPosition::class,
                    'label' => 'Position on the photo',
                    'choice_label' => static fn (WatermarkPosition $position): string => $position->getLabel(),
                    'constraints' => [new NotBlank()],
                ]);
                $builder->add('xpos', IntegerType::class, $integer('From the left, in percent', 0, 100));
                $builder->add('ypos', IntegerType::class, $integer('From the top, in percent', 0, 100));
                $builder->add('xrepeat', IntegerType::class, $integer('Copies on each side', 0, 100, ['help' => 'The watermark is repeated on the same line, as long as there is room for it.']));
                $builder->add('opacity', IntegerType::class, $integer('Opacity, in percent', 1, 100));
            },
        ]);

        $builder->add('marked_sizes', FormGroupType::class, [
            'title' => 'Marked photos',
            'help' => 'A photo is marked when it is displayed with at least this width or this height.',
            'fields' => static function (FormBuilderInterface $builder) use ($integer): void {
                $builder->add('min_width', IntegerType::class, $integer('Minimum width, in pixels', 0, self::MAX_DIMENSION));
                $builder->add('min_height', IntegerType::class, $integer('Minimum height, in pixels', 0, self::MAX_DIMENSION));
            },
        ]);
    }

    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $placement = $form['placement'];
        $shown = $placement['position']->getData() === WatermarkPosition::CUSTOM;
        foreach (self::COORDINATES as $field) {
            // a field with an error must not be hidden, whatever the position is
            $shown = $shown || ($form->isSubmitted() && !$placement[$field]->isValid());
        }

        foreach (self::COORDINATES as $field) {
            $this->collapse($view['placement'][$field], $shown);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => WatermarkConfigurationModel::class,
            'translation_domain' => 'admin',
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }
}
