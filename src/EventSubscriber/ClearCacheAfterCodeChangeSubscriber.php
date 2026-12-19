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

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\KernelInterface;

class ClearCacheAfterCodeChangeSubscriber implements EventSubscriberInterface
{
    final public const string CLEAR_CACHE_ATTRIBUTE = 'core.installed';

    public function __construct(private readonly KernelInterface $kernel)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'onKernelTerminate',
        ];
    }

    public function onKernelTerminate(TerminateEvent $event): bool
    {
        if (!$event->isMainRequest()) {
            return false;
        }

        if (!$event->getRequest()->attributes->get(self::CLEAR_CACHE_ATTRIBUTE)) {
            return false;
        }

        $application = new Application($this->kernel);
        $application->setAutoExit(true);

        $input = new ArrayInput(['command' => 'cache:clear', '--no-warmup' => true]);
        $output = new NullOutput();

        $application->run($input, $output);

        return true;
    }
}
