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

namespace Phyxo\Language;

use App\DataMapper\UserMapper;
use App\Entity\Language;
use App\Repository\LanguageRepository;
use App\Repository\UserInfosRepository;
use LogicException;
use Override;
use Phyxo\Extension\Extensions;
use Phyxo\Functions\Utils;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The repositories are not needed to read the files, as the installer does before the database exists.
 *
 * @phpstan-type LanguageParameters array{name: string, code: string, version: string, uri: string, author: string, 'author uri'?: string, extension?: string}
 */
class Languages extends Extensions
{
    private ?string $languages_root_path = null;

    /** @var array<string, LanguageParameters> */
    private array $fs_languages = [];
    private bool $fs_languages_retrieved = false;

    /** @var array<string, Language> */
    private array $db_languages = [];
    private bool $db_languages_retrieved = false;

    public function __construct(
        private readonly ?LanguageRepository $languageRepository = null,
        private readonly ?UserMapper $userMapper = null,
        private readonly ?UserInfosRepository $userInfosRepository = null,
        ?string $translationsDir = null,
    ) {
        $this->languages_root_path = $translationsDir;
    }

    public function setRootPath(string $languages_root_path): void
    {
        $this->languages_root_path = $languages_root_path;
    }

    /**
     * @throws LanguageActionException
     */
    public function performAction(string $action, string $language_id): void
    {
        match ($action) {
            'activate' => $this->activate($language_id),
            'deactivate' => $this->deactivate($language_id),
            'delete' => $this->delete($language_id),
            'set_default' => $this->setDefault($language_id),
            default => throw new LanguageActionException('Unknown action "{action}".', ['action' => $action]),
        };
    }

    public function recordVersionOfFiles(string $language_id): void
    {
        $this->getFsLanguages(true);
        if (!isset($this->fs_languages[$language_id]) || !isset($this->getDbLanguages()[$language_id])) {
            return;
        }

        $version = (string) $this->fs_languages[$language_id]['version'];
        $this->getLanguageRepository()->updateVersion($language_id, $version);
        $this->db_languages[$language_id]->setVersion($version);
    }

    public function getDefaultLanguage(): string
    {
        return $this->userMapper?->getDefaultLanguage() ?? '';
    }

    public function getDeactivationRefusal(string $language_id): ?string
    {
        if ($language_id === $this->getDefaultLanguage()) {
            return 'Impossible to deactivate this language, first set another language as default.';
        }

        if (count($this->getDbLanguages()) <= 1) {
            return 'Impossible to deactivate this language, you need at least one language.';
        }

        return null;
    }

    private function activate(string $language_id): void
    {
        if (isset($this->getDbLanguages()[$language_id])) {
            return;
        }

        $fs_language = $this->getFsLanguages()[$language_id] ?? null;
        if ($fs_language === null) {
            throw new LanguageActionException('The language {language} does not exist.', ['language' => $language_id]);
        }

        $language = new Language();
        $language->setId($language_id);
        $language->setName((string) $fs_language['name']);
        $language->setVersion((string) $fs_language['version']);
        $this->getLanguageRepository()->addLanguage($language);
        $this->db_languages[$language_id] = $language;
    }

    private function deactivate(string $language_id): void
    {
        if (!isset($this->getDbLanguages()[$language_id])) {
            return;
        }

        $refusal = $this->getDeactivationRefusal($language_id);
        if ($refusal !== null) {
            throw new LanguageActionException($refusal);
        }

        $this->getLanguageRepository()->deleteById($language_id);
        unset($this->db_languages[$language_id]);
        $this->giveDefaultLanguageToUsersOf($language_id);
    }

    private function giveDefaultLanguageToUsersOf(string $language_id): void
    {
        $this->userInfosRepository?->updateLanguageForLanguages($this->getDefaultLanguage(), [$language_id]);
    }

    private function delete(string $language_id): void
    {
        $this->deactivate($language_id);

        if (!isset($this->getFsLanguages()[$language_id])) {
            return;
        }

        new Filesystem()->remove(glob($this->languages_root_path . '/*+intl-icu.' . $language_id . '.php') ?: []);
        unset($this->fs_languages[$language_id]);
    }

    private function setDefault(string $language_id): void
    {
        if (!isset($this->getDbLanguages()[$language_id])) {
            throw new LanguageActionException('The language {language} must be activated first.', ['language' => $language_id]);
        }

        $guest = $this->userMapper?->getDefaultUser();
        if ($guest === null || $this->userInfosRepository === null) {
            throw new LogicException('The default language cannot be changed without the users.');
        }

        $this->userInfosRepository->updateFieldForUsers('language', $language_id, [$guest->getId()]);
        $guest->getUserInfos()->setLanguage($language_id);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getFsExtensions(): array
    {
        return $this->getFsLanguages();
    }

    /**
     *  Get languages defined in the language directory.
     *
     * @return array<string, LanguageParameters>
     */
    public function getFsLanguages(bool $refresh = false): array
    {
        if ($refresh || !$this->fs_languages_retrieved) {
            $this->fs_languages = [];
            foreach (glob($this->languages_root_path . '/messages+intl-icu.*.php') ?: [] as $messages_file) {
                if (!preg_match('`.*messages\+intl\-icu\.([a-zA-Z0-9-_]+)\.php`', $messages_file, $matches)) {
                    continue;
                }

                $language_code = $matches[1];

                $language = [
                    'name' => $language_code,
                    'code' => $language_code,
                    'version' => '0',
                    'uri' => '',
                    'author' => '',
                ];
                $language_data = file_get_contents($messages_file, false, null, 0, 2048);
                if ($language_data === false) {
                    continue;
                }

                if (preg_match('|Language Name:\\s*(.+)|', $language_data, $val)) {
                    $language['name'] = trim($val[1]);
                }

                if (preg_match('|Version:\\s*([\\w.-]+)|', $language_data, $val)) {
                    $language['version'] = trim($val[1]);
                }

                if (preg_match('|Language URI:\\s*(https?:\\/\\/.+)|', $language_data, $val)) {
                    $language['uri'] = trim($val[1]);
                }

                if (preg_match('|Author:\\s*(.+)|', $language_data, $val)) {
                    $language['author'] = trim($val[1]);
                }

                if (preg_match('|Author URI:\\s*(https?:\\/\\/.+)|', $language_data, $val)) {
                    $language['author uri'] = trim($val[1]);
                }

                if (strpos($language['uri'], 'extension_view.php?eid=')) {
                    [, $extension] = explode('extension_view.php?eid=', $language['uri']);
                    if (is_numeric($extension)) {
                        $language['extension'] = $extension;
                    }
                }

                $this->fs_languages[$language_code] = $language;
            }

            uasort($this->fs_languages, Utils::nameCompare(...));

            $this->fs_languages_retrieved = true;
        }

        return $this->fs_languages;
    }

    /**
     * @return array<string, Language>
     */
    public function getDbLanguages(): array
    {
        if (!$this->db_languages_retrieved) {
            $this->db_languages = [];
            foreach ($this->getLanguageRepository()->findAll() as $language) {
                $this->db_languages[$language->getId()] = $language;
            }

            $this->db_languages_retrieved = true;
        }

        return $this->db_languages;
    }

    private function getLanguageRepository(): LanguageRepository
    {
        return $this->languageRepository ?? throw new LogicException('The languages of the database cannot be read without their repository.');
    }
}
