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

namespace App\Migrations;

use App\Doctrine\Migrations\AbstractPhyxoMigration;
use Doctrine\DBAL\Schema\Schema;
use Override;

/**
 * Before 6.0, these parameters had their default value in include/config_default.inc.php and could be changed in
 * local/config/config.inc.php. A parameter already in database is kept: it had priority over both files.
 */
final class Version20261230120000 extends AbstractPhyxoMigration
{
    /** @var array<string, array{'boolean'|'integer'|'json'|'string', mixed}> type and default value */
    final public const array PARAMETERS = [
        'picture_ext' => ['json', ['jpg', 'JPG', 'jpeg', 'JPEG', 'png', 'PNG', 'gif', 'GIF']],
        'file_ext' => ['json', ['jpg', 'JPG', 'jpeg', 'JPEG', 'png', 'PNG', 'gif', 'GIF', 'tiff', 'tif', 'mpg', 'zip', 'avi', 'mp3', 'ogg', 'pdf']],
        'upload_form_all_types' => ['boolean', false],
        'upload_form_automatic_rotation' => ['boolean', true],
        'top_number' => ['integer', 15],
        'anti-flood_time' => ['integer', 60],
        'comments_page_nb_comments' => ['integer', 10],
        'newcat_default_commentable' => ['boolean', true],
        'newcat_default_visible' => ['boolean', true],
        'newcat_default_status' => ['string', 'public'],
        'inheritance_by_default' => ['boolean', false],
        'level_separator' => ['string', ' / '],
        'paginate_pages_around' => ['integer', 2],
        'links' => ['json', []],
        'show_thumbnail_caption' => ['boolean', true],
        'allow_random_representative' => ['boolean', false],
        'representative_cache_on_level' => ['boolean', true],
        'representative_cache_on_subcats' => ['boolean', true],
        'allow_html_descriptions' => ['boolean', true],
        'available_permission_levels' => ['json', [0, 1, 2, 4, 8]],
        'rate_items' => ['json', [0, 1, 2, 3, 4, 5]],
        'double_password_type_in_admin' => ['boolean', false],
        'show_iptc' => ['boolean', false],
        'show_iptc_mapping' => ['json', ['iptc_keywords' => '2#025', 'iptc_caption_writer' => '2#122', 'iptc_byline_title' => '2#085', 'iptc_caption' => '2#120']],
        'use_iptc' => ['boolean', false],
        'use_iptc_mapping' => ['json', ['keywords' => '2#025', 'date_creation' => '2#055', 'author' => '2#122', 'name' => '2#005', 'comment' => '2#120']],
        'show_exif' => ['boolean', true],
        'show_exif_fields' => ['json', ['Make', 'Model', 'DateTimeOriginal', 'COMPUTED;ApertureFNumber']],
        'use_exif' => ['boolean', true],
        'use_exif_mapping' => ['json', ['date_creation' => 'DateTimeOriginal']],
        'allow_html_in_metadata' => ['boolean', false],
        'guest_access' => ['boolean', true],
        'nb_logs_page' => ['integer', 300],
        'full_tag_cloud_items_number' => ['integer', 200],
        'menubar_tag_cloud_items_number' => ['integer', 20],
        'content_tag_cloud_items_number' => ['integer', 12],
        'tags_default_display_mode' => ['string', 'cloud'],
        'tag_letters_column_number' => ['integer', 4],
        'nbm_default_value_user_enabled' => ['boolean', false],
        'nbm_list_all_enabled_users_to_send' => ['boolean', false],
        'nbm_max_treatment_timeout_percent' => ['json', 0.8],
        'nbm_treatment_timeout_default' => ['integer', 20],
        'recent_post_dates' => ['json', ['RSS' => ['max_dates' => 5, 'max_elements' => 6, 'max_cats' => 6], 'NBM' => ['max_dates' => 7, 'max_elements' => 3, 'max_cats' => 9]]],
        'rss_feed_author' => ['string', 'Phyxo notifier'],
        'derivative_default_size' => ['string', 'medium'],
        'pem_languages_category' => ['integer', 1],
        'pem_plugins_category' => ['integer', 2],
        'pem_themes_category' => ['integer', 3],
    ];

    /** @var array<string, 'boolean'|'string'> */
    private const array PARAMETERS_WITHOUT_DEFAULT = [
        'authorize_remembering' => 'boolean',
        'never_delete_originals' => 'boolean',
        'mail_sender_email' => 'string',
        'mail_sender_name' => 'string',
    ];

    #[Override]
    public function getDescription(): string
    {
        return 'Move the parameters of the configuration files to the database';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $saved = $this->connection->fetchFirstColumn(sprintf('SELECT param FROM %s', $this->table('config')));
        if ($saved === []) {
            // new installation: install/config.sql holds these parameters
            return;
        }

        $local = $this->readConfigurationFile($this->getRootProjectDir() . '/local/config/config.inc.php');

        foreach (self::PARAMETERS as $param => [$type, $default]) {
            if (in_array($param, $saved, true)) {
                continue;
            }

            $value = $this->toDatabase($local[$param] ?? null, $type, is_array($default));
            $this->warnIf(isset($local[$param]) && $value === null, sprintf('The value of "%s" in local/config/config.inc.php is not valid, the default value is used.', $param));
            $this->insertParameter($param, $value ?? (string) $this->toDatabase($default, $type, is_array($default)), $type);
        }

        foreach (self::PARAMETERS_WITHOUT_DEFAULT as $param => $type) {
            $value = $this->toDatabase($local[$param] ?? null, $type, false);
            if ($value !== null && !in_array($param, $saved, true)) {
                $this->insertParameter($param, $value, $type);
            }
        }
    }

    #[Override]
    public function down(Schema $schema): void
    {
        // nothing to restore: the previous versions read these parameters in database first
    }

    private function insertParameter(string $param, string $value, string $type): void
    {
        $this->addSql(sprintf('INSERT INTO %s (param, value, type) VALUES (?, ?, ?)', $this->table('config')), [$param, $value, $type]);
    }

    /**
     * @return string|null null when the value does not have the type of the parameter
     */
    private function toDatabase(mixed $value, string $type, bool $isArray): ?string
    {
        return match (true) {
            $type === 'boolean' && is_scalar($value) => $value ? 'true' : 'false',
            $type === 'integer' && is_numeric($value) => (string) (int) $value,
            $type === 'string' && is_string($value) => $value,
            $type === 'json' && ($isArray ? is_array($value) : is_numeric($value)) => json_encode($value, JSON_THROW_ON_ERROR),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function readConfigurationFile(string $file): array
    {
        if (!is_readable($file)) {
            return [];
        }

        $conf = [];
        // the file can have output, a blank line after its closing tag for example
        ob_start();
        try {
            require $file;
        } finally {
            ob_end_clean();
        }

        return $conf;
    }
}
