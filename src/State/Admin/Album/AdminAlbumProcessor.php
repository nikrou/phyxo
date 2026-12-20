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

namespace App\State\Admin\Album;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Admin\AdminAlbum;
use App\ApiResource\Input\Admin\CreateAlbumInput;
use App\ApiResource\Input\Admin\UpdateAlbumInput;
use App\DataMapper\AlbumMapper;
use App\DataMapper\UserMapper;
use App\Entity\Album;
use App\Entity\Image;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Repository\ImageRepository;
use App\Repository\UserCacheAlbumRepository;
use App\Repository\UserInfosRepository;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use LogicException;
use Override;
use Phyxo\Conf;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<CreateAlbumInput|UpdateAlbumInput, AdminAlbum>
 */
final readonly class AdminAlbumProcessor implements ProcessorInterface
{
    public function __construct(
        private AlbumMapper $albumMapper,
        private UserMapper $userMapper,
        private ImageRepository $imageRepository,
        private UserInfosRepository $userInfosRepository,
        private UserCacheAlbumRepository $userCacheAlbumRepository,
        private EntityManagerInterface $entityManager,
        private AdminAlbumFactory $adminAlbumFactory,
        private Security $security,
        private Conf $conf,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminAlbum
    {
        $album = $data instanceof CreateAlbumInput ? $this->create($data) : $this->update($data, $uriVariables['id'] ?? null);

        // albums may have been changed by bulk queries: read them again
        $this->entityManager->refresh($album);
        $this->adminAlbumFactory->reset();
        $this->userMapper->invalidateUserCache();

        return $this->adminAlbumFactory->create($album);
    }

    private function create(CreateAlbumInput $data): Album
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new LogicException('Only authenticated administrators can create albums.');
        }

        $parent = $data->parentId === null ? null : $this->findParent($data->parentId);

        $adminIds = [];
        foreach ($this->userInfosRepository->findBy(['status' => [UserStatusType::WEBMASTER, UserStatusType::ADMIN]]) as $userInfos) {
            $adminIds[] = (int) $userInfos->getUser()?->getId();
        }

        $options = array_filter([
            'status' => $data->status,
            'visible' => $data->visible,
            'commentable' => $data->commentable,
            'comment' => $data->description,
        ], static fn (mixed $value): bool => $value !== null);

        return $this->albumMapper->createAlbum(trim($data->name), (int) $user->getId(), $parent, $adminIds, $options);
    }

    private function update(UpdateAlbumInput $data, mixed $id): Album
    {
        $album = is_int($id) ? $this->albumMapper->getRepository()->find($id) : null;
        if (!$album instanceof Album) {
            throw new NotFoundHttpException('Album not found.');
        }

        $albumId = (int) $album->getId();

        // checked first, so that an invalid request changes nothing
        $newParent = null;
        if ($data->parentId !== null && $data->parentId !== 0) {
            $newParent = $this->findParent($data->parentId);
            if (in_array($albumId, $this->getPathIds($newParent), true)) {
                throw self::invalid('parentId', 'An album cannot be moved into itself or one of its sub-albums.');
            }
        }

        if ($data->representativeImageId !== null && $data->representativeImageId !== 0 && !$this->imageRepository->find($data->representativeImageId) instanceof Image) {
            throw self::invalid('representativeImageId', 'This image does not exist.');
        }

        if ($data->name !== null) {
            $album->setName(trim($data->name));
        }

        if ($data->description !== null) {
            $album->setComment($this->conf['allow_html_descriptions'] ? $data->description : strip_tags($data->description));
        }

        if ($data->commentable !== null) {
            $album->setCommentable($data->commentable);
        }

        if ($data->representativeImageId !== null) {
            $album->setRepresentativePictureId($data->representativeImageId === 0 ? null : $data->representativeImageId);
        }

        $this->albumMapper->getRepository()->addOrUpdateAlbum($album);

        if ($data->representativeImageId === 0) {
            $this->albumMapper->setRandomRepresentant([$albumId]);
        }

        if ($data->representativeImageId !== null) {
            $this->userCacheAlbumRepository->unsetUserRepresentativePictureForAlbum($albumId);
        }

        if ($data->parentId !== null && $data->parentId !== $album->getParent()?->getId() && !($data->parentId === 0 && $album->getParent() === null)) {
            try {
                $this->albumMapper->moveAlbums([$albumId], $newParent?->getId());
            } catch (Exception $e) {
                throw self::invalid('parentId', $e->getMessage());
            }
        }

        if ($data->status !== null) {
            $this->albumMapper->setAlbumsStatus([$albumId], $data->status);
        }

        if ($data->visible !== null) {
            $this->albumMapper->setAlbumsVisibility([$albumId], $data->visible);
        }

        return $album;
    }

    private function findParent(int $id): Album
    {
        $parent = $this->albumMapper->getRepository()->find($id);
        if (!$parent instanceof Album) {
            throw self::invalid('parentId', 'This album does not exist.');
        }

        return $parent;
    }

    /**
     * The album and its parents.
     *
     * @return list<int>
     */
    private function getPathIds(Album $album): array
    {
        return array_values(array_map(intval(...), array_filter(explode(',', (string) $album->getUppercats()), is_numeric(...))));
    }

    private static function invalid(string $property, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, $property, null)]));
    }
}
