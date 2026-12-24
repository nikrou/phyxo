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

use App\ApiResource\ImageTagItem;
use App\ApiResource\ImageTags;
use App\DataMapper\TagProposalMapper;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\TagPermissionEnum;
use App\Enum\TagProposalAction;
use App\Security\TagVoter;
use Phyxo\Conf;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class ImageTagsFactory
{
    public function __construct(
        private Security $security,
        private Conf $conf,
        private TagProposalMapper $tagProposalMapper,
    ) {
    }

    public function create(Image $image, User $user): ImageTags
    {
        $pendingDeletions = [];
        $tags = [];
        foreach ($this->tagProposalMapper->findVisible($image, $user) as $proposal) {
            $tagId = $proposal->getTag()?->getId();
            if ($proposal->getAction() === TagProposalAction::DELETE) {
                $pendingDeletions[(int) $tagId] = true;
            } else {
                $tags[] = new ImageTagItem($tagId, $proposal->getTagName(), 'add');
            }
        }

        foreach ($image->getImageTags() as $imageTag) {
            $tag = $imageTag->getTag();
            if ($tag instanceof Tag) {
                $tagId = (int) $tag->getId();
                $tags[] = new ImageTagItem($tagId, (string) $tag->getName(), isset($pendingDeletions[$tagId]) ? 'delete' : null);
            }
        }

        usort($tags, static fn (ImageTagItem $a, ImageTagItem $b): int => strnatcasecmp($a->name, $b->name));

        return new ImageTags((int) $image->getId(), $tags, $this->canAdd($image), $this->canDelete($image), $this->canAdd($image) && $this->canCreate());
    }

    public function canAdd(Image $image): bool
    {
        return $this->security->isGranted(TagVoter::ADD, $image);
    }

    public function canDelete(Image $image): bool
    {
        return $this->security->isGranted(TagVoter::DELETE, $image);
    }

    public function canCreate(): bool
    {
        return empty($this->conf[TagPermissionEnum::ADD_EXISTING_ONLY->value]);
    }

    public function moderatesAdditions(): bool
    {
        return !empty($this->conf[TagPermissionEnum::MODERATE_ADDED->value]);
    }

    public function moderatesDeletions(): bool
    {
        return !empty($this->conf[TagPermissionEnum::MODERATE_DELETED->value]);
    }
}
