<?php

declare(strict_types=1);

namespace App\Enums;

enum MenuCategory: string
{
    case FOOD = 'FOOD';
    case DRINK = 'DRINK';
    case DESSERT = 'DESSERT';
}
