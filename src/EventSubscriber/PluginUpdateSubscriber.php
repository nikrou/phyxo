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

namespace App\EventSubscriber;

use App\DependencyInjection\Compiler\ExtensionPass;
use App\Repository\PluginRepository;
use App\Services\ActivePlugins;
use Override;
use Phyxo\Plugin\Plugins;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Calls the update() method of an active plugin on the first request after its files were replaced. The request that
 * replaces them cannot do it: PHP has already loaded the previous version of the class.
 *
 * The version of the files is read when the container is built, not on each request: a container built from the previous
 * files sees no update to do. An inactive plugin is updated when it is activated (Plugins).
 */
class PluginUpdateSubscriber implements EventSubscriberInterface
{
    private const int LOCK_TTL_IN_SECONDS = 300;

    /** @var list<string> */
    private array $failedPlugins = [];

    /**
     * @param array<string, string> $fileVersions
     */
    public function __construct(
        private readonly ActivePlugins $activePlugins,
        private readonly Plugins $plugins,
        private readonly PluginRepository $pluginRepository,
        private readonly LockFactory $lockFactory,
        private readonly LoggerInterface $logger,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: ExtensionPass::PLUGIN_VERSIONS_PARAMETER)]
        private readonly array $fileVersions,
    ) {
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [
                // after the migrations of Phyxo, before the listeners of the plugins
                ['updatePlugins', 200],
                // after the firewall and the choice of the language
                ['reportFailures', -10],
            ],
        ];
    }

    public function updatePlugins(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        foreach ($this->activePlugins->getVersions() as $pluginId => $version) {
            if ($this->isOlderThanFiles($pluginId, $version)) {
                $this->update($pluginId);
            }
        }
    }

    public function reportFailures(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($this->failedPlugins === [] || !str_starts_with($request->getPathInfo(), '/admin') || !$request->hasSession()) {
            return;
        }

        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            foreach ($this->failedPlugins as $pluginId) {
                $session->getFlashBag()->add('error', $this->translator->trans('The update of the plugin {plugin} failed: the plugin has been deactivated. The logs give the error.', ['plugin' => $pluginId], 'admin'));
            }
        }

        $this->failedPlugins = [];
    }

    private function update(string $pluginId): void
    {
        $lock = $this->lockFactory->createLock('plugin-update-' . $pluginId, self::LOCK_TTL_IN_SECONDS);
        $lock->acquire(true);

        try {
            // another request may have updated the plugin while this one was waiting
            $version = $this->pluginRepository->findVersion($pluginId);
            if ($version !== null && $this->isOlderThanFiles($pluginId, $version)) {
                $this->plugins->update($pluginId, $version);
            }
        } catch (Throwable $exception) {
            // an active plugin whose update fails would break every page
            $this->logger->critical('The update of the plugin {plugin} failed: {message}', ['plugin' => $pluginId, 'message' => $exception->getMessage(), 'exception' => $exception]);
            $this->plugins->performAction('deactivate', $pluginId);
            $this->failedPlugins[] = $pluginId;
        } finally {
            $lock->release();
            $this->activePlugins->reset();
        }
    }

    private function isOlderThanFiles(string $pluginId, string $version): bool
    {
        return isset($this->fileVersions[$pluginId]) && version_compare($version, $this->fileVersions[$pluginId], '<');
    }
}
