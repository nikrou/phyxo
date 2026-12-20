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
use App\ApiResource\Admin\AdminLanguage;
use App\DataMapper\UserMapper;
use App\Entity\Language;
use Override;
use Phyxo\Language\Languages;

/**
 * @implements ProviderInterface<AdminLanguage>
 */
final readonly class AdminLanguageProvider implements ProviderInterface
{
    public function __construct(
        private Languages $languages,
        private UserMapper $userMapper,
    ) {
    }

    /**
     * @return AdminLanguage|list<AdminLanguage>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminLanguage|array|null
    {
        $languages = $this->findAll();
        if ($operation instanceof CollectionOperationInterface) {
            return array_values($languages);
        }

        $id = $uriVariables['id'] ?? null;

        return is_string($id) ? ($languages[$id] ?? null) : null;
    }

    /**
     * @return array<string, AdminLanguage>
     */
    public function findAll(): array
    {
        $languages = $this->languages;
        /** @var array<string, array<string, mixed>> $fsLanguages */
        $fsLanguages = $languages->getFsLanguages();
        /** @var array<string, Language> $dbLanguages */
        $dbLanguages = $languages->getDbLanguages();
        $defaultLanguage = $this->userMapper->getDefaultLanguage();

        $resources = [];
        foreach (array_unique(array_merge(array_map(strval(...), array_keys($fsLanguages)), array_map(strval(...), array_keys($dbLanguages)))) as $id) {
            $fs = $fsLanguages[$id] ?? null;
            $db = $dbLanguages[$id] ?? null;

            $resources[$id] = new AdminLanguage(
                $id,
                AdminPluginProvider::text($fs['name'] ?? $db?->getName() ?? $id),
                $fs === null ? $db?->getVersion() : AdminPluginProvider::text($fs['version'] ?? ''),
                AdminPluginProvider::text($fs['author'] ?? ''),
                $db !== null,
                $id === $defaultLanguage,
            );
        }

        uasort($resources, static fn (AdminLanguage $a, AdminLanguage $b): int => strnatcasecmp($a->name, $b->name));

        return $resources;
    }
}
