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

use App\DataMapper\UserMapper;
use App\Enum\ExtensionCategory;
use App\Repository\PluginRepository;
use App\Repository\ThemeRepository;
use App\Repository\UserInfosRepository;
use App\Update\CoreUpdater;
use App\Update\ExtensionCatalog;
use App\Update\UpdateCheckCache;
use App\Update\UpdateException;
use Phyxo\TabSheet\TabSheet;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminUpdateController extends AbstractController
{
    final public const string CSRF_TOKEN_ID = 'core-update';

    private TranslatorInterface $translator;

    protected function setTabsheet(string $section = 'core'): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('core', $this->translator->trans('Phyxo Update', [], 'admin'), $this->generateUrl('admin_update'));
        $tabsheet->add('extensions', $this->translator->trans('Extensions Update', [], 'admin'), $this->generateUrl('admin_update_extensions'));
        $tabsheet->select($section);

        return $tabsheet;
    }

    #[Route('/admin/update', name: 'admin_update', methods: ['GET'])]
    public function core(Request $request, CoreUpdater $coreUpdater, UpdateCheckCache $updateCheckCache, UserMapper $userMapper, TranslatorInterface $translator, string $phyxoWebsite): Response
    {
        if ($request->query->getBoolean('force')) {
            $updateCheckCache->invalidate();

            return $this->redirectToRoute('admin_update');
        }

        $this->translator = $translator;
        $tpl_params = [
            'CORE_VERSION' => $coreUpdater->getCurrentVersion(),
            'DEV_VERSION' => $coreUpdater->isDevelopmentVersion(),
            'upgrades' => [],
            'ACTIVE_MENU' => $this->generateUrl('admin_update'),
            'U_PAGE' => $this->generateUrl('admin_update'),
            'PAGE_TITLE' => $translator->trans('Updates', [], 'admin'),
            'tabsheet' => $this->setTabsheet('core'),
            'U_FORCE_CHECK' => $this->generateUrl('admin_update', ['force' => 1]),
        ];

        if (!$userMapper->isWebmaster()) {
            $tpl_params['errors'][] = $translator->trans('Webmaster status is required.', [], 'admin');

            return $this->render('updates_core.html.twig', $tpl_params);
        }

        if (!$coreUpdater->isDevelopmentVersion()) {
            try {
                $tpl_params['upgrades'] = array_filter($coreUpdater->getAvailableUpgrades());
            } catch (UpdateException $exception) {
                $tpl_params['errors'][] = $exception->getMessage();
            }
        }

        foreach ($tpl_params['upgrades'] as $upgrade) {
            $tpl_params['RELEASE_URLS'][$upgrade->version] = $phyxoWebsite . '/releases/' . $upgrade->version;
        }

        if ($tpl_params['upgrades'] !== []) {
            // the update itself, posted from this page, must run in update mode
            $coreUpdater->enterUpdateMode();
        }

        return $this->render('updates_core.html.twig', $tpl_params);
    }

    #[Route('/admin/update/upgrade', name: 'admin_update_upgrade', methods: ['POST'])]
    public function upgrade(
        Request $request,
        CoreUpdater $coreUpdater,
        UserMapper $userMapper,
        TranslatorInterface $translator,
        PluginRepository $pluginRepository,
        ThemeRepository $themeRepository,
        UserInfosRepository $userInfosRepository,
        TokenStorageInterface $tokenStorage,
        string $defaultTheme,
    ): Response {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_update');
        }

        if (!$userMapper->isWebmaster()) {
            $this->addFlash('error', $translator->trans('Webmaster status is required.', [], 'admin'));

            return $this->redirectToRoute('admin_update');
        }

        try {
            $version = $coreUpdater->findAvailableUpgrade($request->request->getString('version'));
            if ($version === null) {
                throw new UpdateException($translator->trans('This version is not available.', [], 'admin'));
            }

            $coreUpdater->upgrade($version);
        } catch (UpdateException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('admin_update');
        }

        if (!$coreUpdater->isMajorUpgrade($version)) {
            $userMapper->invalidateUserCache(true);
            $this->addFlash('success', $translator->trans('Update complete.', [], 'admin'));

            return $this->redirectToRoute('admin_home');
        }

        // the extensions may not be compatible with the new branch
        $pluginRepository->deactivateNonStandardPlugins();
        $deactivated_themes = [];
        foreach ($themeRepository->findExcept([$defaultTheme]) as $theme) {
            $deactivated_themes[] = $theme->getId();
        }

        $themeRepository->deleteByIds($deactivated_themes);
        if (in_array($userMapper->getDefaultTheme(), $deactivated_themes, true)) {
            $userInfosRepository->updateFieldForUsers('theme', $defaultTheme, [$userMapper->getDefaultUser()->getId()]);
        }

        $this->addFlash('success', $translator->trans('Upgrade complete.', [], 'admin'));
        $tokenStorage->setToken(null);
        $request->getSession()->invalidate();

        return $this->redirectToRoute('admin_home');
    }

    #[Route('/admin/update/extensions', name: 'admin_update_extensions')]
    public function extensions(Request $request, ExtensionCatalog $catalog, UpdateCheckCache $updateCheckCache, TranslatorInterface $translator): Response
    {
        if ($request->query->getBoolean('force')) {
            $updateCheckCache->invalidate();

            return $this->redirectToRoute('admin_update_extensions');
        }

        $this->translator = $translator;
        $tpl_params = [
            'ACTIVE_MENU' => $this->generateUrl('admin_update'),
            'U_PAGE' => $this->generateUrl('admin_update_extensions'),
            'PAGE_TITLE' => $translator->trans('Updates', [], 'admin'),
            'tabsheet' => $this->setTabsheet('extensions'),
            'U_FORCE_CHECK' => $this->generateUrl('admin_update_extensions', ['force' => 1]),
        ];

        try {
            foreach (ExtensionCategory::cases() as $category) {
                $tpl_params['updates'][$category->value] = $catalog->getUpdates($category);
            }
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('updates_ext.html.twig', $tpl_params);
    }
}
