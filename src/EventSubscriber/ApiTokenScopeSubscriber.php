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

use App\Enum\ApiTokenScope;
use App\Security\ApiAccessTokenHandler;
use Override;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * A scope only reduces what the owner of the token can do: the permissions of the user are checked after it.
 */
final readonly class ApiTokenScopeSubscriber implements EventSubscriberInterface
{
    private const string FIREWALL = 'api_token';

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'onLoginSuccess'];
    }

    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        if ($event->getFirewallName() !== self::FIREWALL) {
            return;
        }

        $badge = $event->getPassport()->getBadge(UserBadge::class);
        $grantedScopes = $badge instanceof UserBadge ? $badge->getAttributes()[ApiAccessTokenHandler::SCOPES_ATTRIBUTE] ?? [] : [];
        $grantedScopes = is_array($grantedScopes) ? $grantedScopes : [];

        $missingScopes = [];
        foreach ($this->getRequiredScopes($event->getRequest()) as $scope) {
            if (!in_array($scope, $grantedScopes, true)) {
                $missingScopes[] = $scope->value;
            }
        }

        if ($missingScopes === []) {
            return;
        }

        $scopes = implode(' ', $missingScopes);

        // RFC 6750, section 3.1
        throw new AccessDeniedHttpException(sprintf('This API token lacks the scope needed by this request: %s.', $scopes), headers: ['WWW-Authenticate' => sprintf('Bearer error="insufficient_scope", scope="%s"', $scopes)]);
    }

    /**
     * @return list<ApiTokenScope>
     */
    private function getRequiredScopes(Request $request): array
    {
        $scopes = [$request->isMethodSafe() ? ApiTokenScope::READ : ApiTokenScope::WRITE];

        // the router decodes the path: /api/%61dmin is /api/admin
        if (preg_match('`^/api/admin(/|$)`', rawurldecode($request->getPathInfo())) === 1) {
            $scopes[] = ApiTokenScope::ADMIN;
        }

        return $scopes;
    }
}
