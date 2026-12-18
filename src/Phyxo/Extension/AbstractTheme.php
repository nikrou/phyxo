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

namespace Phyxo\Extension;

use Override;

abstract class AbstractTheme implements ConfigurableExtensionInterface
{
    public static function getThemeId(): string
    {
        $namespace = substr(static::class, 0, (int) strrpos(static::class, '\\'));

        return substr($namespace, (int) strrpos($namespace, '\\') + 1);
    }

    #[Override]
    public function getSettingsClass(): ?string
    {
        return null;
    }

    #[Override]
    public function getSettingsFormType(): ?string
    {
        return null;
    }

    #[Override]
    public function getAdminTemplate(): string
    {
        return 'extension_settings.html.twig';
    }
}
