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

use App\DependencyInjection\Compiler\ThemeIdPass;
use App\Enum\ConfEnum;
use Phyxo\Conf;
use Phyxo\Extension\AbstractTheme;
use Phyxo\Extension\AbstractThemeSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ThemeSettingsManager
{
    private const string CONF_PREFIX = 'theme_';

    /**
     * @param ServiceLocator<AbstractTheme> $themes
     */
    public function __construct(
        #[AutowireLocator(ThemeIdPass::TAG, indexAttribute: ThemeIdPass::ID_ATTRIBUTE)]
        private readonly ServiceLocator $themes,
        private readonly Conf $conf,
        #[Autowire(service: 'serializer')]
        private readonly NormalizerInterface&DenormalizerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public function getTheme(string $themeId): ?AbstractTheme
    {
        return $this->themes->has($themeId) ? $this->themes->get($themeId) : null;
    }

    public function hasSettings(string $themeId): bool
    {
        return $this->getTheme($themeId)?->getSettingsClass() !== null;
    }

    /**
     * Settings as stored, completed by the default values; a stored value that is no longer valid is replaced by its default.
     */
    public function load(string $themeId): ?AbstractThemeSettings
    {
        $settingsClass = $this->getTheme($themeId)?->getSettingsClass();
        if ($settingsClass === null) {
            return null;
        }

        $stored = $this->conf[self::confParam($themeId)];
        if (is_array($stored) && isset($stored['version'], $stored['values']) && is_array($stored['values'])) {
            $version = (int) $stored['version'];
            $values = $stored['values'];
        } else {
            $legacy = $settingsClass::LEGACY_CONF_PARAM === null ? null : $this->conf[$settingsClass::LEGACY_CONF_PARAM];
            $version = 0;
            $values = is_array($legacy) ? $legacy : [];
        }

        if ($version < $settingsClass::VERSION) {
            $values = $settingsClass::migrate($values, $version);
        }

        try {
            $settings = $this->serializer->denormalize($values, $settingsClass, null, [DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true]);
        } catch (PartialDenormalizationException $e) {
            $settings = $e->getData();
        }

        if (!$settings instanceof $settingsClass) {
            return new $settingsClass();
        }

        $this->resetInvalidValues($settings);

        return $settings;
    }

    public function save(string $themeId, AbstractThemeSettings $settings): void
    {
        $this->conf->addOrUpdateParam(
            self::confParam($themeId),
            ['version' => $settings::VERSION, 'values' => $this->serializer->normalize($settings)],
            ConfEnum::JSON
        );

        if ($settings::LEGACY_CONF_PARAM !== null) {
            unset($this->conf[$settings::LEGACY_CONF_PARAM]);
        }
    }

    /**
     * Called once the theme files are deleted, when its class can no longer be loaded.
     */
    public static function deleteFromConf(Conf $conf, string $themeId): void
    {
        unset($conf[self::confParam($themeId)]);
    }

    private static function confParam(string $themeId): string
    {
        return self::CONF_PREFIX . $themeId;
    }

    private function resetInvalidValues(AbstractThemeSettings $settings): void
    {
        $violations = $this->validator->validate($settings);
        if (count($violations) === 0) {
            return;
        }

        $defaults = new $settings();
        $propertyAccessor = PropertyAccess::createPropertyAccessor();
        foreach ($violations as $violation) {
            $property = $violation->getPropertyPath();
            if ($property !== '' && $propertyAccessor->isReadable($defaults, $property)) {
                $propertyAccessor->setValue($settings, $property, $propertyAccessor->getValue($defaults, $property));
            }
        }
    }
}
