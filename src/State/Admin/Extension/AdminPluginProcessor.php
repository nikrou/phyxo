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
use App\ApiResource\Admin\AdminPlugin;
use App\ApiResource\Input\Admin\PluginInput;
use App\State\Violation;
use Override;
use Phyxo\Plugin\Plugins;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<PluginInput|AdminPlugin, AdminPlugin|null>
 */
final readonly class AdminPluginProcessor implements ProcessorInterface
{
    public function __construct(
        private Plugins $plugins,
        private AdminPluginProvider $provider,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminPlugin
    {
        $id = $uriVariables['id'] ?? null;
        $plugin = is_string($id) ? ($this->provider->findAll()[$id] ?? null) : null;
        if (!$plugin instanceof AdminPlugin) {
            throw new NotFoundHttpException('Plugin not found.');
        }

        if ($operation instanceof DeleteOperationInterface) {
            $this->perform('delete', $plugin->id);

            return null;
        }

        if (!$data instanceof PluginInput || $data->state === null || $data->state === $plugin->state) {
            return $plugin;
        }

        if ($plugin->state === 'missing' && $data->state !== 'uninstalled') {
            throw Violation::of('state', 'The files of this plugin are missing: it can only be uninstalled.');
        }

        match ($data->state) {
            'active' => $this->perform('activate', $plugin->id),
            'inactive' => $plugin->state === 'uninstalled' ? $this->perform('install', $plugin->id) : $this->perform('deactivate', $plugin->id),
            default => $this->perform('uninstall', $plugin->id),
        };

        // an uninstalled plugin whose files are gone is no longer listed
        return $this->provider->findAll()[$plugin->id]
            ?? new AdminPlugin($plugin->id, $plugin->name, $plugin->version, $plugin->description, $plugin->author, 'uninstalled', null);
    }

    private function perform(string $action, string $id): void
    {
        $error = $this->plugins->performAction($action, $id);
        if ($error !== null) {
            throw Violation::of('state', $error);
        }
    }
}
