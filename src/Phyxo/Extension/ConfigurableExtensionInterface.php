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

/**
 * A theme or a plugin whose settings can be changed in the admin area.
 */
interface ConfigurableExtensionInterface
{
    /**
     * @return class-string<AbstractExtensionSettings>|null null when the extension has no settings
     */
    public function getSettingsClass(): ?string;

    /**
     * @return class-string<FormTypeInterface>|null
     */
    public function getSettingsFormType(): ?string;

    /**
     * Template of the settings page, relative to the extension directory; the default one displays the whole form.
     */
    public function getAdminTemplate(): string;
}
