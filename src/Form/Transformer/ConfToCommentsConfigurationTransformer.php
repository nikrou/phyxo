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
use App\Form\Model\CommentsConfigurationModel;
use Phyxo\Conf;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * @implements DataTransformerInterface<mixed, CommentsConfigurationModel>
 */
class ConfToCommentsConfigurationTransformer implements DataTransformerInterface
{
    /**
     * @param Conf $conf
     */
    public function transform($conf): CommentsConfigurationModel
    {
        $model = new CommentsConfigurationModel();
        $model->activate_comments = $conf['activate_comments'];
        $model->comments_forall = $conf['comments_forall'];
        $model->nb_comment_page = $conf['nb_comment_page'];
        $model->comments_page_nb_comments = $conf['comments_page_nb_comments'];
        $model->comments_order = $conf['comments_order'];
        $model->comments_validation = $conf['comments_validation'];
        $model->anti_flood_time = $conf['anti-flood_time'];
        $model->comments_author_mandatory = $conf['comments_author_mandatory'];
        $model->comments_email_mandatory = $conf['comments_email_mandatory'];
        $model->comments_enable_website = $conf['comments_enable_website'];
        $model->user_can_edit_comment = $conf['user_can_edit_comment'];
        $model->user_can_delete_comment = $conf['user_can_delete_comment'];
        $model->email_admin_on_comment_validation = $conf['email_admin_on_comment_validation'];
        $model->email_admin_on_comment = $conf['email_admin_on_comment'];
        $model->email_admin_on_comment_edition = $conf['email_admin_on_comment_edition'];
        $model->email_admin_on_comment_deletion = $conf['email_admin_on_comment_deletion'];

        return $model;
    }

    /**
     * @param CommentsConfigurationModel $model
     *
     * @return array<string, array{value: mixed, type: ConfEnum}>
     */
    public function reverseTransform(mixed $model): array
    {
        return [
            'activate_comments' => ['value' => $model->activate_comments, 'type' => ConfEnum::BOOLEAN],
            'comments_forall' => ['value' => $model->comments_forall, 'type' => ConfEnum::BOOLEAN],
            'nb_comment_page' => ['value' => $model->nb_comment_page, 'type' => ConfEnum::INTEGER],
            'comments_page_nb_comments' => ['value' => $model->comments_page_nb_comments, 'type' => ConfEnum::INTEGER],
            'comments_order' => ['value' => $model->comments_order, 'type' => ConfEnum::STRING],
            'comments_validation' => ['value' => $model->comments_validation, 'type' => ConfEnum::BOOLEAN],
            'anti-flood_time' => ['value' => $model->anti_flood_time, 'type' => ConfEnum::INTEGER],
            'comments_author_mandatory' => ['value' => $model->comments_author_mandatory, 'type' => ConfEnum::BOOLEAN],
            'comments_email_mandatory' => ['value' => $model->comments_email_mandatory, 'type' => ConfEnum::BOOLEAN],
            'comments_enable_website' => ['value' => $model->comments_enable_website, 'type' => ConfEnum::BOOLEAN],
            'user_can_edit_comment' => ['value' => $model->user_can_edit_comment, 'type' => ConfEnum::BOOLEAN],
            'user_can_delete_comment' => ['value' => $model->user_can_delete_comment, 'type' => ConfEnum::BOOLEAN],
            'email_admin_on_comment_validation' => ['value' => $model->email_admin_on_comment_validation, 'type' => ConfEnum::BOOLEAN],
            'email_admin_on_comment' => ['value' => $model->email_admin_on_comment, 'type' => ConfEnum::BOOLEAN],
            'email_admin_on_comment_edition' => ['value' => $model->email_admin_on_comment_edition, 'type' => ConfEnum::BOOLEAN],
            'email_admin_on_comment_deletion' => ['value' => $model->email_admin_on_comment_deletion, 'type' => ConfEnum::BOOLEAN],
        ];
    }
}
