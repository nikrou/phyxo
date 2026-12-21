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

use App\Enum\UserStatusType;

class TagPermissionsModel
{
    private ?UserStatusType $tags_who_can_add = null;
    private ?UserStatusType $tags_who_can_delete = null;
    private bool $tags_add_existing_only = false;
    private bool $tags_moderate_added = false;
    private bool $tags_moderate_deleted = false;
    private bool $tags_show_pending_added = false;
    private bool $tags_show_pending_deleted = false;

    public function getTagsWhoCanAdd(): ?UserStatusType
    {
        return $this->tags_who_can_add;
    }

    public function setTagsWhoCanAdd(?UserStatusType $tags_who_can_add = null): self
    {
        $this->tags_who_can_add = $tags_who_can_add;

        return $this;
    }

    public function getTagsWhoCanDelete(): ?UserStatusType
    {
        return $this->tags_who_can_delete;
    }

    public function setTagsWhoCanDelete(?UserStatusType $tags_who_can_delete = null): self
    {
        $this->tags_who_can_delete = $tags_who_can_delete;

        return $this;
    }

    public function getTagsAddExistingOnly(): bool
    {
        return $this->tags_add_existing_only;
    }

    public function setTagsAddExistingOnly(bool $tags_add_existing_only): self
    {
        $this->tags_add_existing_only = $tags_add_existing_only;

        return $this;
    }

    public function getTagsModerateAdded(): bool
    {
        return $this->tags_moderate_added;
    }

    public function setTagsModerateAdded(bool $tags_moderate_added): self
    {
        $this->tags_moderate_added = $tags_moderate_added;

        return $this;
    }

    public function getTagsModerateDeleted(): bool
    {
        return $this->tags_moderate_deleted;
    }

    public function setTagsModerateDeleted(bool $tags_moderate_deleted): self
    {
        $this->tags_moderate_deleted = $tags_moderate_deleted;

        return $this;
    }

    public function getTagsShowPendingAdded(): bool
    {
        return $this->tags_show_pending_added;
    }

    public function setTagsShowPendingAdded(bool $tags_show_pending_added): self
    {
        $this->tags_show_pending_added = $tags_show_pending_added;

        return $this;
    }

    public function getTagsShowPendingDeleted(): bool
    {
        return $this->tags_show_pending_deleted;
    }

    public function setTagsShowPendingDeleted(bool $tags_show_pending_deleted): self
    {
        $this->tags_show_pending_deleted = $tags_show_pending_deleted;

        return $this;
    }
}
