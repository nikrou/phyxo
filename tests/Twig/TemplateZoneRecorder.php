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

namespace App\Tests\Twig;

use App\Events\TemplateZoneEvent;

/**
 * Listener of the zones of the test environment (config/services_test.yaml). It adds nothing to the pages unless a
 * test gives it a content, so that the other tests and Behat see the pages unchanged.
 */
class TemplateZoneRecorder
{
    /** @var array<string, array{title: string, html: string}> */
    public static array $contentsByZone = [];

    /** @var array<string, array<string, mixed>> */
    public static array $contextsByZone = [];

    public function __invoke(TemplateZoneEvent $event): void
    {
        self::$contextsByZone[$event->getZone()] = $event->getContext();

        if (isset(self::$contentsByZone[$event->getZone()])) {
            $event->addContent(self::$contentsByZone[$event->getZone()]['html'], self::$contentsByZone[$event->getZone()]['title']);
        }
    }

    public static function reset(): void
    {
        self::$contentsByZone = [];
        self::$contextsByZone = [];
    }
}
