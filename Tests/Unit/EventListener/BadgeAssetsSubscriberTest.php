<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\EventListener;

use Mautic\CoreBundle\CoreEvents;
use Mautic\CoreBundle\Event\CustomContentEvent;
use MauticPlugin\CustomObjectsBundle\EventListener\BadgeAssetsSubscriber;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:co-objects')]
#[Group('risk:UI')]
class BadgeAssetsSubscriberTest extends TestCase
{
    public function testSubscribesToCustomContent(): void
    {
        $this->assertArrayHasKey(CoreEvents::VIEW_INJECT_CUSTOM_CONTENT, BadgeAssetsSubscriber::getSubscribedEvents());
    }

    public function testInjectsCssAndJsOnPageHeaderOnly(): void
    {
        $subscriber = new BadgeAssetsSubscriber();

        $event = new CustomContentEvent('view', 'page.header.left');
        $subscriber->injectViewCustomContent($event);
        $content = implode('', $event->getContent());
        $this->assertStringContainsString('/plugins/CustomObjectsBundle/Assets/css/badges.css?v=', $content);
        $this->assertStringContainsString('/plugins/CustomObjectsBundle/Assets/js/badge-color.js?v=', $content);

        $other = new CustomContentEvent('view', 'page.header.right');
        $subscriber->injectViewCustomContent($other);
        $this->assertSame([], $other->getContent());
    }

    public function testAssetFilesExist(): void
    {
        $this->assertFileExists(dirname(__DIR__, 3).'/'.BadgeAssetsSubscriber::CSS);
        $this->assertFileExists(dirname(__DIR__, 3).'/'.BadgeAssetsSubscriber::JS);
    }
}
