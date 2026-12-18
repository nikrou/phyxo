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

/**
 * Settings of a theme or a plugin: public typed properties with their default values, checked by Validator constraints.
 * Their names are the keys of the stored configuration (and, for a theme, of the `theme_config` Twig global).
 */
abstract class AbstractExtensionSettings
{
    /**
     * Increase it when stored settings need to be changed, and convert them in migrate().
     */
    public const int VERSION = 1;

    /**
     * Name of the configuration parameter where the extension stored its settings before versioning; they are read as version 0.
     */
    public const ?string LEGACY_CONF_PARAM = null;

    /**
     * Converts settings stored by an older version of the extension; version 0 means settings stored before versioning.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public static function migrate(array $values, int $fromVersion): array
    {
        return $values;
    }
}
