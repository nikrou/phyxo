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

use Override;
use Phyxo\Conf;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * A cookie given before the setting was disabled stays valid for 30 days: it must be refused too.
 */
class RememberMeSubscriber implements EventSubscriberInterface
{
    public function __construct(private Conf $conf)
    {
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            CheckPassportEvent::class => 'refuseCookieWhenNotAllowed',
        ];
    }

    public function refuseCookieWhenNotAllowed(CheckPassportEvent $event): void
    {
        if ($event->getAuthenticator() instanceof RememberMeAuthenticator && !$this->conf['authorize_remembering']) {
            throw new AuthenticationException('Users are not remembered in this gallery.');
        }
    }
}
