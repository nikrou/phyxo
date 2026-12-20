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

namespace App\State\Admin\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Admin\AdminImage;
use App\ApiResource\Input\Admin\UpdateImageInput;
use App\DataMapper\AlbumMapper;
use App\DataMapper\TagMapper;
use App\DataMapper\UserMapper;
use App\Entity\Image;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Repository\ImageAlbumRepository;
use App\Repository\ImageRepository;
use App\Repository\TagRepository;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Override;
use Phyxo\Conf;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<UpdateImageInput, AdminImage>
 */
final readonly class UpdateAdminImageProcessor implements ProcessorInterface
{
    public function __construct(
        private ImageRepository $imageRepository,
        private ImageAlbumRepository $imageAlbumRepository,
        private TagRepository $tagRepository,
        private AlbumMapper $albumMapper,
        private TagMapper $tagMapper,
        private UserMapper $userMapper,
        private EntityManagerInterface $entityManager,
        private AdminImageFactory $adminImageFactory,
        private Security $security,
        private Conf $conf,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminImage
    {
        $id = $uriVariables['id'] ?? null;
        $image = is_int($id) ? $this->imageRepository->find($id) : null;
        if (!$image instanceof Image) {
            throw new NotFoundHttpException('Image not found.');
        }

        $imageId = (int) $image->getId();

        // checked first, so that an invalid request changes nothing
        $albumIds = $data->albumIds === null ? null : array_values(array_unique($data->albumIds));
        if ($albumIds !== null && count($this->albumMapper->getRepository()->findBy(['id' => $albumIds])) !== count($albumIds)) {
            throw self::invalid('albumIds', 'Some of these albums do not exist.');
        }

        $tagIds = $data->tagIds === null ? null : array_values(array_unique($data->tagIds));
        if ($tagIds !== null && count($this->tagRepository->findBy(['id' => $tagIds])) !== count($tagIds)) {
            throw self::invalid('tagIds', 'Some of these tags do not exist.');
        }

        if ($data->name !== null) {
            $image->setName(trim($data->name));
        }

        if ($data->description !== null) {
            $image->setComment($this->conf['allow_html_descriptions'] ? $data->description : strip_tags($data->description));
        }

        if ($data->author !== null) {
            $image->setAuthor($data->author);
        }

        if ($data->dateCreation !== null) {
            $image->setDateCreation(DateTime::createFromImmutable($data->dateCreation));
        }

        if ($data->level !== null) {
            $image->setLevel(UserPrivacyLevelType::from($data->level));
        }

        $this->imageRepository->addOrUpdateImage($image);

        if ($albumIds !== null) {
            $currentAlbumIds = $this->imageAlbumRepository->findAllowedAlbumIdsByImages([$imageId], [])[$imageId] ?? [];
            $removed = array_values(array_diff($currentAlbumIds, $albumIds));
            $added = array_values(array_diff($albumIds, $currentAlbumIds));

            if ($removed !== []) {
                $this->imageAlbumRepository->deleteByAlbum($removed, [$imageId]);
            }

            if ($added !== []) {
                $this->albumMapper->associateImagesToAlbums([$imageId], $added);
            }

            if ($removed !== []) {
                $this->albumMapper->updateAlbums($removed);
            }
        }

        if ($tagIds !== null) {
            $user = $this->security->getUser();
            if (!$user instanceof User) {
                throw new LogicException('Only authenticated administrators can change tags.');
            }

            $this->tagMapper->setTags($tagIds, $imageId, $user);
        }

        // albums, level or tags change what users can see
        $this->userMapper->invalidateUserCache();
        $this->entityManager->refresh($image);

        return $this->adminImageFactory->create($image);
    }

    private static function invalid(string $property, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, $property, null)]));
    }
}
