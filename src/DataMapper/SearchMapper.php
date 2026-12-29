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

use App\Entity\User;
use App\Repository\AlbumRepository;
use InvalidArgumentException;

class SearchMapper
{
    public function __construct(private readonly ImageMapper $imageMapper, private readonly AlbumRepository $albumRepository)
    {
    }

    /**
     * Returns an array of 'items' corresponding to the search id.
     * It can be either a quick search or a regular search.
     *
     * Rules contain either a quick search query ('q') or a regular search
     * (a 'mode' string and 'fields' criteria, some of them being dates or booleans).
     *
     * @param array<string, mixed> $rules
     *
     * @return int[]
     */
    public function getSearchResults(array $rules, User $user): array
    {
        if (!isset($rules['q'])) {
            return $this->getRegularSearchResults($rules, $user);
        }

        if (!is_string($rules['q'])) {
            throw new InvalidArgumentException('Quick search query must be a string.');
        }

        return $this->getQuickSearchResults($rules['q'], $user);
    }

    /**
     * @param array<string, mixed> $rules 'mode' string and 'fields' criteria
     *
     * @return int[]
     */
    public function getRegularSearchResults(array $rules, User $user): array
    {
        $items = [];
        $tag_items = null;

        if (isset($rules['fields']['tags'])) {
            $tag_words = $rules['fields']['tags']['words'];
            $tag_mode = $rules['fields']['tags']['mode'];
            if (!is_array($tag_words) || !is_string($tag_mode)) {
                throw new InvalidArgumentException('Search rules for tags must contain a list of words and a mode.');
            }

            if ($tag_words !== []) {
                $tag_items = [];
                foreach ($this->imageMapper->getRepository()->getImageIdsForTags(
                    $user->getUserInfos()->getForbiddenAlbums(),
                    $user->getUserInfos()->getLevel(),
                    $tag_words,
                    $tag_mode
                ) as $image) {
                    $tag_items[] = $image->getId();
                }
            }
        }

        if (isset($rules['fields']['cat']) && $rules['fields']['cat']['sub_inc']) {
            $cat_words = $rules['fields']['cat']['words'];
            if (!is_array($cat_words)) {
                throw new InvalidArgumentException('Search rules for albums must contain a list of words.');
            }

            $rules['fields']['cat']['words'] = array_merge(
                array_values($cat_words),
                $this->albumRepository->getSubcatIds(array_map(intval(...), $cat_words))
            );
        }

        foreach ($this->imageMapper->getRepository()->searchImages($rules, $user->getUserInfos()->getForbiddenAlbums(), $user->getUserInfos()->getLevel()) as $image) {
            $items[] = $image->getId();
        }

        if ($tag_items !== null) {
            switch ($rules['mode']) {
                case 'AND':
                    $items = array_values(array_intersect($items, $tag_items));
                    break;
                case 'OR':
                    $items = array_unique([...$items, ...$tag_items]);
                    break;
            }
        }

        return $items;
    }

    /**
     * @return int[]
     */
    public function getQuickSearchResults(string $q, User $user): array
    {
        $items = [];

        foreach ($this->imageMapper->getRepository()->qSearchImages($q, $user->getUserInfos()->getForbiddenAlbums(), $user->getUserInfos()->getLevel()) as $image) {
            $items[] = $image->getId();
        }

        return $items;
    }
}
