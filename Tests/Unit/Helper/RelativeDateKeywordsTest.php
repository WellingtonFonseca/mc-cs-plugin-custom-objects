<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Helper;

use MauticPlugin\CustomObjectsBundle\Helper\RelativeDateKeywords;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The relative date keywords handed to the date value builder: core's own translation keys, in the user's language.
 */
#[Group('area:campaign')]
#[Group('area:co-items')]
#[Group('risk:FLUXO')]
final class RelativeDateKeywordsTest extends TestCase
{
    public function testEveryKeywordIsTranslatedWithCoreKey(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => 'T:'.$id);

        $all = RelativeDateKeywords::all($translator);

        $this->assertSame(RelativeDateKeywords::KEYS, array_keys($all));
        $this->assertSame('T:mautic.lead.list.week_this', $all['week_this']);
        $this->assertSame('T:mautic.lead.list.anniversary', $all['anniversary']);
    }

    public function testWithoutTranslatorTheKeysThemselvesAreUsed(): void
    {
        $this->assertSame('today', RelativeDateKeywords::all(null)['today']);
    }

    public function testJsonIsSafeToEmbedInHtml(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturn('<b>&"mês"');

        $json = RelativeDateKeywords::json($translator);

        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('&', $json);
        $this->assertStringContainsString('mês', $json);
        $this->assertSame('<b>&"mês"', json_decode($json, true)['today']);
    }
}
