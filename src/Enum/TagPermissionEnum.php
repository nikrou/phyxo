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

/**
 * Configuration keys of the tag permissions: each key is named after its label on the admin page.
 */
enum TagPermissionEnum: string
{
    case WHO_CAN_ADD = 'tags_who_can_add';
    case WHO_CAN_DELETE = 'tags_who_can_delete';
    case ADD_EXISTING_ONLY = 'tags_add_existing_only';
    case MODERATE_ADDED = 'tags_moderate_added';
    case MODERATE_DELETED = 'tags_moderate_deleted';
    case SHOW_PENDING_ADDED = 'tags_show_pending_added';
    case SHOW_PENDING_DELETED = 'tags_show_pending_deleted';
}
