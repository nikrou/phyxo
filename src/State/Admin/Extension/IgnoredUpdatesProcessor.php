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
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\IgnoredUpdates;
use App\ApiResource\Input\Admin\IgnoredUpdatesInput;
use App\Enum\ExtensionCategory;
use App\Update\ExtensionCatalog;
use Override;

/**
 * @implements ProcessorInterface<IgnoredUpdatesInput, IgnoredUpdates>
 */
final readonly class IgnoredUpdatesProcessor implements ProcessorInterface
{
    public function __construct(
        private ExtensionCatalog $catalog,
        private IgnoredUpdatesProvider $provider,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): IgnoredUpdates
    {
        $this->catalog->setIgnored(ExtensionCategory::PLUGINS, $data->plugins);
        $this->catalog->setIgnored(ExtensionCategory::THEMES, $data->themes);
        $this->catalog->setIgnored(ExtensionCategory::LANGUAGES, $data->languages);

        return $this->provider->provide($operation);
    }
}
