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

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminTheme;
use App\ApiResource\Input\Admin\ThemeInput;
use App\Services\ThemeManager;
use App\State\Violation;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<ThemeInput|AdminTheme, AdminTheme|null>
 */
final readonly class AdminThemeProcessor implements ProcessorInterface
{
    public function __construct(
        private ThemeManager $themeManager,
        private AdminThemeProvider $provider,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminTheme
    {
        $id = $uriVariables['id'] ?? null;
        $theme = is_string($id) ? ($this->provider->findAll()[$id] ?? null) : null;
        if (!$theme instanceof AdminTheme) {
            throw new NotFoundHttpException('Theme not found.');
        }

        if ($operation instanceof DeleteOperationInterface) {
            if ($theme->active) {
                throw Violation::of('id', 'An active theme cannot be deleted.');
            }

            $this->perform('delete', $theme->id, 'id');

            return null;
        }

        if (!$data instanceof ThemeInput) {
            return $theme;
        }

        if ($data->active !== null && $data->active !== $theme->active) {
            if ($theme->isDefault && !$data->active) {
                throw Violation::of('active', 'The default theme cannot be deactivated: choose another default theme first.');
            }

            $this->perform($data->active ? 'activate' : 'deactivate', $theme->id, 'active');
        }

        if ($data->isDefault === true && !$theme->isDefault) {
            $this->perform('set_default', $theme->id, 'isDefault');
        }

        // a deactivated theme whose files are gone is no longer listed
        return $this->provider->findAll()[$theme->id]
            ?? new AdminTheme($theme->id, $theme->name, $theme->version, $theme->description, $theme->author, $theme->parent, false, false, true);
    }

    private function perform(string $action, string $id, string $property): void
    {
        $error = $this->themeManager->performAction($action, $id);
        if ($error !== null) {
            throw Violation::of($property, $error);
        }
    }
}
