<?php

namespace App\Enum;

enum DocumentType: string
{
    case LIVRE = 'livre';
    case BD = 'bd';
    case DVD = 'dvd';

    public function label(): string
    {
        return match ($this) {
            self::LIVRE => 'Livre',
            self::BD => 'Bande dessinée',
            self::DVD => 'DVD',
        };
    }
}
