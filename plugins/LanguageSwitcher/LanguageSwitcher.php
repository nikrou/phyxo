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

namespace Plugins\LanguageSwitcher;

use App\Entity\Language;
use App\Events\BlockEvent;
use App\Repository\LanguageRepository;
use App\Services\AssetsManager;
use App\Twig\ThemeLoader;
use Override;
use Phyxo\Extension\AbstractPlugin;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class LanguageSwitcher extends AbstractPlugin
{
    private const int MAX_LANGUAGES = 5;

    public function __construct(
        AssetsManager $assetsManager,
        ThemeLoader $themeLoader,
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LanguageRepository $languageRepository,
    ) {
        parent::__construct($assetsManager, $themeLoader);
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            BlockEvent::class => 'addLanguagesMenu',
        ];
    }

    public function addLanguagesMenu(BlockEvent $event): void
    {
        $event->addDropdown('mbLanguages', 'Languages', $this->getLanguageLinks(), self::getPluginId());
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function getLanguageLinks(): array
    {
        // the menu is rendered in a sub-request: the page to display in another language is the main request
        $attributes = $this->requestStack->getMainRequest()?->attributes;
        $route = $attributes?->get('_route');
        $routeParams = $attributes?->get('_route_params');
        if (!is_string($route) || !is_array($routeParams)) {
            return [];
        }

        $activeLanguages = $this->languageRepository->findBy([], ['name' => 'ASC'], self::MAX_LANGUAGES);
        if (count($activeLanguages) < 2) {
            return [];
        }

        return array_map(fn (Language $language): array => [
            'name' => (string) $language->getName(),
            'url' => $this->urlGenerator->generate($route, ['_locale' => $language->getId()] + $routeParams),
        ], $activeLanguages);
    }
}
