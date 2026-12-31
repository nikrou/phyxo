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

namespace App\Form\Transformer;

use App\Enum\ConfEnum;
use App\Form\Model\GeneralConfigurationModel;
use Phyxo\Conf;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * @implements DataTransformerInterface<mixed, GeneralConfigurationModel>
 */
class ConfToGeneralConfigurationTransformer implements DataTransformerInterface
{
    private const string MANUAL_ORDER = 'rank ASC';
    private const string ORDER_WITHOUT_ALBUM = 'id ASC';

    /**
     * @param Conf $conf
     */
    public function transform($conf): GeneralConfigurationModel
    {
        $model = new GeneralConfigurationModel();
        $model->gallery_title = $conf['gallery_title'];
        $model->order_by = array_map(static fn (array $order): string => implode(' ', $order), array_values($conf['order_by_inside_category']));
        $model->newcat_default_commentable = $conf['newcat_default_commentable'];
        $model->rate = $conf['rate'];
        $model->rate_anonymous = $conf['rate_anonymous'];
        $model->allow_user_registration = $conf['allow_user_registration'];
        $model->email_admin_on_new_user = $conf['email_admin_on_new_user'];
        $model->obligatory_user_mail_address = $conf['obligatory_user_mail_address'];
        $model->allow_user_customization = $conf['allow_user_customization'];
        $model->history_guest = $conf['history_guest'];
        $model->log = $conf['log'];
        $model->history_admin = $conf['history_admin'];
        $model->mail_theme = $conf['mail_theme'];
        $model->allow_html_descriptions = $conf['allow_html_descriptions'];
        $model->inheritance_by_default = $conf['inheritance_by_default'];
        $model->newcat_default_visible = $conf['newcat_default_visible'];
        $model->allow_random_representative = $conf['allow_random_representative'];
        $model->upload_form_automatic_rotation = $conf['upload_form_automatic_rotation'];
        $model->upload_form_all_types = $conf['upload_form_all_types'];
        $model->use_exif = $conf['use_exif'];
        $model->use_iptc = $conf['use_iptc'];
        $model->allow_html_in_metadata = $conf['allow_html_in_metadata'];
        $model->guest_access = $conf['guest_access'];
        $model->authorize_remembering = $conf['authorize_remembering'];
        $model->never_delete_originals = $conf['never_delete_originals'];
        $model->newcat_default_status = $conf['newcat_default_status'];
        $model->nb_logs_page = $conf['nb_logs_page'];
        $model->mail_sender_name = $conf['mail_sender_name'];
        $model->mail_sender_email = $conf['mail_sender_email'];

        return $model;
    }

    /**
     * @param GeneralConfigurationModel $model
     *
     * @return array<string, array{value: mixed, type: ConfEnum}>
     */
    public function reverseTransform(mixed $model): array
    {
        $orderInsideAlbum = array_values($model->order_by);
        // the manual order exists only in an album
        $order = array_values(array_diff($orderInsideAlbum, [self::MANUAL_ORDER])) ?: [self::ORDER_WITHOUT_ALBUM];

        return [
            'gallery_title' => ['value' => $model->gallery_title, 'type' => ConfEnum::STRING],
            'order_by' => ['value' => $this->splitOrder($order), 'type' => ConfEnum::JSON],
            'order_by_inside_category' => ['value' => $this->splitOrder($orderInsideAlbum), 'type' => ConfEnum::JSON],
            'newcat_default_commentable' => ['value' => $model->newcat_default_commentable, 'type' => ConfEnum::BOOLEAN],
            'rate' => ['value' => $model->rate, 'type' => ConfEnum::BOOLEAN],
            'rate_anonymous' => ['value' => $model->rate_anonymous, 'type' => ConfEnum::BOOLEAN],
            'allow_user_registration' => ['value' => $model->allow_user_registration, 'type' => ConfEnum::BOOLEAN],
            'email_admin_on_new_user' => ['value' => $model->email_admin_on_new_user, 'type' => ConfEnum::BOOLEAN],
            'obligatory_user_mail_address' => ['value' => $model->obligatory_user_mail_address, 'type' => ConfEnum::BOOLEAN],
            'allow_user_customization' => ['value' => $model->allow_user_customization, 'type' => ConfEnum::BOOLEAN],
            'history_guest' => ['value' => $model->history_guest, 'type' => ConfEnum::BOOLEAN],
            'log' => ['value' => $model->log, 'type' => ConfEnum::BOOLEAN],
            'history_admin' => ['value' => $model->history_admin, 'type' => ConfEnum::BOOLEAN],
            'mail_theme' => ['value' => $model->mail_theme, 'type' => ConfEnum::STRING],
            'allow_html_descriptions' => ['value' => $model->allow_html_descriptions, 'type' => ConfEnum::BOOLEAN],
            'inheritance_by_default' => ['value' => $model->inheritance_by_default, 'type' => ConfEnum::BOOLEAN],
            'newcat_default_visible' => ['value' => $model->newcat_default_visible, 'type' => ConfEnum::BOOLEAN],
            'allow_random_representative' => ['value' => $model->allow_random_representative, 'type' => ConfEnum::BOOLEAN],
            'upload_form_automatic_rotation' => ['value' => $model->upload_form_automatic_rotation, 'type' => ConfEnum::BOOLEAN],
            'upload_form_all_types' => ['value' => $model->upload_form_all_types, 'type' => ConfEnum::BOOLEAN],
            'use_exif' => ['value' => $model->use_exif, 'type' => ConfEnum::BOOLEAN],
            'use_iptc' => ['value' => $model->use_iptc, 'type' => ConfEnum::BOOLEAN],
            'allow_html_in_metadata' => ['value' => $model->allow_html_in_metadata, 'type' => ConfEnum::BOOLEAN],
            'authorize_remembering' => ['value' => $model->authorize_remembering, 'type' => ConfEnum::BOOLEAN],
            'never_delete_originals' => ['value' => $model->never_delete_originals, 'type' => ConfEnum::BOOLEAN],
            'guest_access' => ['value' => $model->guest_access, 'type' => ConfEnum::BOOLEAN],
            'newcat_default_status' => ['value' => $model->newcat_default_status, 'type' => ConfEnum::STRING],
            'nb_logs_page' => ['value' => $model->nb_logs_page, 'type' => ConfEnum::INTEGER],
            'mail_sender_name' => ['value' => $model->mail_sender_name ?? '', 'type' => ConfEnum::STRING],
            'mail_sender_email' => ['value' => $model->mail_sender_email ?? '', 'type' => ConfEnum::STRING],
        ];
    }

    /**
     * @param list<string> $criteria
     *
     * @return list<list<string>>
     */
    private function splitOrder(array $criteria): array
    {
        return array_map(static fn (string $criterion): array => explode(' ', $criterion), $criteria);
    }
}
