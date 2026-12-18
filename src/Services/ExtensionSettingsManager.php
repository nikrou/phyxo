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

use App\DependencyInjection\Compiler\ExtensionPass;
use App\Enum\ConfEnum;
use App\Enum\ExtensionType;
use Phyxo\Conf;
use Phyxo\Extension\AbstractExtensionSettings;
use Phyxo\Extension\ConfigurableExtensionInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Settings of the themes and plugins, stored as JSON in the configuration parameter "<type>_<id>".
 */
class ExtensionSettingsManager
{
    /**
     * @param ServiceLocator<ConfigurableExtensionInterface> $themes
     * @param ServiceLocator<ConfigurableExtensionInterface> $plugins
     */
    public function __construct(
        #[AutowireLocator(ExtensionPass::THEME_TAG, indexAttribute: ExtensionPass::ID_ATTRIBUTE)]
        private readonly ServiceLocator $themes,
        #[AutowireLocator(ExtensionPass::PLUGIN_TAG, indexAttribute: ExtensionPass::ID_ATTRIBUTE)]
        private readonly ServiceLocator $plugins,
        private readonly Conf $conf,
        #[Autowire(service: 'serializer')]
        private readonly NormalizerInterface&DenormalizerInterface $serializer,
        private readonly ValidatorInterface $validator,
    ) {
    }

    public function getExtension(ExtensionType $type, string $id): ?ConfigurableExtensionInterface
    {
        $extensions = $type === ExtensionType::THEME ? $this->themes : $this->plugins;

        return $extensions->has($id) ? $extensions->get($id) : null;
    }

    public function hasSettings(ExtensionType $type, string $id): bool
    {
        return $this->getExtension($type, $id)?->getSettingsClass() !== null;
    }

    /**
     * Settings as stored, completed by the default values; a stored value that is no longer valid is replaced by its default.
     */
    public function load(ExtensionType $type, string $id): ?AbstractExtensionSettings
    {
        $settingsClass = $this->getExtension($type, $id)?->getSettingsClass();
        if ($settingsClass === null) {
            return null;
        }

        $stored = $this->conf[self::confParam($type, $id)];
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

    public function save(ExtensionType $type, string $id, AbstractExtensionSettings $settings): void
    {
        $this->conf->addOrUpdateParam(
            self::confParam($type, $id),
            ['version' => $settings::VERSION, 'values' => $this->serializer->normalize($settings)],
            ConfEnum::JSON
        );

        if ($settings::LEGACY_CONF_PARAM !== null) {
            unset($this->conf[$settings::LEGACY_CONF_PARAM]);
        }
    }

    /**
     * Static, to be usable once the files of the extension are deleted and its class can no longer be loaded.
     */
    public static function deleteFromConf(Conf $conf, ExtensionType $type, string $id): void
    {
        unset($conf[self::confParam($type, $id)]);
    }

    private static function confParam(ExtensionType $type, string $id): string
    {
        return $type->value . '_' . $id;
    }

    private function resetInvalidValues(AbstractExtensionSettings $settings): void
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
