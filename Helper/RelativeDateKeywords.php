<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Helper;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the date value builder (Assets/js/date-value-builder.js) shares with the server: core's relative keywords in the
 * user's language (core matches the stored text exactly). Copy of mautic-patches-bundle-5 Service/RelativeDateKeywords.php.
 */
final class RelativeDateKeywords
{
    public const KEYS = ['today', 'tomorrow', 'yesterday', 'week_this', 'week_next', 'week_last', 'month_this', 'month_next', 'month_last', 'year_this', 'year_next', 'year_last', 'anniversary'];

    /**
     * @return array<string, string>
     */
    public static function all(?TranslatorInterface $translator): array
    {
        $dates = [];
        foreach (self::KEYS as $key) {
            $dates[$key] = $translator ? $translator->trans('mautic.lead.list.'.$key) : $key;
        }

        return $dates;
    }

    public static function json(?TranslatorInterface $translator): string
    {
        return (string) json_encode(self::all($translator), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    }
}
