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

namespace App\ApiResource\Input;

use ApiPlatform\Metadata\ApiProperty;
use App\Enum\ApiTokenScope;
use DateTimeImmutable;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class CreateApiTokenInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $name = '';

    #[Assert\GreaterThan('now')]
    public ?DateTimeImmutable $expiresAt = null;

    /**
     * @var string[]
     */
    #[ApiProperty(schema: ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['read', 'write', 'admin']], 'default' => ['read']])]
    #[Assert\Count(min: 1)]
    #[Assert\Choice(callback: [ApiTokenScope::class, 'values'], multiple: true)]
    public array $scopes = ['read'];

    /**
     * @return list<ApiTokenScope>
     */
    public function toScopes(): array
    {
        return array_values(array_filter(array_map(ApiTokenScope::tryFrom(...), $this->scopes)));
    }

    #[Assert\Callback]
    public function validateAdminScope(ExecutionContextInterface $context): void
    {
        if ($this->toScopes() !== [] && !ApiTokenScope::allowAnyRequest($this->toScopes())) {
            $context->buildViolation('The scope "admin" also needs the scope "read" or "write".')->atPath('scopes')->addViolation();
        }
    }
}
