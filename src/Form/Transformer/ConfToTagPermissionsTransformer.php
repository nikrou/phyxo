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
use App\Enum\TagPermissionEnum;
use App\Enum\UserStatusType;
use App\Form\Model\TagPermissionsModel;
use Phyxo\Conf;
use Symfony\Component\Form\DataTransformerInterface;

/**
 * @implements DataTransformerInterface<mixed, TagPermissionsModel>
 */
class ConfToTagPermissionsTransformer implements DataTransformerInterface
{
    /**
     * @param Conf $conf
     */
    public function transform($conf): TagPermissionsModel
    {
        $model = new TagPermissionsModel();
        $model->setTagsWhoCanAdd($conf[TagPermissionEnum::WHO_CAN_ADD->value] ? UserStatusType::from($conf[TagPermissionEnum::WHO_CAN_ADD->value]) : null);
        $model->setTagsWhoCanDelete($conf[TagPermissionEnum::WHO_CAN_DELETE->value] ? UserStatusType::from($conf[TagPermissionEnum::WHO_CAN_DELETE->value]) : null);
        $model->setTagsAddExistingOnly($conf[TagPermissionEnum::ADD_EXISTING_ONLY->value] ?? false);
        $model->setTagsModerateAdded($conf[TagPermissionEnum::MODERATE_ADDED->value] ?? false);
        $model->setTagsModerateDeleted($conf[TagPermissionEnum::MODERATE_DELETED->value] ?? false);
        $model->setTagsShowPendingAdded($conf[TagPermissionEnum::SHOW_PENDING_ADDED->value] ?? false);
        $model->setTagsShowPendingDeleted($conf[TagPermissionEnum::SHOW_PENDING_DELETED->value] ?? false);

        return $model;
    }

    /**
     * @param TagPermissionsModel $model
     */
    public function reverseTransform(mixed $model): mixed
    {
        return [
            TagPermissionEnum::WHO_CAN_ADD->value => ['value' => $model->getTagsWhoCanAdd() ? $model->getTagsWhoCanAdd()->value : '', 'type' => ConfEnum::STRING],
            TagPermissionEnum::WHO_CAN_DELETE->value => ['value' => $model->getTagsWhoCanDelete() ? $model->getTagsWhoCanDelete()->value : '', 'type' => ConfEnum::STRING],
            TagPermissionEnum::ADD_EXISTING_ONLY->value => ['value' => $model->getTagsAddExistingOnly(), 'type' => ConfEnum::BOOLEAN],
            TagPermissionEnum::MODERATE_ADDED->value => ['value' => $model->getTagsModerateAdded(), 'type' => ConfEnum::BOOLEAN],
            TagPermissionEnum::MODERATE_DELETED->value => ['value' => $model->getTagsModerateDeleted(), 'type' => ConfEnum::BOOLEAN],
            TagPermissionEnum::SHOW_PENDING_ADDED->value => ['value' => $model->getTagsShowPendingAdded(), 'type' => ConfEnum::BOOLEAN],
            TagPermissionEnum::SHOW_PENDING_DELETED->value => ['value' => $model->getTagsShowPendingDeleted(), 'type' => ConfEnum::BOOLEAN],
        ];
    }
}
