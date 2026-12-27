<?php

namespace App\Enums;

/** Which part of a photo must stay in sight when it is cropped. */
enum ImageFocus: string
{
    case TopLeft = 'top-left';
    case Top = 'top';
    case TopRight = 'top-right';
    case Left = 'left';
    case Center = 'center';
    case Right = 'right';
    case BottomLeft = 'bottom-left';
    case Bottom = 'bottom';
    case BottomRight = 'bottom-right';

    public function label(): string
    {
        return match ($this) {
            self::TopLeft => 'Linksboven',
            self::Top => 'Boven',
            self::TopRight => 'Rechtsboven',
            self::Left => 'Links',
            self::Center => 'Midden',
            self::Right => 'Rechts',
            self::BottomLeft => 'Linksonder',
            self::Bottom => 'Onder',
            self::BottomRight => 'Rechtsonder',
        };
    }

    /** The CSS value for object-position. */
    public function objectPosition(): string
    {
        return match ($this) {
            self::TopLeft => '0% 0%',
            self::Top => '50% 0%',
            self::TopRight => '100% 0%',
            self::Left => '0% 50%',
            self::Center => '50% 50%',
            self::Right => '100% 50%',
            self::BottomLeft => '0% 100%',
            self::Bottom => '50% 100%',
            self::BottomRight => '100% 100%',
        };
    }
}
