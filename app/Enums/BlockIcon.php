<?php

namespace App\Enums;

use Illuminate\Support\Facades\Blade;

/** What can stand above a step: one of our own drawings, or a line icon of the pack. */
enum BlockIcon: string
{
    case Controller = 'controller';
    case Headset = 'headset';
    case Fries = 'friet';
    case Keys = 'toetsen';
    case Can = 'blik';
    case Mouse = 'muis';

    // Line icons. The values stay within the 20 characters of the column.
    case LineSignup = 'line-signup';
    case LinePay = 'line-pay';
    case LineSeat = 'line-seat';
    case LineFriends = 'line-friends';
    case LineBackpack = 'line-backpack';
    case LineScreen = 'line-screen';
    case LineGamepad = 'line-gamepad';
    case LineHeadphones = 'line-headphones';
    case LineKeyboard = 'line-keyboard';
    case LinePointer = 'line-mouse';
    case LineFood = 'line-food';
    case LineDrink = 'line-drink';
    case LinePrize = 'line-prize';
    case LineTime = 'line-time';
    case LinePlace = 'line-place';
    case LineNight = 'line-night';

    public function label(): string
    {
        return match ($this) {
            self::Controller => 'Controller',
            self::Headset => 'Koptelefoon',
            self::Fries => 'Friet',
            self::Keys => 'Toetsen',
            self::Can => 'Blikje',
            self::Mouse => 'Muis',
            self::LineSignup => 'Aanmelden',
            self::LinePay => 'Betalen',
            self::LineSeat => 'Plek',
            self::LineFriends => 'Vrienden',
            self::LineBackpack => 'Meenemen',
            self::LineScreen => 'Scherm',
            self::LineGamepad => 'Controller',
            self::LineHeadphones => 'Koptelefoon',
            self::LineKeyboard => 'Toetsen',
            self::LinePointer => 'Muis',
            self::LineFood => 'Eten',
            self::LineDrink => 'Drinken',
            self::LinePrize => 'Prijs',
            self::LineTime => 'Tijd',
            self::LinePlace => 'Locatie',
            self::LineNight => 'Nacht',
        };
    }

    /** The name for <x-icon>, or null for a drawing. */
    public function symbol(): ?string
    {
        return match ($this) {
            self::LineSignup => 'clipboard-list',
            self::LinePay => 'euro',
            self::LineSeat => 'armchair',
            self::LineFriends => 'users',
            self::LineBackpack => 'backpack',
            self::LineScreen => 'monitor',
            self::LineGamepad => 'gamepad-2',
            self::LineHeadphones => 'headphones',
            self::LineKeyboard => 'keyboard',
            self::LinePointer => 'mouse',
            self::LineFood => 'utensils',
            self::LineDrink => 'cup-soda',
            self::LinePrize => 'trophy',
            self::LineTime => 'clock',
            self::LinePlace => 'map-pin',
            self::LineNight => 'moon',
            default => null,
        };
    }

    /** The two sets are offered apart, because they do not look well together in one block. */
    public function group(): string
    {
        return $this->symbol() === null ? 'Tekeningen' : 'Pictogrammen';
    }

    /** A drawing, relative to public/, for asset(). */
    public function path(): string
    {
        return "images/textures/ets-{$this->value}.webp";
    }

    /** For an <img> in the editor: the file of a drawing, or the line icon in the cream of the drawings. */
    public function url(): string
    {
        return $this->symbol() === null
            ? asset($this->path())
            : 'data:image/svg+xml,'.rawurlencode(Blade::render('<x-icon :name="$name" color="#fff1e4" />', ['name' => $this->symbol()]));
    }
}
