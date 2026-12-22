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

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\ClearCacheAfterCodeChangeSubscriber;
use Override;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The cache is cleared before the response is sent: the browser follows the redirection of an update at once.
 */
class ClearCacheAfterCodeChangeSubscriberTest extends TestCase
{
    private string $workspace;
    private Kernel $kernel;
    private string $compiledTemplate;

    #[Override]
    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/phyxo_clear_cache_' . bin2hex(random_bytes(6));
        $this->kernel = new class($this->workspace) extends Kernel {
            public function __construct(private readonly string $workspace)
            {
                parent::__construct('prod', false);
            }

            #[Override]
            public function registerBundles(): iterable
            {
                return [new FrameworkBundle()];
            }

            #[Override]
            public function registerContainerConfiguration(LoaderInterface $loader): void
            {
            }

            #[Override]
            public function getProjectDir(): string
            {
                return $this->workspace;
            }
        };
        $this->kernel->boot();
        // cache:clear keeps a container built during the current request
        touch((string) new ReflectionObject($this->kernel->getContainer())->getFileName(), time() - 3600);
        $this->compiledTemplate = $this->kernel->getCacheDir() . '/template.php';
        new Filesystem()->dumpFile($this->compiledTemplate, '<?php');
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        new Filesystem()->remove($this->workspace);
    }

    public function testTheCacheIsClearedBeforeTheResponseIsSentWhenTheCodeChanged(): void
    {
        $request = new Request();
        $request->attributes->set(ClearCacheAfterCodeChangeSubscriber::CLEAR_CACHE_ATTRIBUTE, true);

        $this->dispatchResponse($request);

        $this->assertFileDoesNotExist($this->compiledTemplate);
    }

    public function testTheCacheIsKeptWhenTheCodeDidNotChange(): void
    {
        $this->dispatchResponse(new Request());

        $this->assertFileExists($this->compiledTemplate);
    }

    private function dispatchResponse(Request $request): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new ClearCacheAfterCodeChangeSubscriber($this->kernel));
        $dispatcher->dispatch(new ResponseEvent($this->kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()), KernelEvents::RESPONSE);
    }
}
