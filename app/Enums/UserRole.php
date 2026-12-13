<?php

namespace App\Enums;

enum UserRole: string
{
    case Person = 'person';
    case Company = 'company';
    case Admin = 'admin';
}
