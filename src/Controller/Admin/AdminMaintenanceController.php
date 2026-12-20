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

use App\DataMapper\AlbumMapper;
use App\DataMapper\RateMapper;
use App\DataMapper\TagMapper;
use App\DataMapper\UserMapper;
use App\Doctrine\Migrations\DatabaseMigrator;
use App\Enum\ConfEnum;
use App\Enum\ImageSizeType;
use App\Repository\HistoryRepository;
use App\Repository\HistorySummaryRepository;
use App\Repository\SearchRepository;
use App\Repository\UserFeedRepository;
use App\Services\AlbumVirtualizer;
use App\Services\DerivativeService;
use App\Update\ObsoleteFileRemover;
use Phyxo\Conf;
use Phyxo\Image\ImageStandardParams;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsCsrfTokenValid(self::CSRF_TOKEN_ID, methods: ['POST'])]
class AdminMaintenanceController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'maintenance';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[Route('/admin/maintenance', name: 'admin_maintenance', methods: ['GET'])]
    public function index(Conf $conf, ImageStandardParams $imageStandardParams): Response
    {
        $derivativeTypes = [];
        foreach ($imageStandardParams->getDefinedTypeMap() as $standardParams) {
            $derivativeTypes[] = $standardParams->type->value;
        }

        $derivativeTypes[] = ImageSizeType::CUSTOM->value;

        return $this->render('maintenance.html.twig', [
            'ACTIVE_MENU' => $this->generateUrl('admin_maintenance'),
            'U_PAGE' => $this->generateUrl('admin_maintenance'),
            'PAGE_TITLE' => $this->translator->trans('Maintenance', [], 'admin'),
            'gallery_locked' => (bool) $conf['gallery_locked'],
            'derivative_types' => $derivativeTypes,
        ]);
    }

    #[Route('/admin/maintenance/lock-gallery', name: 'admin_maintenance_lock_gallery', methods: ['POST'])]
    public function lockGallery(Conf $conf): Response
    {
        $conf->addOrUpdateParam('gallery_locked', true, ConfEnum::BOOLEAN);

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/unlock-gallery', name: 'admin_maintenance_unlock_gallery', methods: ['POST'])]
    public function unlockGallery(Conf $conf): Response
    {
        $conf->addOrUpdateParam('gallery_locked', false, ConfEnum::BOOLEAN);

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/albums', name: 'admin_maintenance_albums', methods: ['POST'])]
    public function updateAlbums(AlbumMapper $albumMapper, UserMapper $userMapper): Response
    {
        $albumMapper->updateUppercats();
        $albumMapper->updateAlbums();
        $albumMapper->updateGlobalRank();
        $userMapper->invalidateUserCache(true);

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/albums/virtualize', name: 'admin_maintenance_albums_virtualize', methods: ['POST'])]
    public function virtualizeAlbums(AlbumVirtualizer $albumVirtualizer): Response
    {
        $albumVirtualizer->virtualizeAll();
        $this->addFlash('success', $this->translator->trans('All albums were virtualized.', [], 'admin'));

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/images', name: 'admin_maintenance_images', methods: ['POST'])]
    public function updateImages(RateMapper $rateMapper, UserMapper $userMapper): Response
    {
        $rateMapper->updateRatingScore();
        $userMapper->invalidateUserCache();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/configuration', name: 'admin_maintenance_configuration', methods: ['POST'])]
    public function fixConfiguration(Conf $conf): Response
    {
        $conf->addOrUpdateParam('order_by', $conf['order_by'], ConfEnum::JSON);
        $conf->addOrUpdateParam('order_by_inside_category', $conf['order_by_inside_category'], ConfEnum::JSON);
        $this->addFlash('success', $this->translator->trans('Database configuration has been fixed.', [], 'admin'));

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/database', name: 'admin_maintenance_database', methods: ['POST'])]
    public function migrateDatabase(DatabaseMigrator $databaseMigrator): Response
    {
        $databaseMigrator->migrate();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/obsolete-files', name: 'admin_maintenance_obsolete_files', methods: ['POST'])]
    public function removeObsoleteFiles(ObsoleteFileRemover $obsoleteFileRemover): Response
    {
        $counts = $obsoleteFileRemover->remove();

        if ($counts['removed'] > 0) {
            $this->addFlash('success', $this->translator->trans('All old files ({count}) have been removed.', ['count' => $counts['removed']], 'admin'));
        }

        if ($counts['failed'] > 0) {
            $this->addFlash('error', $this->translator->trans('Some files ({count}) could have not be removed.', ['count' => $counts['failed']], 'admin'));
        }

        if ($counts === ['removed' => 0, 'failed' => 0]) {
            $this->addFlash('info', $this->translator->trans('No obsolete file to remove.', [], 'admin'));
        }

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/app-cache', name: 'admin_maintenance_app_cache', methods: ['POST'])]
    public function clearApplicationCache(KernelInterface $kernel): Response
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        // without warmup: building the cache would take longer than a request may last, the next request builds it
        $exitCode = $application->run(new ArrayInput(['command' => 'cache:clear', '--no-warmup' => true]), new NullOutput());

        if ($exitCode === Command::SUCCESS) {
            $this->addFlash('success', $this->translator->trans('Application cache has been clear.', [], 'admin'));
        } else {
            $this->addFlash('error', $this->translator->trans('The application cache cannot be cleared.', [], 'admin'));
        }

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/user-cache', name: 'admin_maintenance_user_cache', methods: ['POST'])]
    public function invalidateUserCache(UserMapper $userMapper): Response
    {
        $userMapper->invalidateUserCache();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/orphan-tags', name: 'admin_maintenance_orphan_tags', methods: ['POST'])]
    public function deleteOrphanTags(TagMapper $tagMapper): Response
    {
        $tagMapper->deleteOrphanTags();
        $this->addFlash('success', $this->translator->trans('Orphan tags deleted', [], 'admin'));

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/history-detail', name: 'admin_maintenance_history_detail', methods: ['POST'])]
    public function purgeHistoryDetail(HistoryRepository $historyRepository): Response
    {
        $historyRepository->deleteAll();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/history-summary', name: 'admin_maintenance_history_summary', methods: ['POST'])]
    public function purgeHistorySummary(HistorySummaryRepository $historySummaryRepository): Response
    {
        $historySummaryRepository->deleteAll();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/feeds', name: 'admin_maintenance_feeds', methods: ['POST'])]
    public function purgeUnusedFeeds(UserFeedRepository $userFeedRepository): Response
    {
        $userFeedRepository->deleteUserFeedNotChecked();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route('/admin/maintenance/search', name: 'admin_maintenance_search', methods: ['POST'])]
    public function purgeSearchHistory(SearchRepository $searchRepository): Response
    {
        $searchRepository->purge();

        return $this->redirectToRoute('admin_maintenance');
    }

    #[Route(
        '/admin/maintenance/derivatives/{type}',
        name: 'admin_maintenance_derivatives',
        requirements: ['type' => new EnumRequirement(ImageSizeType::class)],
        methods: ['POST']
    )]
    public function purgeDerivatives(ImageSizeType $type, DerivativeService $derivativeService): Response
    {
        $derivativeService->clearCache([$type], ImageSizeType::getAllTypes());
        $this->addFlash('success', $this->translator->trans('Image cache for size "%type%" has been clear.', ['%type%' => $type->value], 'admin'));

        return $this->redirectToRoute('admin_maintenance');
    }
}
