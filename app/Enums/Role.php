<?php

namespace App\Enums;

enum Role: string
{
    case Customer = 'customer';
    case Artist = 'artist';
    case Moderator = 'moderator';
    case Admin = 'admin';
}
