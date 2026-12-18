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

namespace App\DependencyInjection\Compiler;

use Override;
use Phyxo\Extension\AbstractTheme;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Indexes the theme services by their id, taken from their namespace, so that a theme does not have to repeat it
 * in an #[AsTaggedItem] attribute (index methods of tagged locators are deprecated since Symfony 8.1).
 */
class ThemeIdPass implements CompilerPassInterface
{
    public const string TAG = 'phyxo.theme';
    public const string ID_ATTRIBUTE = 'theme';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        foreach (array_keys($container->findTaggedServiceIds(self::TAG)) as $serviceId) {
            $definition = $container->getDefinition($serviceId);
            $class = $container->getParameterBag()->resolveValue($definition->getClass() ?? $serviceId);
            if (!is_string($class) || !is_subclass_of($class, AbstractTheme::class)) {
                continue;
            }

            $definition->clearTag(self::TAG);
            $definition->addTag(self::TAG, [self::ID_ATTRIBUTE => $class::getThemeId()]);
        }
    }
}
