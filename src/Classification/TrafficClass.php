<?php

namespace App\Classification;

enum TrafficClass: string
{
    case Ignore = 'ignore';
    case Chat = 'chat';
    case Agent = 'agent';
}
