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

use App\Entity\Plugin;
use App\Enum\ExtensionStateType;
use App\EventSubscriber\PluginUpdateSubscriber;
use App\Repository\PluginRepository;
use App\Services\ActivePlugins;
use Error;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phyxo\Plugin\Plugins;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Contracts\Translation\TranslatorInterface;

class PluginUpdateSubscriberTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<PluginRepository> */
    private ObjectProphecy $pluginRepository;

    /** @var ObjectProphecy<Plugins> */
    private ObjectProphecy $plugins;

    /** @var ObjectProphecy<LoggerInterface> */
    private ObjectProphecy $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->pluginRepository = $this->prophesize(PluginRepository::class);
        $this->plugins = $this->prophesize(Plugins::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
    }

    public function testAnActivePluginWithNewerFilesIsUpdated(): void
    {
        $this->recordVersion('0.9.0');

        $this->createSubscriber('0.10.0')->updatePlugins($this->createEvent());

        $this->plugins->update('Maps', '0.9.0')->shouldHaveBeenCalledOnce();
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function versionsWithoutUpdate(): iterable
    {
        yield 'same version' => ['1.0.0'];
        yield 'older files' => ['0.9.0'];
        yield 'missing files' => [null];
    }

    #[DataProvider('versionsWithoutUpdate')]
    public function testNothingIsDoneWithoutNewerFiles(?string $fileVersion): void
    {
        $this->recordVersion('1.0.0');

        $this->createSubscriber($fileVersion)->updatePlugins($this->createEvent());

        $this->plugins->update(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testAPluginUpdatedByAnotherRequestIsNotUpdatedAgain(): void
    {
        $this->recordVersion('1.0.0', afterLock: '1.1.0');

        $this->createSubscriber('1.1.0')->updatePlugins($this->createEvent());

        $this->plugins->update(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testAPluginWhoseUpdateFailsIsDeactivatedAndReportedInTheAdminArea(): void
    {
        $this->recordVersion('1.0.0');
        $this->plugins->update('Maps', '1.0.0')->willThrow(new Error('missing table'));
        $this->plugins->performAction('deactivate', 'Maps')->shouldBeCalledOnce()->willReturn(null);
        $this->logger->critical(Argument::cetera())->shouldBeCalledOnce();
        $event = $this->createEvent('/admin/plugins');
        $subscriber = $this->createSubscriber('1.1.0');

        $subscriber->updatePlugins($event);
        $subscriber->reportFailures($event);

        $this->assertCount(1, $this->getErrors($event));
    }

    public function testAFailureIsNotShownToTheVisitors(): void
    {
        $this->recordVersion('1.0.0');
        $this->plugins->update('Maps', '1.0.0')->willThrow(new Error('missing table'));
        $this->plugins->performAction('deactivate', 'Maps')->willReturn(null);
        $event = $this->createEvent('/album/1');
        $subscriber = $this->createSubscriber('1.1.0');

        $subscriber->updatePlugins($event);
        $subscriber->reportFailures($event);

        $this->assertSame([], $this->getErrors($event));
    }

    public function testTheSubRequestsAreIgnored(): void
    {
        $this->recordVersion('1.0.0');

        $this->createSubscriber('1.1.0')->updatePlugins($this->createEvent(type: HttpKernelInterface::SUB_REQUEST));

        $this->plugins->update(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    private function recordVersion(string $version, ?string $afterLock = null): void
    {
        $this->pluginRepository->findAllByState(ExtensionStateType::ACTIVE)->willReturn([new Plugin()->setId('Maps')->setState(ExtensionStateType::ACTIVE)->setVersion($version)]);
        $this->pluginRepository->findVersion('Maps')->willReturn($afterLock ?? $version);
    }

    private function createSubscriber(?string $fileVersion): PluginUpdateSubscriber
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new PluginUpdateSubscriber(
            new ActivePlugins($this->pluginRepository->reveal()),
            $this->plugins->reveal(),
            $this->pluginRepository->reveal(),
            new LockFactory(new InMemoryStore()),
            $this->logger->reveal(),
            $translator,
            $fileVersion === null ? [] : ['Maps' => $fileVersion],
        );
    }

    private function createEvent(string $path = '/', int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $request = Request::create($path);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type);
    }

    /**
     * @return array<mixed>
     */
    private function getErrors(RequestEvent $event): array
    {
        $session = $event->getRequest()->getSession();
        $this->assertInstanceOf(Session::class, $session);

        return $session->getFlashBag()->peek('error');
    }
}
