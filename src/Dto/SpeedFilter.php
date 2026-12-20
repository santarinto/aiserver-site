<?php

namespace App\Dto;

enum SpeedFilter: string
{
    case All = 'all';
    case Agent = 'agent';
    case Chat = 'chat';
}
