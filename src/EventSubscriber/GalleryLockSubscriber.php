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

use Phyxo\Conf;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * While the gallery is locked (maintenance page of the admin area), only the administrators see it: the other visitors
 * get a page asking them to come back later, and can still log in. The administrators see the gallery, with a reminder:
 * the request attribute LOCKED_FOR_VISITORS.
 */
class GalleryLockSubscriber implements EventSubscriberInterface
{
    public const string LOCKED_FOR_VISITORS = '_gallery_locked';

    private const array ROUTES_STILL_OPEN = ['login', 'logout', 'forgot_password', 'reset_password', 'theme_asset', 'plugin_asset'];

    /** These answer data or files, not pages of the theme. */
    private const string NOT_A_PAGE = '`^/(api|ws|media|download|feed)(/|$)`';

    /**
     * @param array<string, string> $publicTemplates
     */
    public function __construct(
        private readonly Conf $conf,
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
        private readonly array $publicTemplates,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // after the firewall (8), and after the theme (ThemePathSubscriber, ThemeConfigSubscriber) is set up
            KernelEvents::REQUEST => ['onKernelRequest', -16],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->conf['gallery_locked']) {
            return;
        }

        $request = $event->getRequest();
        if ($this->authorizationChecker->isGranted('ROLE_ADMIN')) {
            // the layouts of the theme and of the admin area remind them that the visitors do not see the gallery
            $request->attributes->set(self::LOCKED_FOR_VISITORS, true);

            return;
        }

        if ($this->isStillOpen($request)) {
            return;
        }

        $event->setResponse($this->createLockedResponse($request));
    }

    private function isStillOpen(Request $request): bool
    {
        $route = (string) $request->attributes->get('_route');

        // the admin area has its own access control; routes starting with "_" are the profiler and the toolbar
        return str_starts_with($request->getPathInfo(), '/admin/') || in_array($route, self::ROUTES_STILL_OPEN, true) || str_starts_with($route, '_');
    }

    private function createLockedResponse(Request $request): Response
    {
        $template = ($this->publicTemplates['gallery_locked'] ?? 'gallery_locked') . '.html.twig';
        if (preg_match(self::NOT_A_PAGE, $request->getPathInfo()) === 1 || !$this->twig->getLoader()->exists($template)) {
            return new Response($this->translator->trans('The gallery is locked for maintenance. Please, come back later.'), Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return new Response($this->twig->render($template, [
            'GALLERY_TITLE' => $this->conf['gallery_title'],
            'PAGE_TITLE' => $this->translator->trans('Gallery locked'),
        ]), Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
