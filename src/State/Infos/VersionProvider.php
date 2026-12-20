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

namespace App\State\Infos;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Version;
use Override;

/**
 * @implements ProviderInterface<Version>
 */
final readonly class VersionProvider implements ProviderInterface
{
    public function __construct(private string $phyxoVersion)
    {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Version
    {
        return new Version($this->phyxoVersion);
    }
}
