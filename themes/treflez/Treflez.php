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

namespace Themes\treflez;

use Override;
use Phyxo\Extension\AbstractTheme;
use Themes\treflez\Form\TreflezSettingsType;

class Treflez extends AbstractTheme
{
    #[Override]
    public function getSettingsClass(): string
    {
        return TreflezSettings::class;
    }

    #[Override]
    public function getSettingsFormType(): string
    {
        return TreflezSettingsType::class;
    }

    #[Override]
    public function getAdminTemplate(): string
    {
        return 'admin/template/settings.html.twig';
    }
}
