<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\BadgeColor;
use MauticPlugin\CustomObjectsBundle\Twig\BadgeColorExtension;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('area:co-objects')]
#[Group('risk:UI')]
class BadgeColorTest extends TestCase
{
    public function testMeaningsMapToTheirColor(): void
    {
        $this->assertSame('green', BadgeColor::of('production'));
        $this->assertSame('red', BadgeColor::of('failed'));
        $this->assertSame('blue', BadgeColor::of('translation'));
        $this->assertSame('purple', BadgeColor::of('test'));
        $this->assertSame('cool-gray', BadgeColor::of('draft'));
    }

    public function testUnknownMeaningIsGray(): void
    {
        $this->assertSame('gray', BadgeColor::of('nonsense'));
        $this->assertSame('gray', BadgeColor::of(''));
        $this->assertSame('gray', BadgeColor::of('Production'), 'the match is case sensitive and strict');
    }

    public function testCssClass(): void
    {
        $this->assertSame('badge-green', BadgeColor::cssClass('production'));
        $this->assertSame('badge-gray', BadgeColor::cssClass('unknown'));
    }

    public function testTwigFilterIsRegisteredAndUsesTheMap(): void
    {
        $filters = (new BadgeColorExtension())->getFilters();
        $this->assertCount(1, $filters);
        $this->assertSame('badge_color', $filters[0]->getName());
        $this->assertSame('badge-red', ($filters[0]->getCallable())('failed'));
    }

    /** The JS twin (Assets/js/badge-color.js) must hold the same map, or the list paints another color than the server. */
    public function testJsTwinHasTheSameMap(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 3).'/Assets/js/badge-color.js');
        $this->assertSame(1, preg_match('/var MAP = \{(.*?)\};/s', $js, $m));
        preg_match_all("/'?([a-z-]+)'?: \[([^\]]*)\]/", $m[1], $rows, PREG_SET_ORDER);
        $this->assertCount(8, $rows);
        foreach ($rows as $row) {
            preg_match_all("/'([a-z]+)'/", $row[2], $meanings);
            foreach ($meanings[1] as $meaning) {
                $this->assertSame($row[1], BadgeColor::of($meaning), $meaning);
            }
        }
    }
}
