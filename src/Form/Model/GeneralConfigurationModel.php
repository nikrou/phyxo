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

namespace App\Form\Model;

class GeneralConfigurationModel
{
    public ?string $gallery_title = null;
    /** @var list<string> */
    public array $order_by;
    public bool $newcat_default_commentable;
    public bool $rate;
    public bool $rate_anonymous;
    public bool $allow_user_registration;
    public bool $email_admin_on_new_user;
    public bool $obligatory_user_mail_address;
    public bool $allow_user_customization;
    public bool $history_guest;
    public bool $log;
    public bool $history_admin;
    public string $mail_theme;
    public bool $allow_html_descriptions;
    public bool $inheritance_by_default;
    public bool $newcat_default_visible;
    public bool $allow_random_representative;
    public bool $upload_form_automatic_rotation;
    public bool $upload_form_all_types;
    public bool $use_exif;
    public bool $use_iptc;
    public bool $allow_html_in_metadata;
    public bool $guest_access;
    public bool $authorize_remembering;
    public bool $never_delete_originals;
    public string $newcat_default_status;
    public ?int $nb_logs_page = null;
    public ?string $mail_sender_name = null;
    public ?string $mail_sender_email = null;
}
