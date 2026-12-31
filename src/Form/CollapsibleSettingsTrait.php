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

namespace App\Form;

use Symfony\Component\Form\FormView;

trait CollapsibleSettingsTrait
{
    /**
     * @return array<string, string>
     */
    private function toggle(string $target): array
    {
        return ['data-bs-toggle' => 'collapse', 'data-bs-target' => $target];
    }

    private function collapse(FormView $view, bool $shown): void
    {
        $class = $view->vars['row_attr']['class'] ?? '';
        $view->vars['row_attr']['class'] = trim($class . ' mb-3 collapse' . ($shown ? ' show' : ''));
    }
}
