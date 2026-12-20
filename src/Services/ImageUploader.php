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

use App\DataMapper\AlbumMapper;
use App\DataMapper\ImageMapper;
use App\DataMapper\TagMapper;
use App\DataMapper\UserMapper;
use App\Entity\Image;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Exception\InvalidUploadException;
use App\ImageLibraryGuesser;
use DateTime;
use Phyxo\Conf;
use Phyxo\Functions\Utils;
use Phyxo\Image\ImageOptimizer;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Files are stored in upload/YYYY/MM/DD/.
 */
class ImageUploader
{
    private const array IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];

    public function __construct(
        private readonly Conf $conf,
        private readonly ImageMapper $imageMapper,
        private readonly AlbumMapper $albumMapper,
        private readonly TagMapper $tagMapper,
        private readonly UserMapper $userMapper,
        private readonly ImageLibraryGuesser $imageLibraryGuesser,
        private readonly string $uploadDir,
    ) {
    }

    /**
     * From the content for pictures, from the original name for other files when the gallery accepts them.
     *
     * @throws InvalidUploadException
     */
    public function getStorageExtension(string $sourcePath, string $originalFilename): string
    {
        $infos = @getimagesize($sourcePath);
        if (is_array($infos) && isset(self::IMAGE_TYPES[$infos[2]])) {
            return self::IMAGE_TYPES[$infos[2]];
        }

        $extension = strtolower(Utils::getExtension($originalFilename));
        $allowed = $this->conf['file_ext'];
        if ($this->conf['upload_form_all_types'] && $extension !== '' && is_array($allowed) && in_array($extension, array_map(strtolower(...), array_filter($allowed, is_string(...))), true)) {
            return $extension;
        }

        throw new InvalidUploadException('Forbidden file type.');
    }

    /**
     * $albumIds only apply to a new image; $image is an existing image whose file is replaced.
     *
     * @param list<int> $albumIds
     *
     * @throws InvalidUploadException
     */
    public function add(
        string $sourcePath,
        string $originalFilename,
        User $addedBy,
        array $albumIds = [],
        ?UserPrivacyLevelType $level = null,
        ?Image $image = null,
        ?string $md5sum = null,
    ): Image {
        $extension = $this->getStorageExtension($sourcePath, $originalFilename);
        $md5sum ??= (string) md5_file($sourcePath);
        $now = new DateTime();
        $fs = new Filesystem();

        if ($image instanceof Image) {
            $filePath = dirname($this->uploadDir) . '/' . ltrim((string) preg_replace('#^\./#', '', (string) $image->getPath()), '/');
            // physical files of the previous version (original and derivatives)
            $this->imageMapper->deleteElementFiles([(int) $image->getId()]);
        } else {
            $directory = sprintf('%s/%s', $this->uploadDir, $now->format('Y/m/d'));
            $filePath = sprintf('%s/%s-%s.%s', $directory, $now->format('YmdHis'), substr($md5sum, 0, 8), $extension);
            $fs->mkdir($directory);
        }

        if (is_uploaded_file($sourcePath)) {
            move_uploaded_file($sourcePath, $filePath);
        } else {
            $fs->rename($sourcePath, $filePath, true);
        }

        $fs->chmod($filePath, 0644);

        $rotation = 0;
        if (in_array($extension, self::IMAGE_TYPES, true)) {
            $imageOptimizer = new ImageOptimizer($filePath, $this->imageLibraryGuesser->getLibrary());
            if ($this->conf['original_resize']) {
                $imageOptimizer->mainResize(
                    $filePath,
                    $this->getInt('original_resize_maxwidth'),
                    $this->getInt('original_resize_maxheight'),
                    $this->getInt('original_resize_quality'),
                    (bool) $this->conf['upload_form_automatic_rotation'],
                    false
                );
            }

            // the rotation angle is needed to compute the size of derivatives
            $rotation = $imageOptimizer->getRotationCode();
        }

        $infos = @getimagesize($filePath);
        $file = $originalFilename !== '' ? basename(str_replace('\\', '/', $originalFilename)) : basename($filePath);

        if (!$image instanceof Image) {
            $image = new Image();
            $image->setName(Utils::getNameFromFile($file));
            $image->setDateAvailable($now);
            $image->setPath('./' . basename($this->uploadDir) . substr($filePath, strlen($this->uploadDir)));
        }

        $image->setFile($file);
        $image->setFilesize((int) floor((int) filesize($filePath) / 1024));
        if (is_array($infos)) {
            $image->setWidth($infos[0]);
            $image->setHeight($infos[1]);
        }

        $image->setMd5sum($md5sum);
        $image->setAddedBy((int) $addedBy->getId());
        $image->setRotation($rotation);
        if ($level instanceof UserPrivacyLevelType) {
            $image->setLevel($level);
        }

        $imageId = $this->imageMapper->getRepository()->addOrUpdateImage($image);

        if ($albumIds !== []) {
            $this->albumMapper->associateImagesToAlbums([$imageId], $albumIds);
        }

        $this->tagMapper->sync_metadata([$imageId], $addedBy);
        $this->userMapper->invalidateUserCache();

        return $image;
    }

    private function getInt(string $param): int
    {
        return is_numeric($this->conf[$param]) ? (int) $this->conf[$param] : 0;
    }
}
