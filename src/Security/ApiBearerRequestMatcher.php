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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;

/**
 * Matches requests carrying a Bearer token to the API, or to the image files whose URLs the API returns:
 * they go through the stateless api_token firewall, while requests without one go through the main firewall
 * and use the session cookie.
 */
class ApiBearerRequestMatcher implements RequestMatcherInterface
{
    #[Override]
    public function matches(Request $request): bool
    {
        // the router decodes the path: /%61pi is /api
        $path = rawurldecode($request->getPathInfo());
        if ($path !== '/api' && !str_starts_with($path, '/api/') && !str_starts_with($path, '/media/') && !str_starts_with($path, '/download/')) {
            return false;
        }

        return str_starts_with((string) $request->headers->get('Authorization'), 'Bearer ');
    }
}
