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

namespace App\Utils;

use Symfony\Component\Translation\Formatter\IntlFormatterInterface;
use Symfony\Component\Translation\Formatter\MessageFormatterInterface;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\MessageCatalogue;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class RuntimeTranslator implements TranslatorInterface, TranslatorBagInterface, LocaleAwareInterface
{
    private readonly PhpFileLoader $loader;

    /** @var array<mixed> */
    private array $runtimeResources = [];

    /**
     * @param TranslatorBagInterface&TranslatorInterface&LocaleAwareInterface $translator
     */
    public function __construct(private $translator, private readonly CacheInterface $cache, private readonly MessageFormatterInterface&IntlFormatterInterface $formatter)
    {
        $this->loader = new PhpFileLoader();
    }

    public function __call(string $method, mixed $args): mixed
    {
        return $this->translator->{$method}(...$args);
    }

    /**
     * Includes the runtime resources: the translation data collector of the profiler reads the catalogue to tell missing messages.
     */
    public function getCatalogue(?string $locale = null): MessageCatalogueInterface
    {
        $catalogue = $this->translator->getCatalogue($locale);
        $runtimeCatalogue = $this->getRuntimeCatalogue($catalogue->getLocale());
        if ($runtimeCatalogue->all() === []) {
            return $catalogue;
        }

        $catalogue = clone $catalogue;
        $catalogue->addCatalogue($runtimeCatalogue);

        return $catalogue;
    }

    /**
     * @return MessageCatalogueInterface[]
     */
    public function getCatalogues(): array
    {
        return $this->translator->getCatalogues();
    }

    public function setLocale(string $locale): void
    {
        $this->translator->setLocale($locale);
    }

    public function getLocale(): string
    {
        return $this->translator->getLocale();
    }

    /**
     * @param array<string, string> $parameters
     */
    public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        if ($locale === null) {
            $locale = $this->getLocale();
        }

        if ($domain === null) {
            $domain = 'messages';
        }

        $runtimeCatalogue = $this->getRuntimeCatalogue($locale);
        $intlDomain = $domain . MessageCatalogueInterface::INTL_DOMAIN_SUFFIX;
        if ($runtimeCatalogue->defines($id, $intlDomain)) {
            return $this->formatter->formatIntl($runtimeCatalogue->get($id, $intlDomain), $locale, $parameters);
        }

        if ($runtimeCatalogue->defines($id, $domain)) {
            return $this->formatter->format($runtimeCatalogue->get($id, $domain), $locale, $parameters);
        }

        return $this->translator->trans(...func_get_args());
    }

    public function addRuntimeResource(string $format, string $resource, string $locale, ?string $domain = null): void
    {
        if ($format !== 'php') {
            return;
        }

        $this->runtimeResources[] = [$format, $resource, $locale, $domain];
    }

    private function getRuntimeCatalogue(string $catalogueLocale): MessageCatalogueInterface
    {
        $catalogue = new MessageCatalogue($catalogueLocale);
        $runtimeResources = array_filter($this->runtimeResources, fn ($item): bool => $item[2] === $catalogueLocale);

        foreach ($runtimeResources as [$format, $resource, $locale, $domain]) {
            // like the files of the core, a file named <domain>+intl-icu.<locale>.php holds ICU messages
            if (str_contains(basename((string) $resource), MessageCatalogueInterface::INTL_DOMAIN_SUFFIX . '.')) {
                $domain .= MessageCatalogueInterface::INTL_DOMAIN_SUFFIX;
            }
            $cacheKey = str_replace('/', '_', implode('', [$resource, filemtime($resource), $locale, $domain]));
            $runtimeCatalogue = $this->cache->get($cacheKey, fn (ItemInterface $item): MessageCatalogue => $this->loader->load($resource, $locale, $domain));
            $catalogue->addCatalogue($runtimeCatalogue);
        }

        return $catalogue;
    }
}
