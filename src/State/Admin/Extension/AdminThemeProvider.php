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

namespace App\State\Admin\Extension;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminTheme;
use App\DataMapper\UserMapper;
use App\Entity\Theme;
use Override;
use Phyxo\Theme\Themes;

/**
 * @implements ProviderInterface<AdminTheme>
 */
final readonly class AdminThemeProvider implements ProviderInterface
{
    public function __construct(
        private Themes $themes,
        private UserMapper $userMapper,
    ) {
    }

    /**
     * @return AdminTheme|list<AdminTheme>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminTheme|array|null
    {
        $themes = $this->findAll();
        if ($operation instanceof CollectionOperationInterface) {
            return array_values($themes);
        }

        $id = $uriVariables['id'] ?? null;

        return is_string($id) ? ($themes[$id] ?? null) : null;
    }

    /**
     * @return array<string, AdminTheme>
     */
    public function findAll(): array
    {
        $themes = $this->themes;
        /** @var array<string, array<string, mixed>> $fsThemes */
        $fsThemes = $themes->getFsThemes();
        /** @var array<string, Theme> $dbThemes */
        $dbThemes = $themes->getDbThemes();
        $defaultTheme = $this->userMapper->getDefaultUser()?->getUserInfos()->getTheme();

        $resources = [];
        foreach (array_unique(array_merge(array_map(strval(...), array_keys($fsThemes)), array_map(strval(...), array_keys($dbThemes)))) as $id) {
            $fs = $fsThemes[$id] ?? null;
            $db = $dbThemes[$id] ?? null;
            $parent = $fs['parent'] ?? null;

            $resources[$id] = new AdminTheme(
                $id,
                AdminPluginProvider::text($fs['name'] ?? $db?->getName() ?? $id),
                $fs === null ? $db?->getVersion() : AdminPluginProvider::text($fs['version'] ?? ''),
                AdminPluginProvider::text($fs['description'] ?? ''),
                AdminPluginProvider::text($fs['author'] ?? ''),
                is_string($parent) ? $parent : null,
                $db !== null,
                $id === $defaultTheme,
                $fs === null,
            );
        }

        uasort($resources, static fn (AdminTheme $a, AdminTheme $b): int => strnatcasecmp($a->name, $b->name));

        return $resources;
    }
}
