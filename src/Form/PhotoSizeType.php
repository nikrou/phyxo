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

use App\Form\Model\PhotoSizeModel;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\SubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PhotoSizeType extends AbstractType
{
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('enabled', CheckboxType::class, ['label' => $options['size_name'], 'required' => false, 'disabled' => $options['always_active']]);
        $builder->add('width', IntegerType::class, ['label' => $options['square'] ? 'Side' : 'Width']);

        if ($options['square']) {
            $builder->addEventListener(FormEvents::SUBMIT, static function (SubmitEvent $event): void {
                $size = $event->getData();
                assert($size instanceof PhotoSizeModel);
                $size->height = $size->width;
            });

            return;
        }

        $builder->add('height', IntegerType::class, ['label' => 'Height']);
        $builder->add('crop', CheckboxType::class, ['label' => 'Crop', 'required' => false]);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PhotoSizeModel::class,
            'translation_domain' => 'admin',
            'label' => false,
            'always_active' => false,
            'square' => false,
        ]);
        $resolver->setRequired('size_name');
        $resolver->setAllowedTypes('size_name', 'string');
        $resolver->setAllowedTypes('always_active', 'bool');
        $resolver->setAllowedTypes('square', 'bool');
    }
}
