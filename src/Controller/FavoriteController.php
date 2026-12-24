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

namespace App\Controller;

use App\DataMapper\ImageMapper;
use App\Entity\Favorite;
use App\Enum\PictureSectionType;
use App\Repository\FavoriteRepository;
use App\Repository\ImageRepository;
use App\Security\AppUserService;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class FavoriteController extends AbstractController
{
    use ThumbnailsControllerTrait;

    public const string CSRF_TOKEN_ID = 'favorites';

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/favorites/{start}', name: 'favorites', defaults: ['start' => 0], requirements: ['start' => '\d+'])]
    public function index(
        Request $request,
        Conf $conf,
        FavoriteRepository $favoriteRepository,
        ImageMapper $imageMapper,
        TranslatorInterface $translator,
        RouterInterface $router,
        AppUserService $appUserService,
        array $publicTemplates,
        int $start = 0,
    ): Response {
        $tpl_params = [];

        if ($request->cookies->has('album_view')) {
            $tpl_params['album_view'] = $request->cookies->get('album_view');
        }

        $tpl_params['TITLE'] = $translator->trans('Your favorites');

        $tpl_params['items'] = [];
        foreach ($favoriteRepository->findUserFavorites($appUserService->getUser()->getId(), $appUserService->getUser()->getUserInfos()->getForbiddenAlbums(), $appUserService->getUser()->getUserInfos()->getLevel()) as $favorite) {
            $tpl_params['items'][] = $favorite->getImage()->getId();
        }

        if ($tpl_params['items'] !== []) {
            $tpl_params['favorite'] = ['U_FAVORITE' => $this->generateUrl('remove_all_favorites')];

            $nb_image_page = $appUserService->getUser()->getUserInfos()->getNbImagePage();

            $tpl_params = array_merge(
                $tpl_params,
                $imageMapper->getPicturesFromSelection(
                    '',
                    PictureSectionType::FAVORITES,
                    array_slice($tpl_params['items'], $start, $nb_image_page),
                    $start
                )
            );

            if (count($tpl_params['items']) > $nb_image_page) {
                $tpl_params['thumb_navbar'] = $this->defineNavigation(
                    $router,
                    'favorites',
                    [],
                    count($tpl_params['items']),
                    $start,
                    $nb_image_page,
                    $conf['paginate_pages_around']
                );
            }
        }

        $tpl_params['START_ID'] = $start;

        return $this->render(sprintf('%s.html.twig', $publicTemplates['album']), $tpl_params);
    }

    #[Route('/add-to-favorites/{image_id}', name: 'add_to_favorites', methods: ['POST'])]
    public function add(
        int $image_id,
        ImageRepository $imageRepository,
        FavoriteRepository $favoriteRepository,
        AppUserService $appUserService,
        Request $request,
        TranslatorInterface $translator,
    ): Response {
        if (!$imageRepository->isAuthorizedToUser($image_id, $appUserService->getUser()->getUserInfos()->getForbiddenAlbums(), $appUserService->getUser()->getUserInfos()->getLevel())) {
            throw new AccessDeniedHttpException('Access denied to that image');
        }

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            return $this->rejectInvalidToken($request, $translator);
        }

        $image = $imageRepository->find($image_id);
        $favorite = new Favorite();
        $favorite->setImage($image);
        $favorite->setUser($appUserService->getUser());

        $favoriteRepository->addOrUpdateFavorite($favorite);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(
                [
                    'status' => 'ok',
                    'href' => $this->generateUrl('remove_from_favorites', ['image_id' => $image_id]),
                    'title' => $translator->trans('delete this photo from your favorites'),
                ]
            );
        }

        return $this->redirectToRoute('favorites');
    }

    #[Route('/remove-from-favorites/{image_id}', name: 'remove_from_favorites', methods: ['POST'])]
    public function remove(int $image_id, FavoriteRepository $favoriteRepository, AppUserService $appUserService, Request $request, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            return $this->rejectInvalidToken($request, $translator);
        }

        $favoriteRepository->deleteUserFavorite($appUserService->getUser()->getId(), $image_id);

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(
                [
                    'status' => 'ok',
                    'href' => $this->generateUrl('add_to_favorites', ['image_id' => $image_id]),
                    'title' => $translator->trans('add this photo to your favorites'),
                ]
            );
        }

        return $this->redirectToRoute('favorites');
    }

    #[Route('/remove-all-favorites', name: 'remove_all_favorites', methods: ['POST'])]
    public function removeAll(Request $request, FavoriteRepository $favoriteRepository, AppUserService $appUserService, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            return $this->rejectInvalidToken($request, $translator);
        }

        $favoriteRepository->deleteAllUserFavorites($appUserService->getUser()->getId());

        return $this->redirectToRoute('favorites');
    }

    private function rejectInvalidToken(Request $request, TranslatorInterface $translator): Response
    {
        $message = $translator->trans('Invalid security token, please try again', [], 'admin');
        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['status' => 'error', 'message' => $message], Response::HTTP_FORBIDDEN);
        }

        $this->addFlash('error', $message);

        return $this->redirectToRoute('favorites');
    }
}
