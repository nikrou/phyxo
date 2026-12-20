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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\ExtensionUpdates;
use App\Enum\ExtensionCategory;
use App\Update\CoreUpdater;
use App\Update\ExtensionCatalog;
use App\Update\UpdateException;
use Override;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * @implements ProviderInterface<ExtensionUpdates>
 */
final readonly class ExtensionUpdatesProvider implements ProviderInterface
{
    public function __construct(
        private CoreUpdater $coreUpdater,
        private ExtensionCatalog $catalog,
    ) {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ExtensionUpdates
    {
        try {
            $upgrades = $this->coreUpdater->getAvailableUpgrades();
            $extensions = [];
            foreach (ExtensionCategory::cases() as $category) {
                foreach ($this->catalog->getUpdates($category) as $update) {
                    $extensions[] = [
                        'type' => $category->value,
                        'id' => $update->id,
                        'name' => $update->name,
                        'version' => $update->currentVersion,
                        'newVersion' => $update->revision->revisionName,
                        'ignored' => $update->ignored,
                    ];
                }
            }
        } catch (UpdateException $exception) {
            throw new ServiceUnavailableHttpException(null, $exception->getMessage(), $exception);
        }

        return new ExtensionUpdates($this->coreUpdater->getCurrentVersion(), $upgrades['minor']?->version, $upgrades['major']?->version, $extensions);
    }
}
