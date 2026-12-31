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

use App\DataMapper\ImageMapper;
use App\Enum\ExtensionCategory;
use App\Kernel;
use App\Repository\AlbumRepository;
use App\Repository\CommentRepository;
use App\Repository\GroupRepository;
use App\Repository\ImageAlbumRepository;
use App\Repository\ImageTagRepository;
use App\Repository\RateRepository;
use App\Repository\TagProposalRepository;
use App\Repository\TagRepository;
use App\Repository\UserRepository;
use App\Services\GalleryUrlGenerator;
use App\Update\CoreUpdater;
use App\Update\ExtensionCatalog;
use App\Update\ExtensionUpdate;
use App\Update\UpdateException;
use Doctrine\DBAL\Connection;
use IntlDateFormatter;
use InvalidArgumentException;
use PDO;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminDashboardController extends AbstractController
{
    public const string ADDRESS_CSRF_TOKEN_ID = 'admin_gallery_address';

    #[Route('/admin/', name: 'admin_home', defaults: ['check_upgrade' => false])]
    #[Route('/admin/check_upgrade', name: 'admin_check_upgrade', defaults: ['check_upgrade' => true])]
    public function index(
        Request $request,
        Conf $conf,
        TranslatorInterface $translator,
        UserRepository $userRepository,
        GroupRepository $groupRepository,
        CoreUpdater $coreUpdater,
        ExtensionCatalog $extensionCatalog,
        AlbumRepository $albumRepository,
        ImageMapper $imageMapper,
        ImageAlbumRepository $imageAlbumRepository,
        CommentRepository $commentRepository,
        RateRepository $rateRepository,
        TagRepository $tagRepository,
        ImageTagRepository $imageTagRepository,
        TagProposalRepository $tagProposalRepository,
        Connection $connection,
        GalleryUrlGenerator $galleryUrlGenerator,
        bool $check_upgrade = false,
    ): Response {
        $tpl_params = [];

        $tpl_params['DEV'] = $coreUpdater->isDevelopmentVersion();

        if ($check_upgrade) {
            $tpl_params = array_merge($tpl_params, $this->checkUpgrades($coreUpdater, $extensionCatalog, $translator));
        }

        $nb_elements = $imageMapper->getRepository()->count([]);
        $nb_tags = $tagRepository->count([]);
        $nb_image_tag = $imageTagRepository->count([]);
        $nb_users = $userRepository->count([]);
        $nb_groups = $groupRepository->count([]);
        $nb_rates = $rateRepository->count([]);

        /** @var PDO $nativeConnection */
        $nativeConnection = $connection->getNativeConnection();

        $tpl_params = array_merge(
            $tpl_params,
            [
                'OS' => PHP_OS,
                'PHP_VERSION' => \PHP_VERSION,
                'SYMFONY_VERSION' => Kernel::VERSION,
                'DB_ENGINE' => $nativeConnection->getAttribute(PDO::ATTR_DRIVER_NAME),
                'DB_VERSION' => $nativeConnection->getAttribute(PDO::ATTR_SERVER_VERSION),
                'DB_ELEMENTS' => $translator->trans('number_of_photos', ['count' => $nb_elements], 'admin'),
                'DB_ALBUMS' => $translator->trans('number_of_albums', ['count' => $albumRepository->count([])], 'admin'),
                'DB_IMAGE_ALBUM' => $translator->trans('number_of_associations', ['count' => $imageAlbumRepository->count([])], 'admin'),
                'DB_TAGS' => $translator->trans('number_of_tags', ['count' => $nb_tags], 'admin'),
                'DB_IMAGE_TAG' => $translator->trans('number_of_associations', ['count' => $nb_image_tag], 'admin'),
                'NB_PENDING_TAGS' => $tagProposalRepository->count([]),
                'U_PENDING_TAGS' => $this->generateUrl('admin_tags_pending'),
                'DB_USERS' => $translator->trans('number_of_users', ['count' => $nb_users], 'admin'),
                'DB_GROUPS' => $translator->trans('number_of_groups', ['count' => $nb_groups], 'admin'),
                'DB_RATES' => $translator->trans('number_of_rates', ['count' => $nb_rates], 'admin'),
                'U_CHECK_UPGRADE' => $this->generateUrl('admin_check_upgrade'),
            ]
        );

        if ($conf['activate_comments']) {
            $nb_comments = $commentRepository->count([]);
            $tpl_params['U_PENDING_COMMENTS'] = $this->generateUrl('admin_comments', ['section' => 'pending']);
            $tpl_params['DB_COMMENTS'] = $translator->trans('number_of_comments', ['count' => $nb_comments], 'admin');
        }

        if ($nb_elements > 0 && $min_date_available = $imageMapper->getRepository()->findMinDateAvailable()) {
            $fmt = new IntlDateFormatter($request->attributes->get('_locale'), IntlDateFormatter::FULL, IntlDateFormatter::NONE);
            $tpl_params['first_added'] = $translator->trans('first photo added on {date}', ['date' => $fmt->format($min_date_available)], 'admin');
        }

        $tpl_params['webmasters'] = $userRepository->findWebmasters();
        $tpl_params['GALLERY_ADDRESS'] = $galleryUrlGenerator->getAddress();
        $tpl_params['GALLERY_ADDRESS_FROM_ENV'] = $galleryUrlGenerator->isDefinedByEnvironment();
        $tpl_params['DETECTED_ADDRESS'] = $request->getSchemeAndHttpHost() . $request->getBasePath();

        $tpl_params['U_UPDATE_EXTENSIONS'] = $this->generateUrl('admin_update_extensions');
        $tpl_params['U_PAGE'] = $this->generateUrl('admin_home');
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_home');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Album', [], 'admin');

        return $this->render('dashboard.html.twig', $tpl_params);
    }

    #[Route('/admin/gallery_address', name: 'admin_gallery_address', methods: ['POST'])]
    #[IsGranted('ROLE_WEBMASTER')]
    public function saveGalleryAddress(Request $request, GalleryUrlGenerator $galleryUrlGenerator, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid(self::ADDRESS_CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_home');
        }

        try {
            $galleryUrlGenerator->saveAddress($request->request->getString('address'));
            $this->addFlash('success', $translator->trans('The address of the gallery has been saved.', [], 'admin'));
        } catch (InvalidArgumentException) {
            $this->addFlash('error', $translator->trans('The address of the gallery is not valid.', [], 'admin'));
        }

        return $this->redirectToRoute('admin_home');
    }

    /**
     * @return array{NEED_CORE_UPDATE: bool, NEED_EXTENSIONS_UPDATE: bool}
     */
    private function checkUpgrades(CoreUpdater $coreUpdater, ExtensionCatalog $extensionCatalog, TranslatorInterface $translator): array
    {
        $needs = ['NEED_CORE_UPDATE' => false, 'NEED_EXTENSIONS_UPDATE' => false];

        if ($coreUpdater->isDevelopmentVersion()) {
            $this->addFlash('info', $translator->trans('You are running on development sources, no check possible.', [], 'admin'));
        } else {
            try {
                if (array_filter($coreUpdater->getAvailableUpgrades()) !== []) {
                    $needs['NEED_CORE_UPDATE'] = true;
                } else {
                    $this->addFlash('success', $translator->trans('You are running the latest version of Phyxo.', [], 'admin'));
                }
            } catch (UpdateException) {
                $this->addFlash('error', $translator->trans('Unable to check for upgrade.', [], 'admin'));
            }
        }

        try {
            foreach (ExtensionCategory::cases() as $category) {
                if (array_filter($extensionCatalog->getUpdates($category), fn (ExtensionUpdate $update): bool => !$update->ignored) !== []) {
                    $needs['NEED_EXTENSIONS_UPDATE'] = true;
                    break;
                }
            }
        } catch (UpdateException) {
            $this->addFlash('error', $translator->trans('Unable to reach the extensions site.', [], 'admin'));
        }

        return $needs;
    }
}
