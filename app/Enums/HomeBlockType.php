<?php

namespace App\Enums;

enum HomeBlockType: string
{
    case PROMO_CAROUSEL = 'PROMO_CAROUSEL';
    case STORY_RAIL = 'STORY_RAIL';
    case HERO = 'HERO';
    case TILE_GRID = 'TILE_GRID';
    case PRODUCT_RAIL = 'PRODUCT_RAIL';
    case CRAFT_GRID = 'CRAFT_GRID';
    case BEDSHEETS_SPOTLIGHT = 'BEDSHEETS_SPOTLIGHT';
    case JEWELLERY_SPOTLIGHT = 'JEWELLERY_SPOTLIGHT';
    case PROMO_BANNER = 'PROMO_BANNER';
    case FEATURES = 'FEATURES';
    case INSTAGRAM = 'INSTAGRAM';
    case OCCASION_GRID = 'OCCASION_GRID';
    case REVIEWS_GRID = 'REVIEWS_GRID';
    case NEWSLETTER = 'NEWSLETTER';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
