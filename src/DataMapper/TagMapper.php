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

use App\Entity\ImageTag;
use App\Entity\Tag;
use App\Entity\User;
use App\Metadata;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Repository\ImageRepository;
use App\Repository\ImageTagRepository;
use App\Repository\TagProposalRepository;
use App\Repository\TagRepository;
use App\Repository\UserCacheRepository;
use DateTime;
use Phyxo\Functions\Language;
use Phyxo\Functions\Utils;

class TagMapper
{
    public function __construct(
        private readonly Metadata $metadata,
        private readonly ImageTagRepository $imageTagRepository,
        private readonly UserCacheRepository $userCacheRepository,
        private readonly ImageRepository $imageRepository,
        private readonly TagRepository $tagRepository,
        private readonly TagProposalRepository $tagProposalRepository,
    ) {
    }

    public function getRepository(): TagRepository
    {
        return $this->tagRepository;
    }

    public function alphaCompare(Tag $a, Tag $b): int
    {
        return strcmp(Language::transliterate($a->getName()), Language::transliterate($b->getName()));
    }

    public function counterCompare(Tag $a, Tag $b): int
    {
        if ($a->getCounter() === $b->getCounter()) {
            return ($a->getId() < $b->getId()) ? -1 : 1;
        }

        return ($a->getCounter() < $b->getCounter()) ? +1 : -1;
    }

    /**
     * Returns all available tags for the connected user (not sorted).
     * The returned list can be a subset of all existing tags due to permissions,
     * also tags with no images are not returned.
     *
     * @return Tag[]
     */
    public function getAvailableTags(User $user): array
    {
        $tags = [];
        foreach ($this->tagRepository->findAvailableWithImageCount(VisibleImageCriteria::forUser($user)) as $row) {
            $tags[] = $row['tag']->setCounter($row['image_count']);
        }

        return $tags;
    }

    public function countAvailableTags(User $user): int
    {
        return $this->tagRepository->countAvailable(VisibleImageCriteria::forUser($user));
    }

    /**
     * @return Tag[]
     */
    public function getRelatedTags(int $image_id): array
    {
        $tags = $this->getRepository()->getTagsByImage($image_id);
        usort($tags, $this->alphaCompare(...));

        return $tags;
    }

    /**
     * @param int[] $items
     * @param int[] $excluded_tag_ids
     *
     * @return Tag[]
     */
    public function getCommonTags(array $items, int $max_tags, array $excluded_tag_ids = []): array
    {
        if ($items === []) {
            return [];
        }

        $tags = [];
        foreach ($this->getRepository()->getCommonTags($items, $max_tags, $excluded_tag_ids) as $row) {
            $tag = $row[0];
            $counter = $row['counter'];
            if (!$tag instanceof Tag || $counter instanceof Tag) {
                continue;
            }

            $tag->setCounter((int) $counter);
            $tags[] = $tag;
        }

        usort($tags, $this->alphaCompare(...));

        return $tags;
    }

    /**
     * Get tags list and surround ids by ~~, for getTagsIds()) to differenciate new tags from existing tags.
     *
     * @param Tag[] $tags
     * @param bool  $only_user_language - if true, only local name is returned for
     *                                  multilingual tags (if ExtendedDescription plugin is active)
     *
     * @return array<int, array{id: string, name?: string}>
     */
    public function prepareTagsListForUI(array $tags, $only_user_language = true): array
    {
        $taglist = [];
        $altlist = [];
        foreach ($tags as $tag) {
            $taglist[] = [
                'name' => $tag->getName(),
                'id' => '~~' . $tag->getId() . '~~',
            ];

            if (!$only_user_language) {
                $alt_names = [];

                foreach (array_diff(array_unique($alt_names), [$tag->getName()]) as $alt) {
                    $altlist[] = [
                        'name' => $alt,
                        'id' => '~~' . $tag->getId() . '~~',
                    ];
                }
            }
        }

        usort($taglist, Utils::tagAlphaCompare(...));
        if ($altlist !== []) {
            usort($altlist, Utils::tagAlphaCompare(...));
            $taglist = [...$taglist, ...$altlist];
        }

        return $taglist;
    }

    /**
     * Get tags ids from a list of raw tags (existing tags or new tags).
     *
     * In $raw_tags we receive something like array('~~6~~', '~~59~~', 'New
     * tag', 'Another new tag') The ~~34~~ means that it is an existing
     * tag. We added the surrounding ~~ to permit creation of tags like "10"
     * or "1234" (numeric characters only)
     *
     * @param string|string[] $raw_tags - array or comma separated string
     *
     * @return int[]
     */
    public function getTagsIds(string|array $raw_tags, bool $allow_create = true): array
    {
        $tag_ids = [];
        if (!is_array($raw_tags)) {
            $raw_tags = explode(',', $raw_tags);
        }

        foreach ($raw_tags as $raw_tag) {
            if (preg_match('/^~~(\d+)~~$/', $raw_tag, $matches)) {
                $tag_ids[] = (int) $matches[1];
            } elseif ($allow_create) {
                // we have to create a new tag
                $tag_ids[] = $this->tagIdFromTagName($raw_tag);
            }
        }

        return $tag_ids;
    }

    public function findTagByName(string $tag_name): ?Tag
    {
        return $this->getRepository()->findOneBy(['name' => $tag_name]) ?? $this->getRepository()->findOneBy(['url_name' => $tag_name]);
    }

    /**
     * Returns a tag id from its name. If nothing found, create a new tag.
     */
    public function tagIdFromTagName(string $tag_name): int
    {
        $tag_name = trim($tag_name);

        $tag = $this->findTagByName($tag_name);
        if (is_null($tag)) {
            $tag = new Tag();
            $tag->setName($tag_name);
            $tag->setUrlName($tag_name);
            $tag->setLastModified(new DateTime());
            $this->getRepository()->addOrUpdateTag($tag);

            $this->invalidateUserCacheNbTags();
        }

        return $tag->getId();
    }

    /**
     * Add new tags to a set of images.
     *
     * @param int[] $tag_ids
     * @param int[] $image_ids
     */
    public function addTags(array $tag_ids, array $image_ids, User $user): void
    {
        if ($tag_ids === [] || $image_ids === []) {
            return;
        }

        $tags = [];
        foreach ($this->getRepository()->findBy(['id' => array_unique($tag_ids)]) as $tag) {
            $tags[] = $tag;
        }

        foreach ($this->imageRepository->findBy(['id' => $image_ids]) as $image) {
            foreach ($tags as $tag) {
                $image_tag = new ImageTag();
                $image_tag->setImage($image);
                $image_tag->setTag($tag);
                $image_tag->setCreatedBy($user);
                $image->addImageTag($image_tag);
            }

            $this->imageRepository->addOrUpdateImage($image);
        }

        $this->tagProposalRepository->deleteObsolete();
        $this->invalidateUserCacheNbTags();
    }

    /**
     * @param int[] $tag_ids
     * @param int[] $image_ids
     */
    public function removeTags(array $tag_ids, array $image_ids): void
    {
        if ($tag_ids === [] || $image_ids === []) {
            return;
        }

        $this->imageTagRepository->deleteByImagesAndTags($image_ids, $tag_ids);
        $this->tagProposalRepository->deleteObsolete();
        $this->invalidateUserCacheNbTags();
    }

    /**
     * Set tags to an image.
     * Warning: given tags are all tags associated to the image, not additionnal tags.
     *
     * @param int[] $tags
     */
    public function setTags(array $tags, int $image_id, User $user): void
    {
        $this->setTagsOf([$image_id => $tags], $user);
    }

    /**
     * Delete tags and tags associations.
     *
     * @param int[] $tag_ids
     */
    public function deleteTags(array $tag_ids): void
    {
        $this->imageTagRepository->deleteByTagIds($tag_ids);
        $this->tagProposalRepository->deleteByTagIds($tag_ids);
        $this->getRepository()->deleteTags($tag_ids);

        $this->invalidateUserCacheNbTags();
    }

    public function duplicateTag(Tag $source, string $name): void
    {
        $duplicate = new Tag();
        $duplicate->setName($name);
        $duplicate->setUrlName($name);
        $duplicate->setLastModified(new DateTime());
        $this->getRepository()->addOrUpdateTag($duplicate);
        $this->imageTagRepository->copyToTag($source, $duplicate);

        $this->invalidateUserCacheNbTags();
    }

    /**
     * @param Tag[] $tags
     */
    public function mergeTags(array $tags, Tag $destination): void
    {
        foreach ($tags as $tag) {
            $this->imageTagRepository->copyToTag($tag, $destination);
        }

        $this->deleteTags(array_map(fn (Tag $tag): int => $tag->getId(), $tags));
    }

    /**
     * Set tags of images. Overwrites all existing associations.
     *
     * @param array<int, array<int>> $tags_of - keys are image ids, values are array of tag ids
     */
    public function setTagsOf(array $tags_of, User $user): void
    {
        if ($tags_of !== []) {
            $tag_ids = [];
            foreach ($tags_of as $ids) {
                $tag_ids = array_merge($tag_ids, $ids);
            }

            $tags = [];
            foreach ($this->getRepository()->findBy(['id' => array_unique($tag_ids)]) as $tag) {
                $tags[(int) $tag->getId()] = $tag;
            }

            foreach ($this->imageRepository->findBy(['id' => array_keys($tags_of)]) as $image) {
                $image->getImageTags()->clear();
                $this->imageRepository->addOrUpdateImage($image);
                foreach (array_intersect_key($tags, array_flip($tags_of[(int) $image->getId()])) as $tag) {
                    $image_tag = new ImageTag();
                    $image_tag->setImage($image);
                    $image_tag->setTag($tag);
                    $image_tag->setCreatedBy($user);
                    $image->addImageTag($image_tag);
                }

                $this->imageRepository->addOrUpdateImage($image);
            }

            $this->tagProposalRepository->deleteObsolete();
            $this->invalidateUserCacheNbTags();
        }
    }

    /**
     * Deletes all tags linked to no photo.
     */
    public function deleteOrphanTags(): void
    {
        $orphan_tags = [];
        foreach ($this->getRepository()->getOrphanTags() as $tag) {
            $orphan_tags[] = $tag->getId();
        }

        if ($orphan_tags !== []) {
            $this->deleteTags($orphan_tags);
        }
    }

    /**
     * @param int[] $tag_ids
     */
    public function associateTags(array $tag_ids, int $image_id, ?User $user): void
    {
        if ($tag_ids === []) {
            return;
        }

        $image = $this->imageRepository->find($image_id);
        foreach ($this->getRepository()->findBy(['id' => array_unique($tag_ids)]) as $tag) {
            $image_tag = new ImageTag();
            $image_tag->setCreatedBy($user);
            $image_tag->setImage($image);
            $image_tag->setTag($tag);
            $image->addImageTag($image_tag);
        }

        $this->imageRepository->addOrUpdateImage($image);
        $this->tagProposalRepository->deleteObsolete();
        $this->invalidateUserCacheNbTags();
    }

    /**
     * @param int[] $tag_ids
     */
    public function dissociateTags(array $tag_ids, int $image_id): void
    {
        if ($tag_ids === []) {
            return;
        }

        $this->imageTagRepository->deleteByImageAndTags($image_id, $tag_ids);
        $this->tagProposalRepository->deleteObsolete();
        $this->invalidateUserCacheNbTags();
    }

    /**
     * Sync all metadata of a list of images.
     * Metadata are fetched from original files and saved in database.
     *
     * @param int[] $ids
     */
    public function sync_metadata(array $ids, User $user): void
    {
        $now = new DateTime();

        $tags_of = [];
        foreach ($this->imageRepository->findBy(['id' => $ids]) as $image) {
            $metadata = $this->metadata->getSyncMetadata($image->toArray());

            if ($metadata === []) {
                continue;
            }

            $id = (int) $image->getId();
            foreach (['keywords', 'tags'] as $key) {
                if (isset($metadata[$key])) {
                    if (!isset($tags_of[$id])) {
                        $tags_of[$id] = [];
                    }

                    foreach (explode(',', (string) $metadata[$key]) as $tag_name) {
                        $tags_of[$id][] = $this->tagIdFromTagName($tag_name);
                    }
                }
            }

            $image->setDateMetadataUpdate($now);
            $update_fields = $this->metadata->getSyncMetadataAttributes();
            $image->fromArray(
                array_filter(
                    $metadata,
                    fn ($m): bool => in_array($m, $update_fields),
                    ARRAY_FILTER_USE_KEY
                )
            );

            $this->imageRepository->addOrUpdateImage($image);
        }

        $this->setTagsOf($tags_of, $user);
    }

    /**
     * Forgets the cached number of available tags of all users: UserMapper::getNumberAvailableTags() counts them again.
     */
    public function invalidateUserCacheNbTags(): void
    {
        $this->userCacheRepository->invalidateNumberbAvailableTags();
    }

    /**
     * Giving a set of tags with a counter for each one, calculate the display
     * level of each tag.
     *
     * The level of each tag depends on the average count of tags. This
     * calculation method avoid having very different levels for tags having
     * nearly the same count when set are small.
     *
     * @param array<int, Tag> $tags
     *
     * @return Tag[]
     */
    public function addLevelToTags(array $tags = [], int $tags_levels = 5): array
    {
        if ($tags === []) {
            return $tags;
        }

        $total_count = 0;

        foreach ($tags as $tag) {
            $total_count += $tag->getCounter();
        }

        // average count of available tags will determine the level of each tag
        $tag_average_count = $total_count / count($tags);

        // tag levels threshold calculation: a tag with an average rate must have the middle level.
        $threshold_of_level = [];
        for ($i = 1; $i < $tags_levels; $i++) {
            $threshold_of_level[$i] = 2 * $i * $tag_average_count / $tags_levels;
        }

        // display sorted tags
        foreach ($tags as $tag) {
            $tag->setLevel(1);

            // based on threshold, determine current tag level
            for ($i = $tags_levels - 1; $i >= 1; $i--) {
                if ($tag->getCounter() > $threshold_of_level[$i]) {
                    $tag->setLevel($i + 1);
                    break;
                }
            }
        }

        return $tags;
    }
}
