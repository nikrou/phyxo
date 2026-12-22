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

namespace App\Services;

use App\Enum\ExtensionStateType;
use App\Repository\PluginRepository;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Override;
use Symfony\Contracts\Service\ResetInterface;

class ActivePlugins implements ResetInterface
{
    /**
     * @var array<string, string>|null
     */
    private ?array $versions = null;

    public function __construct(private readonly PluginRepository $pluginRepository)
    {
    }

    public function isActive(string $pluginId): bool
    {
        return isset($this->getVersions()[$pluginId]);
    }

    /**
     * @return list<string>
     */
    public function getIds(): array
    {
        return array_map(strval(...), array_keys($this->getVersions()));
    }

    /**
     * @return array<string, string> versions recorded in the database, by plugin id
     */
    public function getVersions(): array
    {
        if ($this->versions === null) {
            try {
                $this->versions = [];
                foreach ($this->pluginRepository->findAllByState(ExtensionStateType::ACTIVE) as $plugin) {
                    $this->versions[(string) $plugin->getId()] = (string) $plugin->getVersion();
                }
            } catch (TableNotFoundException) {
                // the database is not installed yet, or the tests are emptying it
                $this->versions = [];
            }
        }

        return $this->versions;
    }

    #[Override]
    public function reset(): void
    {
        $this->versions = null;
    }
}
