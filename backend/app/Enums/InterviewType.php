<?php

namespace App\Enums;

enum InterviewType: string
{
    case Video = 'video';
    case Phone = 'phone';
    case InPerson = 'in_person';
}
