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

use App\Doctrine\Migrations\DatabaseMigrator;
use App\Services\ThemeManager;
use Closure;
use Exception;
use Override;
use Phyxo\Conf;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\DependencyInjection\Attribute\WhenNot;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applies the pending migrations on the first request after the code changed: a web update from a release
 * that does not run them (5.0), files replaced by hand or by git.
 *
 * The version of the code whose migrations were applied is kept in the configuration (phyxo_db_version),
 * so that the usual request only compares two strings.
 *
 * Not in the test environment, whose database is built from the entities or by the installer.
 */
#[WhenNot(env: 'test')]
class SchemaUpgradeSubscriber implements EventSubscriberInterface
{
    final public const string VERSION_PARAM = 'phyxo_db_version';

    public function __construct(
        private readonly Conf $conf,
        private readonly DatabaseMigrator $databaseMigrator,
        private readonly LoggerInterface $logger,
        private readonly string $phyxoVersion,
        #[Autowire('%kernel.project_dir%/var/migrations.lock')]
        private readonly string $lockFile,
        /** @var Closure(): ThemeManager */
        #[AutowireServiceClosure(ThemeManager::class)]
        private readonly Closure $themeManager,
    ) {
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            // before anything reading the database: session, firewall, locale, extensions
            KernelEvents::REQUEST => ['onKernelRequest', 256],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || $this->conf[self::VERSION_PARAM] === $this->phyxoVersion) {
            return;
        }

        $this->upgrade();
    }

    /**
     * One request at a time: the others wait, then find nothing left to apply.
     * Required with MySQL, whose schema changes are not transactional.
     */
    private function upgrade(): void
    {
        $lock = fopen($this->lockFile, 'c');
        if ($lock === false) {
            throw new RuntimeException(sprintf('Cannot open the lock file "%s" of the database migrations.', $this->lockFile));
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException(sprintf('Cannot lock the file "%s" of the database migrations.', $this->lockFile));
            }

            $applied = $this->databaseMigrator->migrate();
            // the migrations can add parameters that this request reads
            $this->conf->loadFromDB();
            $this->publishThemeAssets();
            $this->conf->addOrUpdateParam(self::VERSION_PARAM, $this->phyxoVersion);

            if ($applied !== []) {
                $this->logger->notice('Database schema upgraded for Phyxo {version}: {migrations}', [
                    'version' => $this->phyxoVersion,
                    'migrations' => implode(', ', $applied),
                ]);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function publishThemeAssets(): void
    {
        try {
            ($this->themeManager)()->publishAssets();
        } catch (Exception $exception) {
            // the gallery works with the files already published
            $this->logger->error('The assets of the themes cannot be published in public/themes: run phyxo:assets:install', ['exception' => $exception]);
        }
    }
}
