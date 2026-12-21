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

namespace App\Services;

use App\DataMapper\UserMapper;
use App\Enum\ExtensionType;
use App\Repository\UserInfosRepository;
use App\Utils\DirectoryManager;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Phyxo\Conf;
use Phyxo\Theme\Themes;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Shared by the admin themes page and the API.
 */
class ThemeManager
{
    final public const array ACTIONS = ['activate', 'deactivate', 'delete', 'set_default'];

    public function __construct(
        private readonly Themes $themes,
        private readonly UserMapper $userMapper,
        private readonly UserInfosRepository $userInfosRepository,
        private readonly DirectoryManager $directoryManager,
        private readonly Filesystem $filesystem,
        private readonly EntityManagerInterface $entityManager,
        private readonly Conf $conf,
        private readonly string $themesDir,
        private readonly string $publicThemesDir,
    ) {
    }

    /**
     * Returns the error, null on success.
     */
    public function performAction(string $action, string $themeId): ?string
    {
        return match ($action) {
            'set_default' => $this->setDefault($themeId),
            'activate' => $this->activate($themeId),
            'delete' => $this->delete($themeId),
            'deactivate' => $this->themes->performAction($action, $themeId),
            default => sprintf('Unknown action "%s".', $action),
        };
    }

    private function setDefault(string $themeId): ?string
    {
        if (!isset($this->themes->getDbThemes()[$themeId])) {
            return 'The theme must be activated first.';
        }

        // the users of the current default theme move to the new one
        $userIds = [];
        foreach ($this->userInfosRepository->findBy(['theme' => $this->userMapper->getDefaultTheme()]) as $userInfos) {
            $userIds[] = $userInfos->getUser()->getId();
        }

        $this->userInfosRepository->updateFieldForUsers('theme', $themeId, $userIds);
        // the update query does not change the loaded guest
        $guest = $this->userMapper->getDefaultUser();
        if ($guest !== null) {
            $this->entityManager->refresh($guest->getUserInfos());
        }

        return null;
    }

    private function activate(string $themeId): ?string
    {
        $error = $this->themes->performAction('activate', $themeId);
        if ($error !== null || !is_dir($originDir = $this->themesDir . '/' . $themeId . '/build')) {
            return $error;
        }

        try {
            $targetDir = $this->publicThemesDir . '/' . $themeId;
            $this->filesystem->remove($targetDir);
            $this->directoryManager->relativeSymlinkWithFallback($originDir, $targetDir);
        } catch (Exception $exception) {
            return 'Cannot copy web theme assets: ' . $exception->getMessage();
        }

        return null;
    }

    private function delete(string $themeId): ?string
    {
        $error = $this->themes->performAction('delete', $themeId);
        if ($error === null) {
            ExtensionSettingsManager::deleteFromConf($this->conf, ExtensionType::THEME, $themeId);
        }

        return $error;
    }
}
