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

namespace App\Controller\Admin;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AdminApiController extends AbstractController
{
    #[Route('/admin/api', name: 'api')]
    public function index(Request $request): Response
    {
        return $this->render('api.html.twig', [
            'openapi_url' => $this->generateUrl('api_doc', ['_format' => 'jsonopenapi']),
            'server_url' => $request->getSchemeAndHttpHost() . $request->getBasePath(),
            'api_url' => $request->getSchemeAndHttpHost() . $request->getBasePath() . '/api',
            'U_PAGE' => $this->generateUrl('api'),
            'ACTIVE_MENU' => $this->generateUrl('api'),
            'PAGE_TITLE' => 'API',
        ]);
    }
}
