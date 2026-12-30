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

namespace App\Tests\Story;

use App\Enum\ConfEnum;
use App\Migrations\Version20261230120000;
use App\Repository\ConfigRepository;
use Override;
use Phyxo\Conf;
use Zenstruck\Foundry\Story;

/**
 * The parameters without which most pages cannot be displayed, in the database of every test.
 */
final class ConfigurationStory extends Story
{
    public function __construct(private readonly ConfigRepository $configRepository)
    {
    }

    #[Override]
    public function build(): void
    {
        // not the service: it would keep the values of this story in memory
        $conf = new Conf($this->configRepository);
        foreach (Version20261230120000::PARAMETERS as $param => [$type, $value]) {
            $conf->addOrUpdateParam($param, $value, ConfEnum::from($type));
        }
    }
}
