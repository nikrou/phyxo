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
use App\Enum\ExtensionStateType;
use App\Enum\ExtensionType;
use App\Services\ExtensionSettingsManager;
use Exception;
use LogicException;
use Phyxo\Conf;
use Phyxo\Plugin\Plugins;
use Phyxo\TabSheet\TabSheet;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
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
    public function installed(Plugins $plugins, ExtensionSettingsManager $extensionSettingsManager, Conf $conf, ParameterBagInterface $params, TranslatorInterface $translator): Response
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
            $plugins->setExtensionsURL($this->getStringParameter($params, 'pem_url'));
            $incompatible_plugins = $plugins->getIncompatiblePlugins($conf['pem_plugins_category'], $this->getStringParameter($params, 'core_version'));
        } catch (Exception) {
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
            if ($error === '') {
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

    #[Route('/admin/plugins/install/{revision}', name: 'admin_plugins_install', requirements: ['revision' => '\d+'])]
    public function install(int $revision, Plugins $plugins, ParameterBagInterface $params, UserMapper $userMapper, TranslatorInterface $translator): Response
    {
        if (!$userMapper->isWebmaster()) {
            $this->addFlash('error', $translator->trans('Webmaster status is required.', [], 'admin'));

            return $this->redirectToRoute('admin_plugins_new');
        }

        $plugins->setExtensionsURL($this->getStringParameter($params, 'pem_url'));

        try {
            $plugins->extractPluginFiles('install', $revision);
            $this->addFlash('success', $translator->trans('Plugin has been successfully installed', [], 'admin'));

            return $this->redirectToRoute('admin_plugins_installed');
        } catch (Exception $exception) {
            $this->addFlash('error', $translator->trans($exception->getMessage(), [], 'admin'));

            return $this->redirectToRoute('admin_plugins_new');
        }
    }

    #[Route('/admin/plugins/new', name: 'admin_plugins_new')]
    public function new(
        UserMapper $userMapper,
        Plugins $plugins,
        Conf $conf,
        ParameterBagInterface $params,
        TranslatorInterface $translator,
        CsrfTokenManagerInterface $tokenManager,
    ): Response {
        $tpl_params = [];
        $this->translator = $translator;

        $plugins->setExtensionsURL($this->getStringParameter($params, 'pem_url'));

        foreach ($plugins->getServerPlugins($conf['pem_plugins_category'], $this->getStringParameter($params, 'core_version'), $new = true) as $plugin) {
            $ext_desc = trim((string) $plugin['extension_description'], " \n\r");
            [$small_desc] = explode("\n", wordwrap($ext_desc, 200));

            $tpl_params['plugins'][] = [
                'ID' => $plugin['extension_id'],
                'EXT_NAME' => $plugin['extension_name'],
                'EXT_URL' => $this->getStringParameter($params, 'pem_url') . '/extension_view.php?eid=' . $plugin['extension_id'],
                'SMALL_DESC' => trim($small_desc, " \r\n"),
                'BIG_DESC' => $ext_desc,
                'VERSION' => $plugin['revision_name'],
                'REVISION_DATE' => preg_replace('/[^0-9]/', '', (string) $plugin['revision_date']),
                'AUTHOR' => $plugin['author_name'],
                'DOWNLOADS' => $plugin['extension_nb_downloads'],
                'URL_DOWNLOAD' => $plugin['download_url'] . '&amp;origin=phyxo_download',
                'install' => $this->generateUrl('admin_plugins_install', ['revision' => $plugin['revision_id']]),
            ];
        }

        $tpl_params['csrf_token'] = $tokenManager->getToken('authenticate');
        $tpl_params['ws'] = $this->generateUrl('ws');
        $tpl_params['U_PAGE'] = $this->generateUrl('admin_plugins_new');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Plugins', [], 'admin');
        $tpl_params['EXT_TYPE'] = 'plugins';
        $tpl_params['tabsheet'] = $this->setTabsheet('new');

        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_plugins_installed');

        return $this->render('plugins_new.html.twig', $tpl_params);
    }

    #[Route('/admin/plugins/update', name: 'admin_plugins_update')]
    public function update(
        UserMapper $userMapper,
        Plugins $plugins,
        Conf $conf,
        CsrfTokenManagerInterface $csrfTokenManager,
        ParameterBagInterface $params,
        TranslatorInterface $translator,
    ): Response {
        $tpl_params = [];
        $this->translator = $translator;

        if (!$userMapper->isWebmaster()) {
            $this->addFlash('error', $translator->trans('Webmaster status is required.', [], 'admin'));

            return $this->redirectToRoute('admin_languages_new');
        }

        $tpl_params['SHOW_RESET'] = 0;
        if (!empty($conf['updates_ignored'])) {
            $updates_ignored = $conf['updates_ignored'];
        } else {
            $updates_ignored = ['plugins' => [], 'themes' => [], 'languages' => []];
        }

        $plugins->setExtensionsURL($this->getStringParameter($params, 'pem_url'));

        $server_plugins = $plugins->getServerPlugins($conf['pem_plugins_category'], $this->getStringParameter($params, 'core_version'), $new = false);
        $tpl_params['update_plugins'] = [];

        if ($server_plugins !== []) {
            foreach ($plugins->getFsPlugins() as $extension_id => $fs_extension) {
                if (!isset($fs_extension['extension']) || !isset($server_plugins[$fs_extension['extension']])) {
                    continue;
                }

                $extension_info = $server_plugins[$fs_extension['extension']];

                if (!version_compare($fs_extension['version'], $extension_info['revision_name'], '>=')) {
                    $tpl_params['update_plugins'][] = [
                        'ID' => $extension_info['extension_id'],
                        'REVISION_ID' => $extension_info['revision_id'],
                        'EXT_ID' => $extension_id,
                        'EXT_NAME' => $fs_extension['name'],
                        'EXT_URL' => $this->getStringParameter($params, 'pem_url') . '/extension_view.php?eid=' . $extension_info['extension_id'],
                        'EXT_DESC' => trim((string) $extension_info['extension_description'], " \n\r"),
                        'REV_DESC' => trim((string) $extension_info['revision_description'], " \n\r"),
                        'CURRENT_VERSION' => $fs_extension['version'],
                        'NEW_VERSION' => $extension_info['revision_name'],
                        'AUTHOR' => $extension_info['author_name'],
                        'DOWNLOADS' => $extension_info['extension_nb_downloads'],
                        'URL_DOWNLOAD' => $extension_info['download_url'] . '&amp;origin=phyxo',
                        'IGNORED' => in_array($extension_id, $updates_ignored['plugins']),
                    ];
                }
            }

            if (!empty($updates_ignored['plugins'])) {
                $tpl_params['SHOW_RESET'] = is_countable($updates_ignored['plugins']) ? count($updates_ignored['plugins']) : 0;
            }
        }

        $tpl_params['ws'] = $this->generateUrl('ws');
        $tpl_params['EXT_TYPE'] = 'plugins';
        $tpl_params['csrf_token'] = $csrfTokenManager->getToken('authenticate');
        $tpl_params['U_PAGE'] = $this->generateUrl('admin_plugins_update');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Plugins', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('update');

        $tpl_params['INSTALL_URL'] = $this->generateUrl('admin_plugins_installed');
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_plugins_installed');

        return $this->render('plugins_update.html.twig', $tpl_params);
    }

    private function getStringParameter(ParameterBagInterface $params, string $name): string
    {
        $value = $params->get($name);
        if (!is_string($value)) {
            throw new LogicException(sprintf('Parameter "%s" must be a string.', $name));
        }

        return $value;
    }
}
