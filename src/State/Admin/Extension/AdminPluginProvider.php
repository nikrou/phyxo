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
use App\ApiResource\Admin\AdminPlugin;
use App\Entity\Plugin;
use Override;
use Phyxo\Plugin\Plugins;

/**
 * @implements ProviderInterface<AdminPlugin>
 */
final readonly class AdminPluginProvider implements ProviderInterface
{
    public function __construct(private Plugins $plugins)
    {
    }

    /**
     * @return AdminPlugin|list<AdminPlugin>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminPlugin|array|null
    {
        $plugins = $this->findAll();
        if ($operation instanceof CollectionOperationInterface) {
            return array_values($plugins);
        }

        $id = $uriVariables['id'] ?? null;

        return is_string($id) ? ($plugins[$id] ?? null) : null;
    }

    /**
     * @return array<string, AdminPlugin>
     */
    public function findAll(): array
    {
        $plugins = $this->plugins;
        /** @var array<string, array<string, mixed>> $fsPlugins */
        $fsPlugins = $plugins->getFsPlugins();
        /** @var array<string, Plugin> $dbPlugins */
        $dbPlugins = $plugins->getDbPlugins();

        $resources = [];
        foreach (array_unique(array_merge(array_map(strval(...), array_keys($fsPlugins)), array_map(strval(...), array_keys($dbPlugins)))) as $id) {
            $fs = $fsPlugins[$id] ?? null;
            $db = $dbPlugins[$id] ?? null;
            $state = match (true) {
                $fs === null => 'missing',
                $db === null => 'uninstalled',
                default => $db->getState()->value,
            };

            $resources[$id] = new AdminPlugin(
                $id,
                self::text($fs['name'] ?? $id),
                $fs === null ? null : self::text($fs['version'] ?? ''),
                self::text($fs['description'] ?? ''),
                self::text($fs['author'] ?? ''),
                $state,
                $db?->getVersion(),
            );
        }

        uasort($resources, static fn (AdminPlugin $a, AdminPlugin $b): int => strnatcasecmp($a->name, $b->name));

        return $resources;
    }

    public static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
