<?php

namespace App\Enums;

enum AcquaintanceTypesEnum: string
{
    case WITNESS = 'witness';
    case PARENTS = 'parents';
    case GRANDPARENTS = 'grandparents';
    case SIBLINGS = 'siblings';
    case GODPARENTS = 'godparents';
    case CLOSE_FAMILY = 'close_family';
    case DISTANT_FAMILY = 'distant_family';
    case CLOSE_FRIEND = 'close_friend';
    case DISTANT_FRIEND = 'distant_friend';
    case COLLEAGUE = 'colleague';
    case NEIGHBOR = 'neighbor';
    case FAMILY_FRIEND = 'family_friend';
    case PLUS_ONE = 'plus_one';
    case VENDOR = 'vendor';

    public function label(): string
    {
        return match ($this) {
            self::WITNESS => 'Świadek',
            self::PARENTS => 'Rodzice',
            self::GRANDPARENTS => 'Dziadkowie',
            self::SIBLINGS => 'Rodzeństwo',
            self::GODPARENTS => 'Rodzice chrzestni',
            self::CLOSE_FAMILY => 'Bliska rodzina',
            self::DISTANT_FAMILY => 'Daleka rodzina',
            self::CLOSE_FRIEND => 'Bliski znajomy',
            self::DISTANT_FRIEND => 'Daleki znajomy',
            self::COLLEAGUE => 'Znajomy z pracy / studiów',
            self::NEIGHBOR => 'Sąsiad',
            self::FAMILY_FRIEND => 'Znajomy rodziców',
            self::PLUS_ONE => 'Osoba towarzysząca',
            self::VENDOR => 'Obsługa / Usługodawca',
        };
    }

    public static function options(): array
    {
        return array_reduce(
            self::cases(),
            function ($carry, $case) {
                $carry[$case->value] = $case->label();

                return $carry;
            },
            []
        );
    }
}
