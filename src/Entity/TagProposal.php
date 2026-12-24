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

namespace App\Entity;

use App\Enum\TagProposalAction;
use App\Repository\TagProposalRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use LogicException;

/**
 * Change of the tags of an image waiting for an administrator. ImageTag only holds the tags an image really has.
 */
#[ORM\Entity(repositoryClass: TagProposalRepository::class)]
#[ORM\Table(name: 'tag_proposals')]
class TagProposal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    /**
     * There is a tag or the name of a tag to create, never both: a tag is created only when its proposal is validated.
     */
    private function __construct(
        #[ORM\ManyToOne(targetEntity: Image::class)]
        #[ORM\JoinColumn(name: 'image_id', nullable: false, onDelete: 'CASCADE')]
        private Image $image,
        #[ORM\Column(type: Types::STRING, length: 10, enumType: TagProposalAction::class)]
        private TagProposalAction $action,
        #[ORM\ManyToOne(targetEntity: Tag::class)]
        #[ORM\JoinColumn(name: 'tag_id', nullable: true, onDelete: 'CASCADE')]
        private ?Tag $tag,
        #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
        private ?string $new_tag_name,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'proposed_by', nullable: true, onDelete: 'SET NULL')]
        private ?User $proposed_by,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $created_at,
    ) {
    }

    public static function addition(Image $image, Tag $tag, ?User $user): self
    {
        return new self($image, TagProposalAction::ADD, $tag, null, $user, new DateTimeImmutable());
    }

    public static function additionOfNewTag(Image $image, string $name, ?User $user): self
    {
        return new self($image, TagProposalAction::ADD, null, $name, $user, new DateTimeImmutable());
    }

    public static function deletion(Image $image, Tag $tag, ?User $user): self
    {
        return new self($image, TagProposalAction::DELETE, $tag, null, $user, new DateTimeImmutable());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getImage(): Image
    {
        return $this->image;
    }

    public function getAction(): TagProposalAction
    {
        return $this->action;
    }

    public function getTag(): ?Tag
    {
        return $this->tag;
    }

    public function getTagName(): string
    {
        return $this->tag?->getName() ?? $this->new_tag_name ?? throw new LogicException('A tag proposal has a tag or the name of a new one.');
    }

    public function getProposedBy(): ?User
    {
        return $this->proposed_by;
    }

    /**
     * Null for the proposals made before Phyxo 6, which did not record it.
     */
    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->created_at;
    }
}
