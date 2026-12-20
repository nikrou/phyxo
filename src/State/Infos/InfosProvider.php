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

namespace App\State\Infos;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Infos;
use App\Entity\Album;
use App\Entity\Comment;
use App\Entity\Group;
use App\Entity\Image;
use App\Entity\ImageAlbum;
use App\Entity\ImageTag;
use App\Entity\Tag;
use App\Entity\User;
use App\Repository\ImageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Override;

/**
 * @implements ProviderInterface<Infos>
 */
final readonly class InfosProvider implements ProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ImageRepository $imageRepository,
        private string $phyxoVersion,
    ) {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Infos
    {
        $nbImages = $this->count(Image::class);

        return new Infos(
            $this->phyxoVersion,
            $nbImages,
            $this->count(Album::class),
            $this->count(ImageAlbum::class),
            $this->count(Tag::class),
            $this->count(ImageTag::class),
            $this->count(User::class),
            $this->count(Group::class),
            $this->count(Comment::class),
            $this->count(Comment::class, ['validated' => false]),
            $this->imageRepository->findFirstDate(),
        );
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $criteria
     */
    private function count(string $class, array $criteria = []): int
    {
        return $this->entityManager->getRepository($class)->count($criteria);
    }
}
