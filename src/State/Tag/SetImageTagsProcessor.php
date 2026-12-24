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
use App\DataMapper\TagProposalMapper;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\TagProposal;
use App\Entity\User;
use App\Enum\TagProposalAction;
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
        private TagProposalMapper $tagProposalMapper,
        private TagRepository $tagRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ImageTags
    {
        [$image, $user] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);
        if (!$this->imageTagsFactory->canAdd($image) && !$this->imageTagsFactory->canDelete($image)) {
            throw new AccessDeniedException('You are not allowed to change the tags of this image.');
        }

        $wantedTags = $this->findTags($data->tagIds);
        if (count($wantedTags) !== count(array_unique($data->tagIds))) {
            throw Violation::of('tagIds', 'Some of these tags do not exist.');
        }

        $wantedNames = [];
        foreach ($data->newTags as $name) {
            $name = trim($name);
            $tag = $this->tagMapper->findTagByName($name);
            if ($tag instanceof Tag) {
                $wantedTags[(int) $tag->getId()] = $tag;
            } else {
                $wantedNames[] = $name;
            }
        }

        $wantedNames = array_values(array_unique($wantedNames));

        $currentTags = [];
        foreach ($this->tagRepository->getTagsByImage((int) $image->getId()) as $tag) {
            $currentTags[(int) $tag->getId()] = $tag;
        }

        $proposals = $this->tagProposalMapper->findVisible($image, $user);
        $pendingAdditions = $this->ofExistingTags($proposals, TagProposalAction::ADD);
        $pendingDeletions = $this->ofExistingTags($proposals, TagProposalAction::DELETE);
        $pendingNames = array_map(
            static fn (TagProposal $proposal): string => $proposal->getTagName(),
            array_filter($proposals, static fn (TagProposal $proposal): bool => !$proposal->getTag() instanceof Tag)
        );

        $addedTags = array_diff_key($wantedTags, $currentTags, $pendingAdditions);
        $removedTags = array_diff_key($currentTags, $wantedTags, $pendingDeletions);
        $newNames = array_values(array_diff($wantedNames, $pendingNames));

        if ($newNames !== [] && !$this->imageTagsFactory->canCreate()) {
            throw Violation::of('newTags', 'Only existing tags can be added to an image.');
        }

        if (($newNames !== [] || $addedTags !== []) && !$this->imageTagsFactory->canAdd($image)) {
            throw new AccessDeniedException('You are not allowed to add tags.');
        }

        if ($removedTags !== [] && !$this->imageTagsFactory->canDelete($image)) {
            throw new AccessDeniedException('You are not allowed to delete tags.');
        }

        $this->tagProposalMapper->withdraw(array_values(array_filter($proposals, static fn (TagProposal $proposal): bool => match (true) {
            !$proposal->getTag() instanceof Tag => !in_array($proposal->getTagName(), $wantedNames, true),
            $proposal->getAction() === TagProposalAction::ADD => !isset($wantedTags[(int) $proposal->getTag()->getId()]),
            default => isset($wantedTags[(int) $proposal->getTag()->getId()]),
        })));
        $this->remove($removedTags, $image, $user);
        $this->add($addedTags, $newNames, $image, $user);

        $this->entityManager->refresh($image);

        return $this->imageTagsFactory->create($image, $user);
    }

    /**
     * @param array<int, Tag> $tags
     */
    private function remove(array $tags, Image $image, User $user): void
    {
        if (!$this->imageTagsFactory->moderatesDeletions()) {
            $this->tagMapper->dissociateTags(array_keys($tags), (int) $image->getId());

            return;
        }

        foreach ($tags as $tag) {
            $this->tagProposalMapper->proposeDeletion($image, $tag, $user);
        }
    }

    /**
     * @param array<int, Tag> $tags
     * @param list<string>    $newNames
     */
    private function add(array $tags, array $newNames, Image $image, User $user): void
    {
        if (!$this->imageTagsFactory->moderatesAdditions()) {
            $newTagIds = array_map($this->tagMapper->tagIdFromTagName(...), $newNames);
            $this->tagMapper->associateTags([...array_keys($tags), ...$newTagIds], (int) $image->getId(), $user);

            return;
        }

        foreach ($tags as $tag) {
            $this->tagProposalMapper->proposeAddition($image, $tag, $user);
        }

        foreach ($newNames as $name) {
            $this->tagProposalMapper->proposeNewTag($image, $name, $user);
        }
    }

    /**
     * @param array<int> $ids
     *
     * @return array<int, Tag>
     */
    private function findTags(array $ids): array
    {
        $tags = [];
        foreach ($this->tagRepository->findBy(['id' => $ids]) as $tag) {
            $tags[(int) $tag->getId()] = $tag;
        }

        return $tags;
    }

    /**
     * @param list<TagProposal> $proposals
     *
     * @return array<int, TagProposal>
     */
    private function ofExistingTags(array $proposals, TagProposalAction $action): array
    {
        $byTagId = [];
        foreach ($proposals as $proposal) {
            if ($proposal->getAction() === $action && $proposal->getTag() instanceof Tag) {
                $byTagId[(int) $proposal->getTag()->getId()] = $proposal;
            }
        }

        return $byTagId;
    }
}
