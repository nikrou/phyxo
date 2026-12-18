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

use App\Entity\Plugin;
use App\Enum\ExtensionStateType;
use App\Repository\PluginRepository;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Override;
use Symfony\Contracts\Service\ResetInterface;

class ActivePlugins implements ResetInterface
{
    /**
     * @var list<string>|null
     */
    private ?array $ids = null;

    public function __construct(private readonly PluginRepository $pluginRepository)
    {
    }

    public function isActive(string $pluginId): bool
    {
        return in_array($pluginId, $this->getIds(), true);
    }

    /**
     * @return list<string>
     */
    public function getIds(): array
    {
        if ($this->ids === null) {
            try {
                $this->ids = array_values(array_map(static fn (Plugin $plugin): string => (string) $plugin->getId(), $this->pluginRepository->findAllByState(ExtensionStateType::ACTIVE)));
            } catch (TableNotFoundException) {
                // the database is not installed yet, or the tests are emptying it
                $this->ids = [];
            }
        }

        return $this->ids;
    }

    #[Override]
    public function reset(): void
    {
        $this->ids = null;
    }
}
