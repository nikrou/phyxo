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

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\Paths;
use ApiPlatform\OpenApi\Model\Tag;
use ApiPlatform\OpenApi\OpenApi;
use Override;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/**
 * Sorts the tags (one per resource, named after its short name) into two groups with the OpenAPI 3.2 tag fields
 * "parent" and "summary": the explorer /admin/api (RapiDoc) shows them as sections of its navigation. Marks the
 * operations of the administration with a red "Admin" badge (x-badges, read by RapiDoc).
 */
#[AsDecorator('api_platform.openapi.factory')]
final readonly class OpenApiFactory implements OpenApiFactoryInterface
{
    private const string ADMIN_GROUP = 'Administration';

    /**
     * @var list<array{label: string, color: string}>
     */
    private const array ADMIN_BADGES = [['label' => 'Admin', 'color' => 'red']];

    /**
     * A tag missing here stays outside the groups, at the end, under its short name.
     *
     * @var array<string, array{description: string, tags: array<string, string>}>
     */
    private const array GROUPS = [
        'Gallery' => [
            'description' => 'What the visitors see and do, with the permissions of the current user, or of the guest user without authentication.',
            'tags' => [
                'Album' => 'Albums',
                'Image' => 'Images',
                'Tag' => 'Tags',
                'ImageTags' => 'Tags of an image',
                'Comment' => 'Comments',
                'ImageRating' => 'Rates',
                'Me' => 'Current user',
                'ApiToken' => 'API tokens',
                'Version' => 'Version',
            ],
        ],
        self::ADMIN_GROUP => [
            'description' => 'Management of the gallery. These operations need an administrator, and some of them a webmaster.',
            'tags' => [
                'Infos' => 'Gallery figures',
                'AdminAlbum' => 'Albums',
                'AlbumPermissions' => 'Album permissions',
                'AdminImage' => 'Images',
                'Caddie' => 'Caddie',
                'MissingDerivative' => 'Image sizes',
                'AdminTag' => 'Tags',
                'AdminUser' => 'Users',
                'AdminGroup' => 'Groups',
                'UserRates' => 'Rates of a user',
                'AdminTheme' => 'Themes',
                'AdminPlugin' => 'Plugins',
                'AdminLanguage' => 'Languages',
                'ExtensionUpdates' => 'Updates',
                'ExtensionUpdate' => 'Update installation',
                'IgnoredUpdates' => 'Ignored updates',
            ],
        ],
    ];

    public function __construct(
        #[AutowireDecorated]
        private OpenApiFactoryInterface $decorated,
    ) {
    }

    #[Override]
    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);

        return $openApi
            ->withTags($this->groupTags($openApi->getTags()))
            ->withPaths($this->decorateOperations($openApi->getPaths()));
    }

    /**
     * @param Tag[] $tags
     *
     * @return Tag[]
     */
    private function groupTags(array $tags): array
    {
        $tagsByName = [];
        foreach ($tags as $tag) {
            $tagsByName[$tag->getName()] = $tag;
        }

        $groupedTags = [];
        foreach (self::GROUPS as $groupName => $group) {
            $groupedTags[] = new Tag($groupName, $group['description']);
            foreach ($group['tags'] as $name => $summary) {
                if (isset($tagsByName[$name])) {
                    $groupedTags[] = $tagsByName[$name]->withSummary($summary)->withParent($groupName);
                    unset($tagsByName[$name]);
                }
            }
        }

        return [...$groupedTags, ...array_values($tagsByName)];
    }

    private function decorateOperations(Paths $paths): Paths
    {
        $cleanedPaths = new Paths();
        foreach ($paths->getPaths() as $path => $pathItem) {
            foreach (PathItem::$methods as $method) {
                $operation = $pathItem->{'get' . ucfirst(strtolower($method))}();
                if ($operation instanceof Operation) {
                    $pathItem = $pathItem->{'with' . ucfirst(strtolower($method))}($this->decorateOperation($operation));
                }
            }

            $cleanedPaths->addPath($path, $pathItem);
        }

        return $cleanedPaths;
    }

    private function decorateOperation(Operation $operation): Operation
    {
        // API Platform repeats the summary as description when an operation has none: the explorer would show it twice
        if ($operation->getDescription() === $operation->getSummary()) {
            $operation = $operation->withDescription('');
        }

        $adminTags = array_keys(self::GROUPS[self::ADMIN_GROUP]['tags']);
        if (array_intersect($operation->getTags() ?? [], $adminTags) !== []) {
            $operation = $operation->withExtensionProperty('x-badges', self::ADMIN_BADGES);
        }

        return $operation;
    }
}
