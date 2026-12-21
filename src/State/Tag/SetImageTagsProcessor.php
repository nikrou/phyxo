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

namespace App\State\Tag;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ImageTags;
use App\ApiResource\Input\SetImageTagsInput;
use App\DataMapper\TagMapper;
use App\Entity\ImageTag;
use App\Entity\User;
use App\Repository\TagRepository;
use App\State\Image\VisibleImageFinder;
use App\State\Violation;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<SetImageTagsInput, ImageTags>
 */
final readonly class SetImageTagsProcessor implements ProcessorInterface
{
    public function __construct(
        private VisibleImageFinder $visibleImageFinder,
        private ImageTagsFactory $imageTagsFactory,
        private TagMapper $tagMapper,
        private TagRepository $tagRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ImageTags
    {
        [$image, $user] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);
        if (!$user instanceof User || (!$this->imageTagsFactory->canAdd($image) && !$this->imageTagsFactory->canDelete($image))) {
            throw new AccessDeniedException('You are not allowed to change the tags of this image.');
        }

        $tagIds = array_values(array_unique($data->tagIds));
        if (count($this->tagRepository->findBy(['id' => $tagIds])) !== count($tagIds)) {
            throw Violation::of('tagIds', 'Some of these tags do not exist.');
        }

        if ($data->newTags !== []) {
            if (!$this->imageTagsFactory->canCreate()) {
                throw Violation::of('newTags', 'Only existing tags can be added to an image.');
            }

            if (!$this->imageTagsFactory->canAdd($image)) {
                throw new AccessDeniedException('You are not allowed to add tags.');
            }

            foreach ($data->newTags as $name) {
                $tagIds[] = $this->tagMapper->tagIdFromTagName($name);
            }

            $tagIds = array_values(array_unique($tagIds));
        }

        $currentTagIds = [];
        foreach ($this->tagRepository->getTagsByImage((int) $image->getId()) as $tag) {
            $currentTagIds[] = (int) $tag->getId();
        }

        $removedTagIds = array_values(array_diff($currentTagIds, $tagIds));
        $addedTagIds = array_values(array_diff($tagIds, $currentTagIds));

        if ($removedTagIds !== []) {
            if (!$this->imageTagsFactory->canDelete($image)) {
                throw new AccessDeniedException('You are not allowed to delete tags.');
            }

            if ($this->imageTagsFactory->appliesDeletionsAtOnce()) {
                $this->tagMapper->dissociateTags($removedTagIds, (int) $image->getId());
            } else {
                $this->tagMapper->toBeValidatedTags($image, $removedTagIds, $user, ImageTag::STATUS_TO_DELETE);
            }
        }

        if ($addedTagIds !== []) {
            if (!$this->imageTagsFactory->canAdd($image)) {
                throw new AccessDeniedException('You are not allowed to add tags.');
            }

            if ($this->imageTagsFactory->publishesAdditionsAtOnce()) {
                $this->tagMapper->associateTags($addedTagIds, (int) $image->getId(), $user);
            } else {
                $this->tagMapper->toBeValidatedTags($image, $addedTagIds, $user, ImageTag::STATUS_TO_ADD);
            }
        }

        $this->entityManager->refresh($image);

        return $this->imageTagsFactory->create($image);
    }
}
