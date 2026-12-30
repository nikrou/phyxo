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

use App\Enum\UserStatusType;
use App\Repository\ThemeRepository;
use App\Repository\UserInfosRepository;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Component\HttpFoundation\Request;

/**
 * The theme chosen by the user, or the one of the gallery when it is not active any more: the assets of an inactive
 * theme are not published.
 */
class CurrentTheme
{
    private const string REQUEST_ATTRIBUTE = '_current_theme';

    public function __construct(
        private readonly ThemeRepository $themeRepository,
        private readonly UserInfosRepository $userInfosRepository,
        private readonly string $defaultTheme,
    ) {
    }

    public function getId(Request $request): string
    {
        $themeId = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (!is_string($themeId)) {
            $themeId = $this->findId($request->getSession()->get('_theme'));
            $request->attributes->set(self::REQUEST_ATTRIBUTE, $themeId);
        }

        return $themeId;
    }

    private function findId(mixed $chosenTheme): string
    {
        try {
            $activeThemes = $this->themeRepository->findIds();
            if (is_string($chosenTheme) && in_array($chosenTheme, $activeThemes, true)) {
                return $chosenTheme;
            }

            $galleryTheme = $this->userInfosRepository->findOneBy(['status' => UserStatusType::GUEST])?->getTheme();
        } catch (TableNotFoundException) {
            // the database is not installed yet, or the tests are emptying it
            return $this->defaultTheme;
        }

        foreach ([$galleryTheme, $this->defaultTheme] as $themeId) {
            if ($themeId !== null && in_array($themeId, $activeThemes, true)) {
                return $themeId;
            }
        }

        return $activeThemes[0] ?? $this->defaultTheme;
    }
}
