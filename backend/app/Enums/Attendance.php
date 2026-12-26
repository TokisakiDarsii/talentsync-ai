<?php

namespace App\Enums;

enum Attendance: string
{
    case Pending = 'pending';
    case Attended = 'attended';
    case NoShow = 'no_show';
}
