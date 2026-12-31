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

namespace App\Security;

use Override;
use Phyxo\Conf;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class LoginFormAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public function __construct(private readonly RouterInterface $router, private Conf $conf)
    {
    }

    #[Override]
    public function supports(Request $request): bool
    {
        return $request->isMethod('POST') && $request->attributes->get('_route') === 'login';
    }

    #[Override]
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        // API clients cannot follow a redirection to the login form
        if ($request->getPathInfo() === '/api' || str_starts_with($request->getPathInfo(), '/api/')) {
            return new JsonResponse(
                ['title' => 'An error occurred', 'detail' => 'Full authentication is required to access this resource.', 'status' => Response::HTTP_UNAUTHORIZED],
                Response::HTTP_UNAUTHORIZED,
                ['Content-Type' => 'application/problem+json', 'WWW-Authenticate' => 'Bearer']
            );
        }

        if ($authException instanceof AuthenticationException) {
            $request->getSession()->set('_redirect', true);
        }

        return new RedirectResponse($this->getLoginUrl($request));
    }

    public function authenticate(Request $request): Passport
    {
        $username = (string) $request->request->get('_username');
        $password = (string) $request->request->get('_password');
        $csrf_token = (string) $request->request->get('_csrf_token');

        $badges = [new CsrfTokenBadge('authenticate', $csrf_token)];
        if ($this->conf['authorize_remembering']) {
            $badges[] = new RememberMeBadge();
        }

        return new Passport(new UserBadge($username), new PasswordCredentials($password), $badges);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            return new RedirectResponse($targetPath);
        }

        return new RedirectResponse($this->router->generate('homepage'));
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->router->generate('login');
    }
}
