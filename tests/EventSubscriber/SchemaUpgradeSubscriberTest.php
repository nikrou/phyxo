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

namespace App\Tests\EventSubscriber;

use App\Doctrine\Migrations\DatabaseMigrator;
use App\EventSubscriber\SchemaUpgradeSubscriber;
use App\Migrations\Version20261215000001;
use App\Services\ThemeManager;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class SchemaUpgradeSubscriberTest extends TestCase
{
    use ProphecyTrait;

    private const string VERSION = '6.0.0';

    private string $lockFile;

    /** @var ObjectProphecy<Conf> */
    private ObjectProphecy $conf;

    /** @var ObjectProphecy<DatabaseMigrator> */
    private ObjectProphecy $databaseMigrator;

    /** @var ObjectProphecy<ThemeManager> */
    private ObjectProphecy $themeManager;

    /** @var ObjectProphecy<LoggerInterface> */
    private ObjectProphecy $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->lockFile = sys_get_temp_dir() . '/phyxo-migrations-' . bin2hex(random_bytes(6)) . '.lock';
        $this->conf = $this->prophesize(Conf::class);
        $this->databaseMigrator = $this->prophesize(DatabaseMigrator::class);
        $this->themeManager = $this->prophesize(ThemeManager::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_file($this->lockFile)) {
            unlink($this->lockFile);
        }
    }

    public function testNothingToDoWhenTheCodeDidNotChange(): void
    {
        $this->conf->offsetGet(SchemaUpgradeSubscriber::VERSION_PARAM)->willReturn(self::VERSION);
        $this->databaseMigrator->migrate()->shouldNotBeCalled();
        $this->themeManager->publishAssets()->shouldNotBeCalled();
        $this->conf->addOrUpdateParam(Argument::cetera())->shouldNotBeCalled();

        $this->createSubscriber()->onKernelRequest($this->createEvent());
    }

    public function testMigratesAfterAnUpdate(): void
    {
        // a Phyxo 5.0 installation kept the branch only
        $this->conf->offsetGet(SchemaUpgradeSubscriber::VERSION_PARAM)->willReturn('5.0');
        $this->databaseMigrator->migrate()->shouldBeCalledOnce()->willReturn([Version20261215000001::class]);
        $this->conf->loadFromDB()->shouldBeCalledOnce();
        $this->conf->addOrUpdateParam(SchemaUpgradeSubscriber::VERSION_PARAM, self::VERSION)->shouldBeCalledOnce();
        $this->logger->notice(Argument::type('string'), [
            'version' => self::VERSION,
            'migrations' => Version20261215000001::class,
        ])->shouldBeCalledOnce();
        $this->themeManager->publishAssets()->shouldBeCalledOnce();

        $this->createSubscriber()->onKernelRequest($this->createEvent());
    }

    public function testRecordsTheVersionWhenNoMigrationIsPending(): void
    {
        // another request already migrated, or the update had no migration
        $this->conf->offsetGet(SchemaUpgradeSubscriber::VERSION_PARAM)->willReturn('6.0.0-dev');
        $this->databaseMigrator->migrate()->shouldBeCalledOnce()->willReturn([]);
        $this->conf->loadFromDB()->shouldBeCalledOnce();
        $this->conf->addOrUpdateParam(SchemaUpgradeSubscriber::VERSION_PARAM, self::VERSION)->shouldBeCalledOnce();
        $this->logger->notice(Argument::cetera())->shouldNotBeCalled();

        $this->createSubscriber()->onKernelRequest($this->createEvent());
    }

    public function testAssetsThatCannotBePublishedDoNotStopTheGallery(): void
    {
        $this->conf->offsetGet(SchemaUpgradeSubscriber::VERSION_PARAM)->willReturn('5.0');
        $this->databaseMigrator->migrate()->willReturn([]);
        $this->conf->loadFromDB()->shouldBeCalledOnce();
        $this->themeManager->publishAssets()->willThrow(new IOException('public/themes is not writable'));
        $this->logger->error(Argument::type('string'), Argument::type('array'))->shouldBeCalledOnce();
        $this->conf->addOrUpdateParam(SchemaUpgradeSubscriber::VERSION_PARAM, self::VERSION)->shouldBeCalledOnce();

        $this->createSubscriber()->onKernelRequest($this->createEvent());
    }

    public function testMigratesUnderLock(): void
    {
        $this->conf->offsetGet(SchemaUpgradeSubscriber::VERSION_PARAM)->willReturn('5.0');

        $test = $this;
        $lockedDuringMigration = null;
        $this->databaseMigrator->migrate()->shouldBeCalledOnce()->will(static function () use ($test, &$lockedDuringMigration): array {
            $lockedDuringMigration = !$test->canLock();

            return [];
        });
        $this->conf->loadFromDB()->shouldBeCalledOnce();
        $this->conf->addOrUpdateParam(SchemaUpgradeSubscriber::VERSION_PARAM, self::VERSION)->shouldBeCalledOnce();

        $this->createSubscriber()->onKernelRequest($this->createEvent());

        $this->assertTrue($lockedDuringMigration, 'Another request must not be able to migrate at the same time.');
        $this->assertTrue($this->canLock(), 'The lock must be released after the migration.');
    }

    public function testFailedMigrationReleasesTheLock(): void
    {
        $this->conf->offsetGet(SchemaUpgradeSubscriber::VERSION_PARAM)->willReturn('5.0');
        $this->databaseMigrator->migrate()->willThrow(new RuntimeException('migration failed'));
        $this->conf->addOrUpdateParam(Argument::cetera())->shouldNotBeCalled();

        try {
            $this->createSubscriber()->onKernelRequest($this->createEvent());
            $this->fail('The failure of a migration must not be hidden.');
        } catch (RuntimeException $e) {
            $this->assertSame('migration failed', $e->getMessage());
        }

        $this->assertTrue($this->canLock());
    }

    public function testIgnoresSubRequests(): void
    {
        $this->conf->offsetGet(Argument::any())->willReturn('5.0');
        $this->databaseMigrator->migrate()->shouldNotBeCalled();

        $this->createSubscriber()->onKernelRequest($this->createEvent(HttpKernelInterface::SUB_REQUEST));
    }

    private function createSubscriber(): SchemaUpgradeSubscriber
    {
        return new SchemaUpgradeSubscriber($this->conf->reveal(), $this->databaseMigrator->reveal(), $this->logger->reveal(), self::VERSION, $this->lockFile, fn (): ThemeManager => $this->themeManager->reveal());
    }

    private function createEvent(int $requestType = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        return new RequestEvent($this->prophesize(HttpKernelInterface::class)->reveal(), new Request(), $requestType);
    }

    /**
     * Whether another process could take the lock now (flock locks of two opened files conflict, even in one process).
     */
    public function canLock(): bool
    {
        $handle = fopen($this->lockFile, 'c');
        $this->assertNotFalse($handle);

        try {
            $locked = flock($handle, LOCK_EX | LOCK_NB);
            if ($locked) {
                flock($handle, LOCK_UN);
            }

            return $locked;
        } finally {
            fclose($handle);
        }
    }
}
