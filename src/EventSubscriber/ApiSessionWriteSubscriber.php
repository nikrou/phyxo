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

use App\Security\ApiBearerRequestMatcher;
use Override;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A browser sends its cookies (session, remember me) with a request that another site makes it send, but a
 * cross-site form cannot add a header, and a cross-site script cannot without a CORS preflight that the API
 * never answers. A request without cookies, or with a Bearer token, cannot be forged that way.
 */
final readonly class ApiSessionWriteSubscriber implements EventSubscriberInterface
{
    public const string HEADER = 'X-Requested-With';
    public const string HEADER_VALUE = 'phyxo';

    public function __construct(private ApiBearerRequestMatcher $bearerRequestMatcher)
    {
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        // after the router (32), so that API Platform formats the error, and before the firewall (8)
        return [KernelEvents::REQUEST => ['onKernelRequest', 31]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isMethodSafe()) {
            return;
        }

        // the router decodes the path: /%61pi is /api
        $path = rawurldecode($request->getPathInfo());
        if ($path !== '/api' && !str_starts_with($path, '/api/')) {
            return;
        }

        if ($request->cookies->count() === 0 || $this->bearerRequestMatcher->matches($request) || $request->headers->get(self::HEADER) === self::HEADER_VALUE) {
            return;
        }

        throw new AccessDeniedHttpException(sprintf('A request that sends cookies must send the header "%s: %s".', self::HEADER, self::HEADER_VALUE));
    }
}
