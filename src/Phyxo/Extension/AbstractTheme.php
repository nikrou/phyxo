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

use Symfony\Component\Form\FormTypeInterface;

abstract class AbstractTheme
{
    public static function getThemeId(): string
    {
        $namespace = substr(static::class, 0, (int) strrpos(static::class, '\\'));

        return substr($namespace, (int) strrpos($namespace, '\\') + 1);
    }

    /**
     * @return class-string<AbstractThemeSettings>|null null when the theme has no settings
     */
    public function getSettingsClass(): ?string
    {
        return null;
    }

    /**
     * @return class-string<FormTypeInterface>|null
     */
    public function getSettingsFormType(): ?string
    {
        return null;
    }

    /**
     * Template of the settings page, relative to the theme directory; the default one displays the whole form.
     */
    public function getAdminTemplate(): string
    {
        return 'theme_settings.html.twig';
    }
}
