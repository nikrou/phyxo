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

namespace App\Enum;

use Phyxo\Conf;

enum TagPermissionEnum: string
{
    case ADD = 'tags_permission_add';
    case DELETE = 'tags_permission_delete';
    case EXISTING_TAGS_ONLY = 'tags_existing_only';
    case PUBLISH_IMMEDIATELY = 'tags_publish_immediately';
    case DELETE_IMMEDIATELY = 'tags_delete_immediately';
    case SHOW_PENDING_ADDED = 'tags_show_pending_added';
    case SHOW_PENDING_DELETED = 'tags_show_pending_deleted';

    /**
     * PUBLISH_IMMEDIATELY and DELETE_IMMEDIATELY hold the checkboxes "Moderate...": true means moderated.
     * The previous parameters of an upgraded gallery apply until the permissions are saved, with the opposite meaning for these two.
     */
    public function isEnabled(Conf $conf): bool
    {
        if (isset($conf[$this->value])) {
            return (bool) $conf[$this->value];
        }

        return match ($this) {
            self::EXISTING_TAGS_ONLY => !empty($conf['tags_existing_tags_only']),
            self::PUBLISH_IMMEDIATELY => isset($conf['publish_tags_immediately']) && $conf['publish_tags_immediately'] == 0,
            self::DELETE_IMMEDIATELY => isset($conf['delete_tags_immediately']) && $conf['delete_tags_immediately'] == 0,
            self::SHOW_PENDING_ADDED => !empty($conf['show_pending_added_tags']),
            self::SHOW_PENDING_DELETED => !empty($conf['show_pending_deleted_tags']),
            default => false,
        };
    }
}
