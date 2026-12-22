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

namespace App\Tests\DependencyInjection;

use App\DependencyInjection\Compiler\ExtensionPass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ExtensionPassTest extends TestCase
{
    /**
     * @param array<string, mixed>             $subscribedEvents
     * @param list<array{string, string, int}> $expected
     */
    #[DataProvider('subscribedEvents')]
    public function testReadsEveryFormOfSubscribedEvents(array $subscribedEvents, array $expected): void
    {
        $this->assertSame($expected, ExtensionPass::getListeners($subscribedEvents));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<array{string, string, int}>}>
     */
    public static function subscribedEvents(): iterable
    {
        yield 'method name' => [['block' => 'addBlock'], [['block', 'addBlock', 0]]];
        yield 'method and priority' => [['block' => ['addBlock', 10]], [['block', 'addBlock', 10]]];
        yield 'several methods' => [['block' => [['addBlock', 10], ['logBlock']]], [['block', 'addBlock', 10], ['block', 'logBlock', 0]]];
        yield 'named keys' => [['block' => ['method' => 'addBlock', 'priority' => -5]], [['block', 'addBlock', -5]]];
        yield 'several named keys' => [['block' => [['method' => 'addBlock'], ['method' => 'logBlock', 'priority' => 3]]], [['block', 'addBlock', 0], ['block', 'logBlock', 3]]];
    }

    public function testTheTemplatesOfEachPluginAreANamespaceNamedAfterThePlugin(): void
    {
        $pluginsDir = __DIR__ . '/../tmp/plugins/' . bin2hex(random_bytes(8));
        $filesystem = new Filesystem();
        $filesystem->mkdir([$pluginsDir . '/OpenStreetMap/templates', $pluginsDir . '/CommandsOnly/Command']);
        $filesystem->touch($pluginsDir . '/templates');

        try {
            $this->assertSame(['OpenStreetMap' => $pluginsDir . '/OpenStreetMap/templates'], ExtensionPass::findPluginTemplateDirs($pluginsDir));
        } finally {
            $filesystem->remove(dirname($pluginsDir));
        }
    }
}
