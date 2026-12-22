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

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Intl\Locales;
use Symfony\Component\Routing\RouterInterface;

class RedirectToLocaleSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly RouterInterface $router)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => 'onKernelRequest',
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest()) {
            return;
        }

        $locale = $request->query->getString('_locale');
        // the locale is kept in the session: an invalid one would break every page
        if ($locale !== '' && Locales::exists($locale)) {
            $request->getSession()->set('_locale', $locale);
            $response = new RedirectResponse($this->router->generate($request->attributes->get('_route'), $request->attributes->get('_route_params')));
            $event->setResponse($response);
        }
    }
}
