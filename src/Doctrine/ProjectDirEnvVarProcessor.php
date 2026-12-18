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

namespace App\Doctrine;

use Closure;
use Override;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/**
 * Replaces %kernel.project_dir% in an environment variable, as in "sqlite:///%kernel.project_dir%/db/phyxo.db".
 *
 * The "resolve:" processor of Symfony would also do it, but it reads any other %...% as a parameter, and a database
 * URL holds URL-encoded passwords (the installer writes them so), which would then break.
 */
class ProjectDirEnvVarProcessor implements EnvVarProcessorInterface
{
    public const string PLACEHOLDER = '%kernel.project_dir%';

    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projectDir)
    {
    }

    #[Override]
    public function getEnv(string $prefix, string $name, Closure $getEnv): string
    {
        return str_replace(self::PLACEHOLDER, $this->projectDir, (string) $getEnv($name));
    }

    #[Override]
    public static function getProvidedTypes(): array
    {
        return ['project_dir' => 'string'];
    }
}
