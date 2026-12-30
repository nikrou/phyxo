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
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Phyxo\Conf;
use Phyxo\Theme\Themes;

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
        private readonly ThemeAssetsPublisher $assetsPublisher,
        private readonly EntityManagerInterface $entityManager,
        private readonly Conf $conf,
    ) {
    }

    /**
     * Returns the error, null on success.
     */
    public function performAction(string $action, string $themeId): ?string
    {
        return match ($action) {
            'set_default' => $this->setDefault($themeId),
            'activate', 'deactivate' => $this->changeState($action, $themeId),
            'delete' => $this->delete($themeId),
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

    /**
     * The active themes, with their parents: a child theme displays templates of its parent, which use its assets.
     *
     * @return list<string>
     */
    public function getThemesInUse(): array
    {
        $fsThemes = $this->themes->getFsThemes();
        $themesInUse = [];
        foreach (array_keys($this->themes->getDbThemes()) as $themeId) {
            for ($id = (string) $themeId; $id !== null && !in_array($id, $themesInUse, true); $id = $fsThemes[$id]['parent'] ?? null) {
                $themesInUse[] = $id;
            }
        }

        return $themesInUse;
    }

    public function publishAssets(): void
    {
        $this->assetsPublisher->synchronize($this->getThemesInUse());
    }

    private function changeState(string $action, string $themeId): ?string
    {
        $error = $this->themes->performAction($action, $themeId);
        if ($error !== null) {
            return $error;
        }

        try {
            $this->publishAssets();
        } catch (Exception $exception) {
            return 'Cannot publish the assets of the themes: ' . $exception->getMessage();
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
