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
use App\Update\ExtensionCatalog;
use App\Update\UpdateCheckCache;
use App\Update\UpdateException;
use Phyxo\Language\LanguageActionException;
use Phyxo\Language\Languages;
use Phyxo\TabSheet\TabSheet;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminLanguagesController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'language-action';
    private const array ACTION_MESSAGES = [
        'activate' => 'Language {language} has been activated',
        'deactivate' => 'Language {language} has been deactivated',
        'delete' => 'Language {language} has been deleted',
        'set_default' => '{language} is now the default language',
    ];

    private TranslatorInterface $translator;

    public function setTabsheet(string $section = 'installed'): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('installed', $this->translator->trans('Installed Languages', [], 'admin'), $this->generateUrl('admin_languages_installed'), 'fa-language');
        $tabsheet->add('update', $this->translator->trans('Check for updates', [], 'admin'), $this->generateUrl('admin_languages_update'), 'fa-refresh');
        $tabsheet->add('new', $this->translator->trans('Add New Language', [], 'admin'), $this->generateUrl('admin_languages_new'), 'fa-plus-circle');
        $tabsheet->select($section);

        return $tabsheet;
    }

    #[Route('/admin/languages', name: 'admin_languages_installed')]
    public function installed(Languages $languages, TranslatorInterface $translator): Response
    {
        $this->translator = $translator;
        $default_language = $languages->getDefaultLanguage();

        $languages_by_state = ['active' => [], 'inactive' => [], 'missing' => []];
        foreach ($languages->getFsLanguages() as $language_id => $fs_language) {
            $db_language = $languages->getDbLanguages()[$language_id] ?? null;
            $refusal = $db_language === null ? null : $languages->getDeactivationRefusal((string) $language_id);
            $language = [
                'id' => $language_id,
                'name' => $fs_language['name'],
                'version' => $db_language?->getVersion() ?? $fs_language['version'],
                'author' => $fs_language['author'],
                'is_default' => $language_id === $default_language,
                'deactivation_refusal' => $refusal === null ? '' : $translator->trans($refusal, [], 'admin'),
            ];

            if ($language['is_default']) {
                array_unshift($languages_by_state['active'], $language);
            } else {
                $languages_by_state[$db_language === null ? 'inactive' : 'active'][] = $language;
            }
        }

        foreach (array_diff_key($languages->getDbLanguages(), $languages->getFsLanguages()) as $language_id => $db_language) {
            $refusal = $languages->getDeactivationRefusal((string) $language_id);
            $languages_by_state['missing'][] = [
                'id' => $language_id,
                'name' => $db_language->getName(),
                'version' => $db_language->getVersion(),
                'author' => '',
                'is_default' => $language_id === $default_language,
                'deactivation_refusal' => $refusal === null ? '' : $translator->trans($refusal, [], 'admin'),
            ];
        }

        return $this->render('languages_installed.html.twig', [
            'languages_by_state' => array_filter($languages_by_state),
            'U_PAGE' => $this->generateUrl('admin_languages_installed'),
            'PAGE_TITLE' => $translator->trans('Languages', [], 'admin'),
            'tabsheet' => $this->setTabsheet('installed'),
            'ACTIVE_MENU' => $this->generateUrl('admin_languages_installed'),
        ]);
    }

    #[Route(
        '/admin/languages/{action}/{language}',
        name: 'admin_languages_action',
        requirements: ['action' => 'activate|deactivate|delete|set_default', 'language' => '[a-z]{2}_[A-Z]{2}'],
        methods: ['POST']
    )]
    public function action(Request $request, string $action, string $language, Languages $languages, UserMapper $userMapper, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));
        } elseif (!$userMapper->isWebmaster()) {
            $this->addFlash('error', $translator->trans('Webmaster status is required.', [], 'admin'));
        } else {
            $name = $languages->getFsLanguages()[$language]['name'] ?? ($languages->getDbLanguages()[$language] ?? null)?->getName() ?? $language;

            try {
                $languages->performAction($action, $language);
                $this->addFlash('success', $translator->trans(self::ACTION_MESSAGES[$action], ['language' => $name], 'admin'));
            } catch (LanguageActionException $exception) {
                $this->addFlash('error', $exception->getTranslatableMessage()->trans($translator));
            }
        }

        return $this->redirectToRoute('admin_languages_installed');
    }

    #[Route('/admin/languages/update', name: 'admin_languages_update')]
    public function update(Request $request, ExtensionCatalog $catalog, UpdateCheckCache $updateCheckCache, TranslatorInterface $translator): Response
    {
        if ($request->query->getBoolean('force')) {
            $updateCheckCache->invalidate();

            return $this->redirectToRoute('admin_languages_update');
        }

        $this->translator = $translator;
        $tpl_params = [
            'U_PAGE' => $this->generateUrl('admin_languages_update'),
            'PAGE_TITLE' => $translator->trans('Languages', [], 'admin'),
            'tabsheet' => $this->setTabsheet('update'),
            'ACTIVE_MENU' => $this->generateUrl('admin_languages_installed'),
            'U_FORCE_CHECK' => $this->generateUrl('admin_languages_update', ['force' => 1]),
        ];

        try {
            $tpl_params['updates'] = $catalog->getUpdates(ExtensionCategory::LANGUAGES);
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('languages_update.html.twig', $tpl_params);
    }

    #[Route('/admin/languages/new', name: 'admin_languages_new')]
    public function new(ExtensionCatalog $catalog, TranslatorInterface $translator): Response
    {
        $this->translator = $translator;
        $tpl_params = [
            'U_PAGE' => $this->generateUrl('admin_languages_installed'),
            'PAGE_TITLE' => $translator->trans('Languages', [], 'admin'),
            'tabsheet' => $this->setTabsheet('new'),
            'ACTIVE_MENU' => $this->generateUrl('admin_languages_installed'),
        ];

        try {
            foreach ($catalog->getNewExtensions(ExtensionCategory::LANGUAGES) as $revision) {
                [$date] = explode(' ', $revision->revisionDate);

                $tpl_params['languages'][] = [
                    'EXT_NAME' => $revision->extensionName,
                    'EXT_DESC' => $revision->extensionDescription,
                    'EXT_URL' => $revision->extensionUrl,
                    'VERSION' => $revision->revisionName,
                    'VER_DESC' => $revision->revisionDescription,
                    'DATE' => $date,
                    'AUTHOR' => $revision->authorName,
                    'URL_DOWNLOAD' => $revision->downloadUrl . '&origin=phyxo',
                    'REVISION_ID' => $revision->revisionId,
                ];
            }
        } catch (UpdateException $exception) {
            $tpl_params['error'] = $translator->trans('Unable to reach the extensions site.', [], 'admin') . ' ' . $exception->getMessage();
        }

        return $this->render('languages_new.html.twig', $tpl_params);
    }
}
