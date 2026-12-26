<?php

namespace App\Enums;

enum SkillSource: string
{
    case Extracted = 'extracted';
    case Confirmed = 'confirmed';
    case Manual = 'manual';
}
