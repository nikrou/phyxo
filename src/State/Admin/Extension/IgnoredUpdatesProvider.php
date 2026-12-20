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
use App\ApiResource\Admin\IgnoredUpdates;
use App\Enum\ExtensionCategory;
use App\Update\ExtensionCatalog;
use Override;

/**
 * @implements ProviderInterface<IgnoredUpdates>
 */
final readonly class IgnoredUpdatesProvider implements ProviderInterface
{
    public function __construct(private ExtensionCatalog $catalog)
    {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): IgnoredUpdates
    {
        return new IgnoredUpdates(
            $this->catalog->getIgnored(ExtensionCategory::PLUGINS),
            $this->catalog->getIgnored(ExtensionCategory::THEMES),
            $this->catalog->getIgnored(ExtensionCategory::LANGUAGES),
        );
    }
}
