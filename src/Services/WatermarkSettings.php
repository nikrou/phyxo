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

use App\Enum\ImageSizeType;
use App\Enum\WatermarkPosition;
use App\Form\Model\WatermarkConfigurationModel;
use Phyxo\Image\ImageStandardParams;
use Phyxo\Image\WatermarkParams;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class WatermarkSettings
{
    public function __construct(
        private readonly ImageStandardParams $imageStandardParams,
        private readonly WatermarkFiles $watermarkFiles,
        private readonly DerivativeService $derivativeService,
    ) {
    }

    public function load(): WatermarkConfigurationModel
    {
        $watermark = $this->imageStandardParams->getWatermark();
        $model = new WatermarkConfigurationModel();
        $model->file = $this->watermarkFiles->getPath($watermark->getFile()) === null ? null : $watermark->getFile();
        $model->position = WatermarkPosition::fromCoordinates($watermark->getXpos(), $watermark->getYpos());
        $model->xpos = $watermark->getXpos();
        $model->ypos = $watermark->getYpos();
        $model->xrepeat = $watermark->getXrepeat();
        $model->opacity = $watermark->getOpacity();
        [$model->min_width, $model->min_height] = $watermark->getMinSize();

        return $model;
    }

    public function save(WatermarkConfigurationModel $model): void
    {
        $file = $model->new_file instanceof UploadedFile ? $this->watermarkFiles->store($model->new_file) : (string) $model->file;
        [$xpos, $ypos] = $model->position?->getCoordinates() ?? [(int) $model->xpos, (int) $model->ypos];
        $watermark = new WatermarkParams()
            ->setFile($file)
            ->setXpos($xpos)
            ->setYpos($ypos)
            ->setXrepeat((int) $model->xrepeat)
            ->setOpacity((int) $model->opacity)
            ->setMinSize([(int) $model->min_width, (int) $model->min_height]);

        // a new file can replace a file with the same name
        $changed = $model->new_file instanceof UploadedFile || $watermark != $this->imageStandardParams->getWatermark();
        $this->imageStandardParams->setWatermark($watermark);

        $changedSizes = [];
        foreach ($this->imageStandardParams->getDefinedTypeMap() as $name => $params) {
            $wasMarked = $params->use_watermark;
            $this->imageStandardParams->applyWatermark($params);
            if ($changed && ($wasMarked || $params->use_watermark)) {
                $params->last_mod_time = time();
                $changedSizes[] = ImageSizeType::from($name);
            }
        }

        $this->imageStandardParams->save();

        if ($changed) {
            $this->derivativeService->clearCache([...$changedSizes, ImageSizeType::CUSTOM], ImageSizeType::getAllTypes());
        }
    }
}
