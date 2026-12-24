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

namespace App\DataMapper;

use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\TagProposal;
use App\Entity\User;
use App\Enum\ImageSizeType;
use App\Enum\TagProposalAction;
use App\Enum\UserStatusType;
use App\Repository\TagProposalRepository;
use Phyxo\Image\DerivativeImage;
use Phyxo\Image\ImageStandardParams;
use Symfony\Component\Routing\RouterInterface;

class TagProposalMapper
{
    public function __construct(
        private readonly TagProposalRepository $tagProposalRepository,
        private readonly TagMapper $tagMapper,
        private readonly ImageStandardParams $imageStandardParams,
        private readonly RouterInterface $router,
    ) {
    }

    /**
     * Users only see their own proposals. Guests share one account: what one of them proposes must not be shown to the others.
     *
     * @return list<TagProposal>
     */
    public function findVisible(Image $image, User $user): array
    {
        if ($user->getUserInfos()->getStatus() === UserStatusType::GUEST) {
            return [];
        }

        return $this->tagProposalRepository->findByImageAndUser($image, $user);
    }

    public function proposeAddition(Image $image, Tag $tag, User $user): void
    {
        $this->propose(TagProposal::addition($image, $tag, $user), $user);
    }

    public function proposeNewTag(Image $image, string $name, User $user): void
    {
        $this->propose(TagProposal::additionOfNewTag($image, $name, $user), $user);
    }

    public function proposeDeletion(Image $image, Tag $tag, User $user): void
    {
        $this->propose(TagProposal::deletion($image, $tag, $user), $user);
    }

    private function propose(TagProposal $proposal, User $user): void
    {
        foreach ($this->tagProposalRepository->findByImageAndUser($proposal->getImage(), $user) as $existing) {
            if ($existing->getAction() === $proposal->getAction() && $existing->getTagName() === $proposal->getTagName()) {
                return;
            }
        }

        $this->tagProposalRepository->add($proposal);
    }

    /**
     * @param list<TagProposal> $proposals
     */
    public function withdraw(array $proposals): void
    {
        $this->tagProposalRepository->remove($proposals);
    }

    /**
     * @param int[] $ids
     */
    public function validate(array $ids): void
    {
        foreach ($this->tagProposalRepository->findBy(['id' => $ids], ['id' => 'ASC']) as $proposal) {
            $tagId = $proposal->getTag()?->getId() ?? $this->tagMapper->tagIdFromTagName($proposal->getTagName());
            $imageId = (int) $proposal->getImage()->getId();

            match ($proposal->getAction()) {
                TagProposalAction::ADD => $this->tagMapper->associateTags([$tagId], $imageId, $proposal->getProposedBy()),
                TagProposalAction::DELETE => $this->tagMapper->dissociateTags([$tagId], $imageId),
            };
        }

        $this->tagProposalRepository->deleteByIds($ids);
    }

    /**
     * @param int[] $ids
     */
    public function reject(array $ids): void
    {
        $this->tagProposalRepository->deleteByIds($ids);
    }

    /**
     * @return list<array{id: ?int, name: string, action: string, proposed_by: ?string, thumb_src: string, picture_url: string}>
     */
    public function getPending(): array
    {
        $params = $this->imageStandardParams->getByType(ImageSizeType::THUMB);

        $pending = [];
        foreach ($this->tagProposalRepository->findBy([], ['id' => 'DESC']) as $proposal) {
            $image = $proposal->getImage();
            $derivative = new DerivativeImage($image, $params);
            $pending[] = [
                'id' => $proposal->getId(),
                'name' => $proposal->getTagName(),
                'action' => $proposal->getAction()->value,
                'proposed_by' => $proposal->getProposedBy()?->getUsername(),
                'thumb_src' => $this->router->generate(
                    'admin_media',
                    ['path' => $image->getPathBasename(), 'derivative' => $derivative->getUrlType(), 'image_extension' => $image->getExtension()]
                ),
                'picture_url' => $this->router->generate('admin_photo', ['image_id' => $image->getId()]),
            ];
        }

        return $pending;
    }
}
