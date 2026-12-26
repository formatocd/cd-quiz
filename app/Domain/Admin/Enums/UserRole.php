<?php

namespace App\Domain\Admin\Enums;

enum UserRole: string
{
    case SuperAdmin = 'superadmin';
    case Creator = 'creator';
}
