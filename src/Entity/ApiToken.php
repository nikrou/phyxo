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

use App\Enum\ApiTokenScope;
use App\Repository\ApiTokenRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Only a SHA-256 hash of the token is stored: the plain token is shown once, at creation.
 */
#[ORM\Table(name: 'api_tokens')]
#[ORM\Entity(repositoryClass: ApiTokenRepository::class)]
class ApiToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $last_used_at = null;

    #[ORM\Column(type: Types::STRING, length: 50, options: ['default' => 'read'])]
    private string $scopes;

    /**
     * @param array<ApiTokenScope> $scopes
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(type: Types::STRING, length: 100)]
        private string $name,
        #[ORM\Column(type: Types::STRING, length: 64, unique: true)]
        private string $token_hash,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $created_at,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        private ?DateTimeImmutable $expires_at = null,
        array $scopes = [ApiTokenScope::READ],
    ) {
        $this->scopes = implode(',', array_intersect(ApiTokenScope::values(), array_column($scopes, 'value')));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getTokenHash(): string
    {
        return $this->token_hash;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->created_at;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expires_at;
    }

    /**
     * @return list<ApiTokenScope>
     */
    public function getScopes(): array
    {
        return array_map(ApiTokenScope::from(...), explode(',', $this->scopes));
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expires_at instanceof DateTimeImmutable && $this->expires_at <= $now;
    }

    public function getLastUsedAt(): ?DateTimeImmutable
    {
        return $this->last_used_at;
    }

    public function setLastUsedAt(DateTimeImmutable $lastUsedAt): self
    {
        $this->last_used_at = $lastUsedAt;

        return $this;
    }
}
