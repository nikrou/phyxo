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

class CommentsConfigurationModel
{
    public bool $activate_comments;
    public bool $comments_forall;
    public ?int $nb_comment_page = null;
    public ?int $comments_page_nb_comments = null;
    public string $comments_order;
    public bool $comments_validation;
    public ?int $anti_flood_time = null;
    public bool $comments_author_mandatory;
    public bool $comments_email_mandatory;
    public bool $comments_enable_website;
    public bool $user_can_edit_comment;
    public bool $user_can_delete_comment;
    public bool $email_admin_on_comment_validation;
    public bool $email_admin_on_comment;
    public bool $email_admin_on_comment_edition;
    public bool $email_admin_on_comment_deletion;
}
