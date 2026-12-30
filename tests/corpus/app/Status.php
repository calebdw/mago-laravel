<?php

declare(strict_types=1);

namespace App;

enum Status: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
