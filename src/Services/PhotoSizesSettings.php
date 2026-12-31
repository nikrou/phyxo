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

use App\Enum\ConfEnum;
use App\Enum\ImageSizeType;
use App\Form\Model\PhotoSizeModel;
use App\Form\Model\SizesConfigurationModel;
use Phyxo\Conf;
use Phyxo\Image\DerivativeParams;
use Phyxo\Image\ImageStandardParams;
use Phyxo\Image\SizingParams;

class PhotoSizesSettings
{
    private const string DISABLED_SIZES_PARAM = 'disabled_derivatives';

    public function __construct(
        private readonly Conf $conf,
        private readonly ImageStandardParams $imageStandardParams,
        private readonly DerivativeService $derivativeService,
    ) {
    }

    public function isAlwaysActive(ImageSizeType $size): bool
    {
        return in_array($size, [ImageSizeType::SQUARE, ImageSizeType::THUMB], true) || $size->value === $this->conf['derivative_default_size'];
    }

    /**
     * @return array<string, int>
     */
    public function getCustomSizes(): array
    {
        return $this->imageStandardParams->getCustoms();
    }

    public function load(): SizesConfigurationModel
    {
        $model = new SizesConfigurationModel();
        $model->original_resize = $this->conf['original_resize'];
        $model->original_resize_maxwidth = (int) $this->conf['original_resize_maxwidth'];
        $model->original_resize_maxheight = (int) $this->conf['original_resize_maxheight'];
        $model->original_resize_quality = (int) $this->conf['original_resize_quality'];
        $model->quality = $this->imageStandardParams->getQuality();

        $enabled = $this->imageStandardParams->getDefinedTypeMap();
        $known = $enabled + $this->getDisabledSizes() + $this->imageStandardParams->getDefaultSizes();
        foreach (ImageSizeType::getAllTypes() as $type) {
            $sizing = $known[$type->value]->getSizing();
            $size = new PhotoSizeModel();
            $size->enabled = isset($enabled[$type->value]) || $this->isAlwaysActive($type);
            [$size->width, $size->height] = $sizing->getIdealSize();
            $size->crop = $sizing->getMaxCrop() > 0;
            $model->sizes[$type->value] = $size;
        }

        return $model;
    }

    public function save(SizesConfigurationModel $model): void
    {
        $this->conf->addOrUpdateParam('original_resize', $model->original_resize, ConfEnum::BOOLEAN);
        $this->conf->addOrUpdateParam('original_resize_maxwidth', $model->original_resize_maxwidth, ConfEnum::INTEGER);
        $this->conf->addOrUpdateParam('original_resize_maxheight', $model->original_resize_maxheight, ConfEnum::INTEGER);
        $this->conf->addOrUpdateParam('original_resize_quality', $model->original_resize_quality, ConfEnum::INTEGER);

        $previous = $this->imageStandardParams->getDefinedTypeMap();
        $previouslyDisabled = $this->getDisabledSizes();
        $enabled = [];
        $disabled = $previouslyDisabled;
        $changedSizes = [];
        foreach (ImageSizeType::getAllTypes() as $type) {
            $name = $type->value;
            if ($model->sizes[$name]->enabled) {
                $enabled[$name] = $this->buildParams($model->sizes[$name], $previous[$name] ?? null);
                unset($disabled[$name]);
            } elseif (isset($previous[$name])) {
                $disabled[$name] = $previous[$name];
            }

            if (isset($previous[$name]) && $previous[$name] !== ($enabled[$name] ?? null)) {
                $changedSizes[] = $type;
            }
        }

        foreach ($model->deleted_custom_sizes as $name) {
            $this->imageStandardParams->unsetCustom($name);
            $changedSizes[] = $name;
        }

        $this->imageStandardParams->setQuality((int) $model->quality);
        $this->imageStandardParams->setAndSave($enabled);
        if (array_keys($disabled) !== array_keys($previouslyDisabled)) {
            $this->conf->addOrUpdateParam(self::DISABLED_SIZES_PARAM, $disabled, ConfEnum::BASE64);
        }

        if ($changedSizes !== []) {
            $this->derivativeService->clearCache($changedSizes, ImageSizeType::getAllTypes());
        }
    }

    public function restoreDefaultSizes(): void
    {
        $this->imageStandardParams->setAndSave($this->imageStandardParams->getDefaultSizes());
        unset($this->conf[self::DISABLED_SIZES_PARAM]);
        $this->derivativeService->clearCache(ImageSizeType::getAllTypes(), ImageSizeType::getAllTypes());
    }

    private function buildParams(PhotoSizeModel $size, ?DerivativeParams $previous): DerivativeParams
    {
        $dimensions = [(int) $size->width, (int) $size->height];
        $sizing = $size->crop ? new SizingParams($dimensions, 1, $dimensions) : new SizingParams($dimensions);
        if ($previous instanceof DerivativeParams && $this->isSameSizing($previous->getSizing(), $sizing)) {
            return $previous;
        }

        $params = new DerivativeParams($sizing);
        $params->last_mod_time = time();

        return $params;
    }

    private function isSameSizing(SizingParams $a, SizingParams $b): bool
    {
        return $a->getIdealSize() === $b->getIdealSize()
            && $a->getMaxCrop() === $b->getMaxCrop()
            && ($a->getMaxCrop() === 0.0 || $a->getMinSize() === $b->getMinSize());
    }

    /**
     * @return array<string, DerivativeParams>
     */
    private function getDisabledSizes(): array
    {
        return empty($this->conf[self::DISABLED_SIZES_PARAM]) ? [] : $this->conf[self::DISABLED_SIZES_PARAM];
    }
}
