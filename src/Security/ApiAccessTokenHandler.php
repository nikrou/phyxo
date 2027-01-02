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

use App\Entity\ApiToken;
use Override;
use SensitiveParameter;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

class ApiAccessTokenHandler implements AccessTokenHandlerInterface
{
    public const string SCOPES_ATTRIBUTE = 'api_token_scopes';

    public function __construct(private readonly ApiTokenManager $apiTokenManager)
    {
    }

    #[Override]
    public function getUserBadgeFrom(#[SensitiveParameter] string $accessToken): UserBadge
    {
        $apiToken = $this->apiTokenManager->findValidToken($accessToken);
        if (!$apiToken instanceof ApiToken) {
            throw new BadCredentialsException('Invalid or expired API token.');
        }

        return new UserBadge($apiToken->getUser()->getUserIdentifier(), attributes: [self::SCOPES_ATTRIBUTE => $apiToken->getScopes()]);
    }
}
