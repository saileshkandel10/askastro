<?php

namespace App\Modules\Identity\Enums;

enum AddressType: string
{
    case Home = 'home';
    case Work = 'work';
    case Other = 'other';
}
