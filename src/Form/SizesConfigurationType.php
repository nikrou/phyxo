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

use App\Enum\ImageSizeType;
use App\Form\Model\SizesConfigurationModel;
use App\Services\PhotoSizesSettings;
use IntlDateFormatter;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Sequentially;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SizesConfigurationType extends AbstractType
{
    use CollapsibleSettingsTrait;

    private const string ORIGINALS_CLASS = 'originals-setting';
    private const array ORIGINALS_LIMITS = ['original_resize_maxwidth', 'original_resize_maxheight', 'original_resize_quality'];
    private const int MAX_DIMENSION = 9999;

    public function __construct(private readonly PhotoSizesSettings $photoSizesSettings, private readonly TranslatorInterface $translator)
    {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('originals', FormGroupType::class, [
            'title' => 'Original photos',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('original_resize', CheckboxType::class, [
                    'label' => 'Reduce the original photos when they are added',
                    'required' => false,
                    'help' => 'The photo is saved only in its reduced size.',
                    'attr' => $this->toggle('.' . self::ORIGINALS_CLASS),
                ]);
                $limit = static fn (string $label, int $min, int $max): array => [
                    'label' => $label,
                    'row_attr' => ['class' => self::ORIGINALS_CLASS],
                    'constraints' => [new NotBlank(), new Range(min: $min, max: $max)],
                ];
                $builder->add('original_resize_maxwidth', IntegerType::class, $limit('Maximum width, in pixels', 500, 20000));
                $builder->add('original_resize_maxheight', IntegerType::class, $limit('Maximum height, in pixels', 300, 20000));
                $builder->add('original_resize_quality', IntegerType::class, $limit('Image quality, in percent', 50, 98));
            },
        ]);

        $builder->add('photo_sizes', FormGroupType::class, [
            'title' => 'Displayed sizes',
            'help' => 'Dimensions in pixels, each size larger than the previous one. A photo fits inside them, or is cropped to fill them. The square, the thumbnail and the default size of the photo page are always active.',
            'fields' => function (FormBuilderInterface $builder): void {
                foreach (ImageSizeType::getAllTypes() as $size) {
                    $builder->add($size->value, PhotoSizeType::class, [
                        'property_path' => sprintf('sizes[%s]', $size->value),
                        'size_name' => $size->value,
                        'always_active' => $this->photoSizesSettings->isAlwaysActive($size),
                        'square' => $size === ImageSizeType::SQUARE,
                    ]);
                }
            },
        ]);

        $builder->add('image_quality', FormGroupType::class, [
            'title' => 'Quality',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('quality', IntegerType::class, [
                    'label' => 'Image quality, in percent',
                    'help' => 'The images already created keep their quality.',
                    'constraints' => [new NotBlank(), new Range(min: 50, max: 98)],
                ]);
            },
        ]);

        $customSizes = $this->photoSizesSettings->getCustomSizes();
        if ($customSizes !== []) {
            $builder->add('custom_sizes', FormGroupType::class, [
                'title' => 'Custom sizes',
                'help' => 'Created by the themes and the plugins. Check the sizes to delete, with their images: a size still in use is created again.',
                'fields' => function (FormBuilderInterface $builder) use ($customSizes): void {
                    $builder->add('deleted_custom_sizes', ChoiceType::class, [
                        'label' => false,
                        'required' => false,
                        'multiple' => true,
                        'expanded' => true,
                        'choices' => array_keys($customSizes),
                        'choice_label' => fn (string $name): string => sprintf('%s (%s)', $name, $this->lastUse($customSizes[$name])),
                        'choice_translation_domain' => false,
                    ]);
                },
            ]);
        }
    }

    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $resize = $view['originals']['original_resize'];
        $shown = $resize->vars['checked'];
        if ($form->isSubmitted() && !$form['originals']->isValid()) {
            // a field with an error must not be hidden, whatever the checkbox says
            $shown = true;
            unset($resize->vars['attr']['data-bs-toggle']);
        }

        foreach (self::ORIGINALS_LIMITS as $field) {
            $this->collapse($view['originals'][$field], $shown);
        }
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SizesConfigurationModel::class,
            'translation_domain' => 'admin',
            'constraints' => [new Callback(self::validateSizes(...))],
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }

    private static function validateSizes(SizesConfigurationModel $model, ExecutionContextInterface $context): void
    {
        $previousWidth = 0;
        $previousHeight = 0;
        foreach (ImageSizeType::getAllTypes() as $type) {
            $size = $model->sizes[$type->value];
            if (!$size->enabled) {
                continue;
            }

            $minWidth = $previousWidth;
            $minHeight = $previousHeight;
            if ($type === ImageSizeType::THUMB) {
                // only the longest side of a thumbnail must be larger than the square
                $minWidth = $size->height > $previousWidth ? 0 : $previousWidth;
                $minHeight = 0;
            }

            $validator = $context->getValidator()->inContext($context);
            $validator->atPath(sprintf('sizes[%s].width', $type->value))->validate($size->width, self::dimensionAbove($minWidth));
            if ($type !== ImageSizeType::SQUARE) {
                $validator->atPath(sprintf('sizes[%s].height', $type->value))->validate($size->height, self::dimensionAbove($minHeight));
            }

            $previousWidth = max($previousWidth, (int) $size->width);
            $previousHeight = max($previousHeight, (int) $size->height);
        }
    }

    private static function dimensionAbove(int $min): Constraint
    {
        return new Sequentially([new NotBlank(), new GreaterThan($min), new LessThanOrEqual(self::MAX_DIMENSION)]);
    }

    private function lastUse(int $time): string
    {
        $date = $time > time() - 86400
            ? $this->translator->trans('today', [], 'admin')
            : new IntlDateFormatter($this->translator->getLocale(), IntlDateFormatter::LONG, IntlDateFormatter::NONE)->format($time);

        return $this->translator->trans('last used: {date}', ['date' => $date], 'admin');
    }
}
