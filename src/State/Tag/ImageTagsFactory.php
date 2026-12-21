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
use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\Tag;
use App\Security\TagVoter;
use Phyxo\Conf;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class ImageTagsFactory
{
    public function __construct(
        private Security $security,
        private Conf $conf,
    ) {
    }

    public function create(Image $image): ImageTags
    {
        $tags = [];
        foreach ($image->getImageTags() as $imageTag) {
            $tag = $imageTag->getTag();
            if (!$tag instanceof Tag) {
                continue;
            }

            $pending = null;
            if ($imageTag->isValidated() === false) {
                $pending = $imageTag->getStatus() === ImageTag::STATUS_TO_DELETE ? 'delete' : 'add';
            }

            $tags[] = new ImageTagItem((int) $tag->getId(), (string) $tag->getName(), $pending);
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
        return empty($this->conf['tags_existing_tags_only']);
    }

    public function publishesAdditionsAtOnce(): bool
    {
        return !isset($this->conf['publish_tags_immediately']) || (bool) $this->conf['publish_tags_immediately'];
    }

    public function appliesDeletionsAtOnce(): bool
    {
        return !isset($this->conf['delete_tags_immediately']) || (bool) $this->conf['delete_tags_immediately'];
    }
}
