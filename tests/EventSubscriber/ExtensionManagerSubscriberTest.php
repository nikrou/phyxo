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

namespace App\Tests\EventSubscriber {
    use App\EventSubscriber\ExtensionManagerSubscriber;
    use App\Services\ActivePlugins;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;
    use Plugins\CommandsOnly\Command\ExportCommand;
    use Plugins\CommandsOnly\Controller\MapController;
    use Prophecy\Argument;
    use Prophecy\PhpUnit\ProphecyTrait;
    use Symfony\Component\Console\Application;
    use Symfony\Component\Console\Command\Command;
    use Symfony\Component\Console\Command\ListCommand;
    use Symfony\Component\Console\Event\ConsoleCommandEvent;
    use Symfony\Component\Console\Input\ArrayInput;
    use Symfony\Component\Console\Output\NullOutput;
    use Symfony\Component\HttpFoundation\Request;
    use Symfony\Component\HttpKernel\Event\ControllerEvent;
    use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
    use Symfony\Component\HttpKernel\HttpKernelInterface;

    /**
     * The console commands and the controllers of a plugin are available only while the plugin is active.
     */
    class ExtensionManagerSubscriberTest extends TestCase
    {
        use ProphecyTrait;

        public function testTheCommandsOfAnInactivePluginAreHiddenAndDisabled(): void
        {
            $subscriber = $this->createSubscriber(active: false);
            $application = new Application();
            $pluginCommand = new ExportCommand('commands-only:export');
            $coreCommand = new Command('phyxo:core');
            $application->addCommands([$pluginCommand, $coreCommand]);

            $subscriber->checkAvailability($this->createEvent($application->find('list')));
            $this->assertTrue($pluginCommand->isHidden());
            $this->assertFalse($coreCommand->isHidden());

            $event = $this->createEvent($pluginCommand);
            $subscriber->checkAvailability($event);
            $this->assertFalse($event->commandShouldRun());
        }

        public function testTheCommandsOfAnActivePluginCanBeRun(): void
        {
            $event = $this->createEvent(new ExportCommand('commands-only:export'));

            $this->createSubscriber(active: true)->checkAvailability($event);

            $this->assertTrue($event->commandShouldRun());
        }

        public function testThePluginOfACommandIsFoundFromItsNamespace(): void
        {
            $this->assertSame('CommandsOnly', ExtensionManagerSubscriber::getPluginId(new ExportCommand('commands-only:export')));
            $this->assertNull(ExtensionManagerSubscriber::getPluginId(new ListCommand()));
        }

        /**
         * @return iterable<string, array{callable}>
         */
        public static function pluginControllers(): iterable
        {
            yield 'method of a controller' => [[new MapController(), 'world']];
            yield 'invokable controller' => [new MapController()];
            yield 'static method' => [MapController::class . '::create'];
        }

        #[DataProvider('pluginControllers')]
        public function testTheControllersOfAnInactivePluginAreNotFound(callable $controller): void
        {
            $this->expectException(NotFoundHttpException::class);

            $this->createSubscriber(active: false)->checkControllerAvailability($this->createControllerEvent($controller));
        }

        #[DataProvider('pluginControllers')]
        public function testTheControllersOfAnActivePluginAreCalled(callable $controller): void
        {
            $event = $this->createControllerEvent($controller);

            $this->createSubscriber(active: true)->checkControllerAvailability($event);

            $this->assertSame($controller, $event->getController());
        }

        public function testTheControllersOfPhyxoDoNotDependOnPlugins(): void
        {
            $activePlugins = $this->prophesize(ActivePlugins::class);
            $activePlugins->isActive(Argument::any())->shouldNotBeCalled();
            $subscriber = new ExtensionManagerSubscriber($activePlugins->reveal());

            $subscriber->checkControllerAvailability($this->createControllerEvent(static fn (): string => 'core'));
            $subscriber->checkControllerAvailability($this->createControllerEvent([new ListCommand(), 'getName']));

            $this->addToAssertionCount(1);
        }

        private function createSubscriber(bool $active): ExtensionManagerSubscriber
        {
            $activePlugins = $this->prophesize(ActivePlugins::class);
            $activePlugins->isActive('CommandsOnly')->willReturn($active);

            return new ExtensionManagerSubscriber($activePlugins->reveal());
        }

        private function createControllerEvent(callable $controller): ControllerEvent
        {
            return new ControllerEvent($this->createStub(HttpKernelInterface::class), $controller, new Request(), HttpKernelInterface::MAIN_REQUEST);
        }

        private function createEvent(Command $command): ConsoleCommandEvent
        {
            return new ConsoleCommandEvent($command, new ArrayInput([]), new NullOutput());
        }
    }
}

namespace Plugins\CommandsOnly\Command {
    use Symfony\Component\Console\Command\Command;

    class ExportCommand extends Command
    {
    }
}

namespace Plugins\CommandsOnly\Controller {
    class MapController
    {
        public function __invoke(): string
        {
            return 'map';
        }

        public function world(): string
        {
            return 'world';
        }

        public static function create(): string
        {
            return 'static';
        }
    }
}
