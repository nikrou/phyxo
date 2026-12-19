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
use App\Enum\ExtensionType;
use App\Repository\UserInfosRepository;
use App\Services\ExtensionSettingsManager;
use App\Update\ExtensionCatalog;
use App\Update\ExtensionServer;
use App\Update\UpdateCheckCache;
use App\Update\UpdateException;
use App\Utils\DirectoryManager;
use DateTime;
use Exception;
use Phyxo\Conf;
use Phyxo\TabSheet\TabSheet;
use Phyxo\Theme\Themes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\MimeTypeGuesserInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminThemesController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'theme-action';
    private const array ACTION_MESSAGES = [
        'activate' => 'Theme {theme} has been activated',
        'deactivate' => 'Theme {theme} has been deactivated',
        'delete' => 'Theme {theme} has been deleted',
        'set_default' => '{theme} is now the default theme',
    ];

    private TranslatorInterface $translator;

    protected function setTabsheet(string $section = 'installed'): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('installed', $this->translator->trans('Installed Themes', [], 'admin'), $this->generateUrl('admin_themes_installed'), 'fa-paint-brush');
        $tabsheet->add('update', $this->translator->trans('Check for updates', [], 'admin'), $this->generateUrl('admin_themes_update'), 'fa-refresh');
        $tabsheet->add('new', $this->translator->trans('Add New Theme', [], 'admin'), $this->generateUrl('admin_themes_new'), 'fa-plus-circle');
        $tabsheet->select($section);

        return $tabsheet;
    }

    #[Route('/admin/themes', name: 'admin_themes_installed')]
    public function installed(Themes $themes, UserMapper $userMapper, TranslatorInterface $translator): Response
    {
        $this->translator = $translator;
        $default_theme = $userMapper->getDefaultTheme();
        $db_themes = $themes->getDbThemes();

        $themes_by_state = ['active' => [], 'inactive' => []];
        foreach ($themes->getFsThemes() as $theme_id => $fs_theme) {
            $theme_id = (string) $theme_id;
            $theme = [
                'id' => $theme_id,
                'name' => $fs_theme['name'],
                'visit_url' => $fs_theme['uri'],
                'version' => $fs_theme['version'],
                'screenshot' => $fs_theme['screenshot'] ?? null,
                'is_default' => $theme_id === $default_theme,
                'settings_url' => $fs_theme['admin_uri'] ? $this->generateUrl('admin_theme', ['theme' => $theme_id]) : '',
                'refusal' => '',
            ];

            if (isset($db_themes[$theme_id])) {
                if ($theme['is_default']) {
                    $theme['refusal'] = $translator->trans('Impossible to deactivate the default theme.', [], 'admin');
                } elseif (count($db_themes) <= 1) {
                    $theme['refusal'] = $translator->trans('Impossible to deactivate this theme, you need at least one theme.', [], 'admin');
                }

                $themes_by_state['active'][] = $theme;

                continue;
            }

            $missing_parent = $themes->missingParentTheme($theme_id);
            if (isset($fs_theme['activable']) && !$fs_theme['activable']) {
                $theme['refusal'] = $translator->trans('This theme was not designed to be directly activated', [], 'admin');
            } elseif ($missing_parent !== null) {
                $theme['refusal'] = $translator->trans('Impossible to activate this theme, the parent theme is missing: {theme}', ['theme' => $missing_parent], 'admin');
            }

            $children = $themes->getChildrenThemes($theme_id);
            $theme['delete_refusal'] = $children === []
                ? ''
                : $translator->trans('Impossible to delete this theme. Other themes depends on it: {themes}', ['themes' => implode(', ', $children)], 'admin');

            $themes_by_state['inactive'][] = $theme;
        }

        foreach ($themes_by_state as &$state_themes) {
            usort($state_themes, static fn (array $a, array $b): int => [$b['is_default'], mb_strtolower((string) $a['name'])] <=> [$a['is_default'], mb_strtolower((string) $b['name'])]);
        }
        unset($state_themes);

        return $this->render('themes_installed.html.twig', [
            'themes_by_state' => array_filter($themes_by_state),
            'U_PAGE' => $this->generateUrl('admin_themes_installed'),
            'PAGE_TITLE' => $translator->trans('Themes', [], 'admin'),
            'tabsheet' => $this->setTabsheet('installed'),
            'ACTIVE_MENU' => $this->generateUrl('admin_themes_installed'),
        ]);
    }

    #[Route(
        '/admin/themes/{action}/{theme}',
        name: 'admin_themes_action',
        requirements: ['action' => 'activate|deactivate|delete|set_default', 'theme' => '[^/]+'],
        methods: ['POST']
    )]
    public function action(
        Request $request,
        string $theme,
        string $action,
        Themes $themes,
        UserMapper $userMapper,
        UserInfosRepository $userInfosRepository,
        DirectoryManager $directoryManager,
        TranslatorInterface $translator,
        string $themesDir,
        string $publicThemesDir,
        Filesystem $fs,
        Conf $conf,
    ): Response {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_themes_installed');
        }

        if (!$userMapper->isWebmaster()) {
            $this->addFlash('error', $translator->trans('Webmaster status is required.', [], 'admin'));

            return $this->redirectToRoute('admin_themes_installed');
        }

        $name = $themes->getFsThemes()[$theme]['name'] ?? $theme;

        if ($action === 'set_default') {
            if (!isset($themes->getDbThemes()[$theme])) {
                $error = 'The theme must be activated first.';
            } else {
                $users_of_default_theme = [];
                foreach ($userInfosRepository->findBy(['theme' => $userMapper->getDefaultTheme()]) as $user) {
                    $users_of_default_theme[] = $user->getUser()->getId();
                }

                $userInfosRepository->updateFieldForUsers('theme', $theme, $users_of_default_theme);
                $error = '';
            }
        } else {
            $error = $themes->performAction($action, $theme);
            if ($action === 'delete' && $error === '') {
                ExtensionSettingsManager::deleteFromConf($conf, ExtensionType::THEME, $theme);
            }

            if ($action === 'activate' && $error === '' && is_dir($originDir = $themesDir . '/' . $theme . '/build')) {
                try {
                    $targetDir = $publicThemesDir . '/' . $theme;
                    $fs->remove($targetDir);
                    $directoryManager->relativeSymlinkWithFallback($originDir, $targetDir);
                } catch (Exception $e) {
                    $error = 'Cannot copy web theme assets: ' . $e->getMessage();
                }
            }
        }

        if ($error === '') {
            $this->addFlash('success', $translator->trans(self::ACTION_MESSAGES[$action], ['theme' => $name], 'admin'));
        } else {
            $this->addFlash('error', $translator->trans($error, [], 'admin'));
        }

        return $this->redirectToRoute('admin_themes_installed');
    }

    #[Route('/admin/themes/screenshot/{theme}', name: 'admin_theme_screenshot')]
    public function screenshot(string $theme, string $themesDir, MimeTypeGuesserInterface $mimeTypeGuesser): Response
    {
        $path = sprintf('%s/%s/screenshot.png', $themesDir, $theme);
        if (!is_readable($path)) {
            return new Response('screenshot not found', Response::HTTP_NOT_FOUND);
        }

        $response = new BinaryFileResponse($path);
        $etag = md5_file($path);
        if ($etag !== false) {
            $response->setEtag($etag);
        }

        $mtime = filemtime($path);
        if ($mtime !== false) {
            $response->setLastModified(new DateTime()->setTimestamp($mtime));
        }
        $response->setMaxAge(3600);
        $response->setPublic();

        $response->headers->set('Content-Type', $mimeTypeGuesser->guessMimeType($path));

        return $response;
    }

    #[Route('/admin/themes/update', name: 'admin_themes_update')]
    public function update(Request $request, ExtensionCatalog $catalog, UpdateCheckCache $updateCheckCache, TranslatorInterface $translator): Response
    {
        if ($request->query->getBoolean('force')) {
            $updateCheckCache->invalidate();

            return $this->redirectToRoute('admin_themes_update');
        }

        $this->translator = $translator;
        $tpl_params = [
            'U_PAGE' => $this->generateUrl('admin_themes_update'),
            'PAGE_TITLE' => $translator->trans('Themes', [], 'admin'),
            'tabsheet' => $this->setTabsheet('update'),
            'ACTIVE_MENU' => $this->generateUrl('admin_themes_installed'),
            'U_FORCE_CHECK' => $this->generateUrl('admin_themes_update', ['force' => 1]),
        ];

        try {
            $tpl_params['updates'] = $catalog->getUpdates(ExtensionCategory::THEMES);
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('themes_update.html.twig', $tpl_params);
    }

    #[Route('/admin/themes/new', name: 'admin_themes_new')]
    public function new(ExtensionCatalog $catalog, ExtensionServer $extensionServer, TranslatorInterface $translator): Response
    {
        $this->translator = $translator;
        $tpl_params = [
            'themes' => [],
            'default_screenshot' => 'admin/theme/images/missing_screenshot.png',
            'U_PAGE' => $this->generateUrl('admin_themes_new'),
            'PAGE_TITLE' => $translator->trans('Themes', [], 'admin'),
            'tabsheet' => $this->setTabsheet('new'),
            'ACTIVE_MENU' => $this->generateUrl('admin_themes_installed'),
        ];

        try {
            foreach ($catalog->getNewExtensions(ExtensionCategory::THEMES) as $revision) {
                $tpl_params['themes'][] = [
                    'name' => $revision->extensionName,
                    'thumbnail' => $extensionServer->getUploadUrl($revision->extensionId, 'thumbnail.jpg'),
                    'screenshot' => $extensionServer->getUploadUrl($revision->extensionId, 'screenshot.jpg'),
                    'revision_id' => $revision->revisionId,
                ];
            }
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('themes_new.html.twig', $tpl_params);
    }
}
