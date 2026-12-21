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
use App\Enum\ExtensionStateType;
use App\Enum\ExtensionType;
use App\Services\ExtensionSettingsManager;
use App\Update\ExtensionCatalog;
use App\Update\UpdateCheckCache;
use App\Update\UpdateException;
use Phyxo\Plugin\Plugins;
use Phyxo\TabSheet\TabSheet;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminPluginsController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'plugin-action';
    private const string NOT_INSTALLED = 'uninstalled';
    private const array LIST_STATES = ['active', 'inactive', self::NOT_INSTALLED, 'missing'];
    private const array ACTION_MESSAGES = [
        'activate' => 'Plugin {plugin} has been activated',
        'deactivate' => 'Plugin {plugin} has been deactivated',
        'uninstall' => 'Plugin {plugin} has been uninstalled',
        'restore' => 'Plugin {plugin} has been restored',
        'delete' => 'Plugin {plugin} has been deleted',
    ];

    private TranslatorInterface $translator;

    protected function setTabsheet(string $section = 'installed'): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('installed', $this->translator->trans('Plugin list', [], 'admin'), $this->generateUrl('admin_plugins_installed'), 'fa-sliders');
        $tabsheet->add('update', $this->translator->trans('Check for updates', [], 'admin'), $this->generateUrl('admin_plugins_update'), 'fa-refresh');
        $tabsheet->add('new', $this->translator->trans('Other plugins', [], 'admin'), $this->generateUrl('admin_plugins_new'), 'fa-plus-circle');
        $tabsheet->select($section);

        return $tabsheet;
    }

    #[Route('/admin/plugins', name: 'admin_plugins_installed')]
    public function installed(Plugins $plugins, ExtensionSettingsManager $extensionSettingsManager, ExtensionCatalog $catalog, TranslatorInterface $translator): Response
    {
        $this->translator = $translator;

        $plugins_by_state = array_fill_keys(self::LIST_STATES, []);
        foreach ($plugins->getFsPlugins() as $plugin_id => $fs_plugin) {
            $db_plugin = $plugins->getDbPlugins()[$plugin_id] ?? null;
            $state = $db_plugin === null ? self::NOT_INSTALLED : $db_plugin->getState()->value;
            $plugins_by_state[$state][] = [
                'id' => $plugin_id,
                'name' => $fs_plugin['name'],
                'version' => $fs_plugin['version'],
                'description' => $fs_plugin['description'],
                'author' => $fs_plugin['author'],
                'author_url' => $fs_plugin['author_uri'] ?? '',
                'visit_url' => $fs_plugin['uri'],
                'settings_url' => $db_plugin !== null && $extensionSettingsManager->hasSettings(ExtensionType::PLUGIN, (string) $plugin_id)
                    ? $this->generateUrl('admin_plugin', ['plugin' => $plugin_id])
                    : '',
            ];
        }

        foreach (array_diff_key($plugins->getDbPlugins(), $plugins->getFsPlugins()) as $plugin_id => $db_plugin) {
            $plugins_by_state[ExtensionStateType::MISSING->value][] = [
                'id' => $plugin_id,
                'name' => $plugin_id,
                'version' => $db_plugin->getVersion(),
                'description' => $translator->trans('Error! This plugin is missing but it is installed! Uninstall it now.', [], 'admin'),
                'author' => '',
                'author_url' => '',
                'visit_url' => '',
                'settings_url' => '',
            ];
        }

        $incompatible_plugins = [];
        try {
            $incompatible_plugins = $catalog->getPluginsNotPublishedForThisVersion();
        } catch (UpdateException) {
            // the extensions site cannot be reached: the compatibility is unknown
        }

        return $this->render('plugins_installed.html.twig', [
            'plugins_by_state' => array_filter($plugins_by_state),
            'incompatible_plugins' => $incompatible_plugins,
            'U_PAGE' => $this->generateUrl('admin_plugins_installed'),
            'PAGE_TITLE' => $translator->trans('Plugins', [], 'admin'),
            'tabsheet' => $this->setTabsheet('installed'),
            'ACTIVE_MENU' => $this->generateUrl('admin_plugins_installed'),
        ]);
    }

    #[Route(
        '/admin/plugins/{action}/{plugin}',
        name: 'admin_plugins_action',
        requirements: ['action' => 'activate|deactivate|uninstall|restore|delete', 'plugin' => '[^/]+'],
        methods: ['POST']
    )]
    public function action(Request $request, string $action, string $plugin, Plugins $plugins, UserMapper $userMapper, TranslatorInterface $translator): Response
    {
        if ($this->checkActionRequest($request, $userMapper, $translator)) {
            $error = $plugins->performAction($action, $plugin);
            if ($error === null) {
                $this->addFlash('success', $translator->trans(self::ACTION_MESSAGES[$action], ['plugin' => $plugin], 'admin'));
            } else {
                $this->addFlash('error', $error);
            }
        }

        return $this->redirectToRoute('admin_plugins_installed');
    }

    #[Route('/admin/plugins/deactivate-all', name: 'admin_plugins_deactivate_all', methods: ['POST'])]
    public function deactivateAll(Request $request, Plugins $plugins, UserMapper $userMapper, TranslatorInterface $translator): Response
    {
        if ($this->checkActionRequest($request, $userMapper, $translator)) {
            foreach (array_keys($plugins->getDbPlugins(ExtensionStateType::ACTIVE)) as $plugin_id) {
                $plugins->performAction('deactivate', (string) $plugin_id);
            }
            $this->addFlash('success', $translator->trans('All plugins have been deactivated', [], 'admin'));
        }

        return $this->redirectToRoute('admin_plugins_installed');
    }

    private function checkActionRequest(Request $request, UserMapper $userMapper, TranslatorInterface $translator): bool
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return false;
        }

        if (!$userMapper->isWebmaster()) {
            $this->addFlash('error', $translator->trans('Webmaster status is required.', [], 'admin'));

            return false;
        }

        return true;
    }

    #[Route('/admin/plugins/update', name: 'admin_plugins_update')]
    public function update(Request $request, ExtensionCatalog $catalog, UpdateCheckCache $updateCheckCache, TranslatorInterface $translator): Response
    {
        if ($request->query->getBoolean('force')) {
            $updateCheckCache->invalidate();

            return $this->redirectToRoute('admin_plugins_update');
        }

        $this->translator = $translator;
        $tpl_params = [
            'U_PAGE' => $this->generateUrl('admin_plugins_update'),
            'PAGE_TITLE' => $translator->trans('Plugins', [], 'admin'),
            'tabsheet' => $this->setTabsheet('update'),
            'ACTIVE_MENU' => $this->generateUrl('admin_plugins_installed'),
            'U_FORCE_CHECK' => $this->generateUrl('admin_plugins_update', ['force' => 1]),
        ];

        try {
            $tpl_params['updates'] = $catalog->getUpdates(ExtensionCategory::PLUGINS);
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('plugins_update.html.twig', $tpl_params);
    }

    #[Route('/admin/plugins/new', name: 'admin_plugins_new')]
    public function new(ExtensionCatalog $catalog, TranslatorInterface $translator): Response
    {
        $this->translator = $translator;
        $tpl_params = [
            'U_PAGE' => $this->generateUrl('admin_plugins_new'),
            'PAGE_TITLE' => $translator->trans('Plugins', [], 'admin'),
            'tabsheet' => $this->setTabsheet('new'),
            'ACTIVE_MENU' => $this->generateUrl('admin_plugins_installed'),
        ];

        try {
            foreach ($catalog->getNewExtensions(ExtensionCategory::PLUGINS) as $revision) {
                [$small_desc] = explode("\n", wordwrap($revision->extensionDescription, 200));

                $tpl_params['plugins'][] = [
                    'ID' => $revision->extensionId,
                    'EXT_NAME' => $revision->extensionName,
                    'EXT_URL' => $revision->extensionUrl,
                    'SMALL_DESC' => trim($small_desc),
                    'BIG_DESC' => $revision->extensionDescription,
                    'VERSION' => $revision->revisionName,
                    'AUTHOR' => $revision->authorName,
                    'DOWNLOADS' => $revision->downloads,
                    'URL_DOWNLOAD' => $revision->downloadUrl . '&origin=phyxo_download',
                    'REVISION_ID' => $revision->revisionId,
                ];
            }
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('plugins_new.html.twig', $tpl_params);
    }
}
