<?php

namespace App\Enums;

enum QuestionKind: string
{
    case Technical = 'technical';
    case Behavioral = 'behavioral';
    case FollowUp = 'follow_up';
}
