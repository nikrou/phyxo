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

namespace App;

use App\DependencyInjection\Compiler\ExtensionPass;
use Override;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;
    use IdentityGeneratorTrait;

    private ?string $releaseCacheDir = null;

    #[Override]
    public function getProjectDir(): string
    {
        return realpath(__DIR__ . '/../') ?: dirname(__DIR__);
    }

    #[Override]
    public function getCacheDir(): string
    {
        return $this->getReleaseCacheDir() . '/main/';
    }

    /**
     * The cache of a release is never read by another one: once the files are replaced (by the web update of an older
     * release, or by hand), its compiled container and templates would refer to code that no longer exists.
     */
    protected function getReleaseCacheDir(): string
    {
        return $this->releaseCacheDir ??= $this->getProjectDir() . '/var/cache/' . $this->environment . '/' . self::readCoreVersion($this->getProjectDir());
    }

    /**
     * Read before the container exists, so from config/parameters.yaml itself.
     */
    public static function readCoreVersion(string $projectDir): string
    {
        $parameters = is_readable($projectDir . '/config/parameters.yaml') ? (string) file_get_contents($projectDir . '/config/parameters.yaml') : '';
        if (preg_match('/^\s*core_version:\s*[\'"]?([\w.+-]+)/m', $parameters, $matches) === 1) {
            return $matches[1];
        }

        return 'unknown';
    }

    #[Override]
    protected function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new ExtensionPass());
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
