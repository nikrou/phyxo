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
use App\EventSubscriber\ClearCacheAfterCodeChangeSubscriber;
use App\Update\ExtensionCatalog;
use App\Update\ExtensionInstaller;
use App\Update\ExtensionUpdate;
use App\Update\UpdateException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/extensions/{category}', requirements: ['category' => 'plugins|themes|languages'], methods: ['POST'])]
class AdminExtensionUpdateController extends AbstractController
{
    final public const string CSRF_TOKEN_ID = 'extension-update';

    final public const string RETURN_TO_ALL_UPDATES_PAGE = 'all';

    public function __construct(
        private readonly ExtensionCatalog $catalog,
        private readonly ExtensionInstaller $installer,
        private readonly UserMapper $userMapper,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/install/{revision}', name: 'admin_extension_install', requirements: ['revision' => '\d+'])]
    public function install(Request $request, ExtensionCategory $category, int $revision): Response
    {
        if (!$this->checkRequest($request)) {
            return $this->redirectToRoute('admin_' . $category->value . '_new');
        }

        try {
            $id = $this->installer->install($category, $revision);
            $request->attributes->set(ClearCacheAfterCodeChangeSubscriber::CLEAR_CACHE_ATTRIBUTE, true);
            $this->addFlash('success', $this->translator->trans('Extension {extension} has been installed.', ['extension' => $id], 'admin'));
        } catch (UpdateException|IOExceptionInterface $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('admin_' . $category->value . '_new');
        }

        return $this->redirectToRoute('admin_' . $category->value . '_installed');
    }

    #[Route('/update/{id}', name: 'admin_extension_update', requirements: ['id' => '[A-Za-z0-9_-]+'])]
    public function update(Request $request, ExtensionCategory $category, string $id): Response
    {
        if ($this->checkRequest($request)) {
            try {
                $update = $this->catalog->findUpdate($category, $id);
                if ($update === null) {
                    $this->addFlash('error', $this->translator->trans('No update is available for {extension}.', ['extension' => $id], 'admin'));
                } else {
                    $this->updateExtensions($request, [$update]);
                }
            } catch (UpdateException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        return $this->redirectBack($request, $category);
    }

    #[Route('/update-all', name: 'admin_extensions_update_all')]
    public function updateAll(Request $request, ExtensionCategory $category): Response
    {
        if ($this->checkRequest($request)) {
            try {
                $this->updateExtensions($request, array_filter($this->catalog->getUpdates($category), fn (ExtensionUpdate $update): bool => !$update->ignored));
            } catch (UpdateException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        return $this->redirectBack($request, $category);
    }

    #[Route('/ignore/{id}', name: 'admin_extension_ignore', requirements: ['id' => '[A-Za-z0-9_-]+'])]
    public function ignore(Request $request, ExtensionCategory $category, string $id): Response
    {
        if ($this->checkRequest($request)) {
            $this->catalog->ignore($category, $id);
        }

        return $this->redirectBack($request, $category);
    }

    #[Route('/ignore-all', name: 'admin_extensions_ignore_all')]
    public function ignoreAll(Request $request, ExtensionCategory $category): Response
    {
        if ($this->checkRequest($request)) {
            try {
                foreach ($this->catalog->getUpdates($category) as $update) {
                    $this->catalog->ignore($category, $update->id);
                }
            } catch (UpdateException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        }

        return $this->redirectBack($request, $category);
    }

    #[Route('/reset-ignored', name: 'admin_extensions_reset_ignored')]
    public function resetIgnored(Request $request, ExtensionCategory $category): Response
    {
        if ($this->checkRequest($request)) {
            $this->catalog->resetIgnored($category);
        }

        return $this->redirectBack($request, $category);
    }

    /**
     * @param iterable<ExtensionUpdate> $updates
     */
    private function updateExtensions(Request $request, iterable $updates): void
    {
        // before the updates: one that fails may have replaced files
        $request->attributes->set(ClearCacheAfterCodeChangeSubscriber::CLEAR_CACHE_ATTRIBUTE, true);

        foreach ($updates as $update) {
            try {
                $this->installer->update($update);
                $this->addFlash('success', $this->translator->trans(
                    '{extension} has been updated to version {version}.',
                    ['extension' => $update->name, 'version' => $update->revision->revisionName],
                    'admin'
                ));
            } catch (UpdateException|IOExceptionInterface $exception) {
                $this->addFlash('error', $update->name . ': ' . $exception->getMessage());
            }
        }
    }

    private function checkRequest(Request $request): bool
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid security token, please try again', [], 'admin'));

            return false;
        }

        if (!$this->userMapper->isWebmaster()) {
            $this->addFlash('error', $this->translator->trans('Webmaster status is required.', [], 'admin'));

            return false;
        }

        return true;
    }

    private function redirectBack(Request $request, ExtensionCategory $category): Response
    {
        if ($request->request->getString('return_to') === self::RETURN_TO_ALL_UPDATES_PAGE) {
            return $this->redirectToRoute('admin_update_extensions');
        }

        return $this->redirectToRoute('admin_' . $category->value . '_update');
    }
}
