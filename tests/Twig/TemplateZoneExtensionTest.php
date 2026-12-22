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
use App\Twig\TemplateZoneExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class TemplateZoneExtensionTest extends TestCase
{
    public function testAZoneWithoutListenerIsEmpty(): void
    {
        $this->assertSame('<p></p>', $this->render('<p>{% for content in template_zone("picture_sidebar") %}{{ content.html }}{% endfor %}</p>', new EventDispatcher()));
    }

    public function testTheListenersOfTheZoneAddTheirContentsInTheOrderOfTheirPriority(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(TemplateZoneEvent::eventName('picture_sidebar'), fn (TemplateZoneEvent $event) => $event->addContent('<b>second</b>', 'Second'));
        $dispatcher->addListener(TemplateZoneEvent::eventName('picture_sidebar'), fn (TemplateZoneEvent $event) => $event->addContent('<i>first</i>', 'First'), 10);
        $dispatcher->addListener(TemplateZoneEvent::eventName('album_after_thumbnails'), fn (TemplateZoneEvent $event) => $event->addContent('other zone'));

        $this->assertSame(
            '<dt>First</dt><dd><i>first</i></dd><dt>Second</dt><dd><b>second</b></dd>',
            $this->render('{% for content in template_zone("picture_sidebar") %}<dt>{{ content.title }}</dt><dd>{{ content.html|raw }}</dd>{% endfor %}', $dispatcher)
        );
    }

    public function testTheListenerReceivesTheContextOfTheTemplate(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            TemplateZoneEvent::eventName('picture_sidebar'),
            fn (TemplateZoneEvent $event) => $event->addContent(sprintf('%s:%d', $event->getZone(), $event->getContext()['image_id']))
        );

        $this->assertSame(
            'picture_sidebar:42',
            $this->render('{% for content in template_zone("picture_sidebar", {image_id: id}) %}{{ content.html }}{% endfor %}', $dispatcher, ['id' => 42])
        );
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function render(string $template, EventDispatcher $dispatcher, array $variables = []): string
    {
        $twig = new Environment(new ArrayLoader(['template' => $template]));
        $twig->addExtension(new TemplateZoneExtension($dispatcher));

        return $twig->render('template', $variables);
    }
}
