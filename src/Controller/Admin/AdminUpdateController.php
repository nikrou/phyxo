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
use App\Repository\PluginRepository;
use Exception;
use LogicException;
use Phyxo\Language\Languages;
use Phyxo\Plugin\Plugins;
use Phyxo\TabSheet\TabSheet;
use Phyxo\Theme\Themes;
use Phyxo\Update\Updates;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminUpdateController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'core-update';

    private TranslatorInterface $translator;

    protected function setTabsheet(string $section = 'core'): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('core', $this->translator->trans('Phyxo Update', [], 'admin'), $this->generateUrl('admin_update'));
        $tabsheet->add('extensions', $this->translator->trans('Extensions Update', [], 'admin'), $this->generateUrl('admin_update_extensions'));
        $tabsheet->select($section);

        return $tabsheet;
    }

    private function getStringParameter(ParameterBagInterface $params, string $name): string
    {
        $value = $params->get($name);
        if (!is_string($value)) {
            throw new LogicException(sprintf('Parameter "%s" must be a string.', $name));
        }

        return $value;
    }

    #[Route('/admin/update/{step}/{version}', name: 'admin_update', defaults: ['step' => 0, 'version' => null], requirements: ['step' => '\d+'])]
    public function core(
        Request $request,
        UserMapper $userMapper,
        ParameterBagInterface $params,
        TranslatorInterface $translator,
        PluginRepository $pluginRepository,
        Plugins $plugins,
        Themes $themes,
        Languages $languages,
        ?string $version = null,
        int $step = 0,
    ): Response {
        if ($request->isMethod('POST') && !$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_update');
        }

        $tpl_params = [];

        $tpl_params['missing'] = ['plugins' => '', 'themes' => '', 'languages' => ''];
        $this->translator = $translator;

        /*
        STEP:
        0 = check is needed. If version is latest or check fail, we stay on step 0
        1 = new version on same branch AND new branch are available => user may choose upgrade.
        2 = upgrade on same branch
        3 = upgrade on different branch
         */
        $upgrade_to = $version;
        $core_version = $this->getStringParameter($params, 'core_version');
        $root_project_dir = $this->getStringParameter($params, 'root_project_dir');
        $cache_dir = $this->getStringParameter($params, 'cache_dir');
        $update_mode = $this->getStringParameter($params, 'update_mode');
        $obsolete_file = $this->getStringParameter($params, 'install_dir') . '/obsolete.list';

        // +-----------------------------------------------------------------------+
        // |                                Step 0                                 |
        // +-----------------------------------------------------------------------+
        $updater = new Updates($userMapper, $core_version, $plugins, $themes, $languages);
        $updater->setUpdateUrl($this->getStringParameter($params, 'update_url'));

        if ($step === 0) {
            $tpl_params['CHECK_VERSION'] = false;
            $tpl_params['DEV_VERSION'] = false;

            if (preg_match('/.*-dev$/', $core_version, $matches)) {
                $tpl_params['DEV_VERSION'] = true;
            } elseif (preg_match('/(\d+\.\d+)\.(\d+)/', $core_version, $matches)) {
                try {
                    $all_versions = $updater->getAllVersions();
                    $tpl_params['CHECK_VERSION'] = true;
                    $last_version = trim((string) $all_versions[0]['version']);
                    $upgrade_to = $last_version;

                    if (version_compare($core_version, $last_version, '<')) {
                        $new_branch = preg_replace('/(\d+\.\d+)\.\d+/', '$1', $last_version);
                        $actual_branch = $matches[1];

                        if ($new_branch === $actual_branch) {
                            $step = 2;
                        } else {
                            $step = 3;

                            // Check if new version exists in same branch
                            foreach ($all_versions as $version) {
                                $new_branch = preg_replace('/(\d+\.\d+)\.\d+/', '$1', (string) $version['version']);

                                if ($new_branch === $actual_branch) {
                                    if (version_compare($core_version, $version['version'], '<')) {
                                        $step = 1;
                                    }

                                    break;
                                }
                            }
                        }
                    }
                } catch (Exception $e) {
                    $tpl_params['LAST_ERROR_MESSAGE'] = $e->getMessage();
                }
            }
        }

        // +-----------------------------------------------------------------------+
        // |                                Step 1                                 |
        // +-----------------------------------------------------------------------+
        $last_version = null;
        if ($step === 1) {
            $tpl_params['MINOR_VERSION'] = $version['version'];
            $tpl_params['MAJOR_VERSION'] = $last_version;

            $tpl_params['U_UPDATE_MINOR'] = $this->generateUrl('admin_update', ['step' => 2, 'version' => $version['version']]);
            $tpl_params['U_UPDATE_MAJOR'] = $this->generateUrl('admin_update', ['step' => 3, 'version' => $last_version]);
        }

        $fs = new Filesystem();

        // +-----------------------------------------------------------------------+
        // |                                Step 2                                 |
        // +-----------------------------------------------------------------------+
        if ($step === 2 && $userMapper->isWebmaster()) {
            if (!is_readable($update_mode)) {
                $fs->touch($update_mode);
            }

            if ($request->isMethod('POST') && $request->request->get('upgrade_to')) {
                $upgrade_to_version = $request->request->getString('upgrade_to');
                $zip = $cache_dir . '/' . $upgrade_to_version . '.zip';
                $updater->upgradeTo($upgrade_to_version);
                $updater->download($zip);

                try {
                    $updater->upgrade($zip);
                    $updater->removeObsoleteFiles($obsolete_file, $root_project_dir);
                    $userMapper->invalidateUserCache(true);

                    $updater->removeOtherCaches($cache_dir);
                    $fs->remove($update_mode);

                    $this->addFlash('success', $translator->trans('Update complete.', [], 'admin'));

                    return $this->redirectToRoute('admin_home');
                } catch (Exception $e) {
                    $step = 0;
                    $tpl_params['UPGRADE_ERROR'] = $e->getMessage();
                }
            }
        }

        // +-----------------------------------------------------------------------+
        // |                                Step 3                                 |
        // +-----------------------------------------------------------------------+
        if ($step === 3 && $userMapper->isWebmaster()) {
            if (!is_readable($update_mode)) {
                $fs->touch($update_mode);
            }

            if ($request->isMethod('POST') && $request->request->get('upgrade_to')) {
                $upgrade_to_version = $request->request->getString('upgrade_to');
                $zip = $cache_dir . '/update/' . $upgrade_to_version . '.zip';
                $updater->upgradeTo($upgrade_to_version);
                $updater->download($zip);

                try {
                    $updater->upgrade($zip);

                    // the plugins may not be compatible with the new branch
                    $deactivated_plugins = [];
                    foreach ($pluginRepository->findAllByState(ExtensionStateType::ACTIVE) as $plugin) {
                        $deactivated_plugins[] = $plugin->getId();
                    }

                    $pluginRepository->deactivateNonStandardPlugins();

                    // the database schema is upgraded by the new release itself, on its first request
                    $updater->removeObsoleteFiles($obsolete_file, $root_project_dir);
                    $userMapper->invalidateUserCache(true);
                    $updater->removeOtherCaches($cache_dir);
                    $fs->remove($update_mode);

                    $this->addFlash('success', $translator->trans('Upgrade complete.', [], 'admin'));
                    if ($deactivated_plugins === []) {
                        return $this->redirectToRoute('admin_home');
                    }

                    sort($deactivated_plugins);
                    $this->addFlash('warning', $translator->trans(
                        'These plugins have been deactivated by the update to Phyxo {version}: {plugins}. Reactivate them once you have checked that they are compatible.',
                        ['version' => $upgrade_to_version, 'plugins' => implode(', ', $deactivated_plugins)],
                        'admin'
                    ));

                    return $this->redirectToRoute('admin_plugins_installed');
                } catch (Exception $e) {
                    $step = 0;
                    $tpl_params['UPGRADE_ERROR'] = $e->getMessage();
                }
            }
        }

        // +-----------------------------------------------------------------------+
        // |                        Process template                               |
        // +-----------------------------------------------------------------------+

        if (!$userMapper->isWebmaster()) {
            $tpl_params['errors'][] = $translator->trans('Webmaster status is required.', [], 'admin');
        }

        $tpl_params['STEP'] = $step;
        $tpl_params['CORE_VERSION'] = $core_version;
        $tpl_params['UPGRADE_TO'] = $upgrade_to;
        $tpl_params['RELEASE_URL'] = $this->getStringParameter($params, 'phyxo_website') . '/releases/' . $upgrade_to;

        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_update');
        $tpl_params['U_PAGE'] = $this->generateUrl('admin_update');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Updates', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('core');

        return $this->render('updates_core.html.twig', $tpl_params);
    }

    #[Route('/admin/update/extensions', name: 'admin_update_extensions')]
    public function extensions(TranslatorInterface $translator): Response
    {
        $tpl_params = [];
        $this->translator = $translator;

        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_update');
        $tpl_params['U_PAGE'] = $this->generateUrl('admin_update_extensions');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Updates', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('extensions');

        return $this->render('updates_ext.html.twig', $tpl_params);
    }
}
