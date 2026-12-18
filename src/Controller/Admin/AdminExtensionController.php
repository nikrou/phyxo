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

use App\Enum\ExtensionType;
use App\Repository\PluginRepository;
use App\Services\ExtensionSettingsManager;
use App\Twig\ThemeLoader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Settings pages of the themes and plugins.
 */
class AdminExtensionController extends AbstractController
{
    public function __construct(
        private readonly ExtensionSettingsManager $extensionSettingsManager,
        private readonly ThemeLoader $themeLoader,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/theme/{theme}', name: 'admin_theme', requirements: ['theme' => '[^/]+'])]
    public function theme(Request $request, string $theme, string $themesDir): Response
    {
        return $this->settings($request, ExtensionType::THEME, $theme, $themesDir . '/' . $theme, 'admin_themes_installed', 'Themes');
    }

    #[Route('/admin/plugin/{plugin}', name: 'admin_plugin', requirements: ['plugin' => '[^/]+'])]
    public function plugin(Request $request, string $plugin, string $pluginsDir, PluginRepository $pluginRepository): Response
    {
        if ($pluginRepository->find($plugin) === null) {
            throw $this->createNotFoundException(sprintf('Plugin %s is not installed', $plugin));
        }

        return $this->settings($request, ExtensionType::PLUGIN, $plugin, $pluginsDir . '/' . $plugin, 'admin_plugins_installed', 'Plugins');
    }

    private function settings(Request $request, ExtensionType $type, string $id, string $directory, string $listRoute, string $sectionTitle): Response
    {
        $extension = $this->extensionSettingsManager->getExtension($type, $id);
        $settings = $this->extensionSettingsManager->load($type, $id);
        $formType = $extension?->getSettingsFormType();
        if ($extension === null || $settings === null || $formType === null) {
            throw $this->createNotFoundException(sprintf('%s %s has no settings', ucfirst($type->value), $id));
        }

        $form = $this->createForm($formType, $settings);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->extensionSettingsManager->save($type, $id, $settings);
            $this->addFlash('success', $this->translator->trans('Configuration has been updated'));

            return $this->redirectToRoute('admin_' . $type->value, [$type->value => $id]);
        }

        $this->themeLoader->addPath($directory);

        return $this->render($extension->getAdminTemplate(), [
            'U_PAGE' => $this->generateUrl($listRoute),
            'section_title' => $sectionTitle,
            'extension_id' => $id,
            'form' => $form,
        ]);
    }
}
