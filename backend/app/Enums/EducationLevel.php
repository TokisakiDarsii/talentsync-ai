<?php

namespace App\Enums;

enum EducationLevel: string
{
    case None = 'none';
    case HighSchool = 'high_school';
    case Associate = 'associate';
    case Bachelor = 'bachelor';
    case Master = 'master';
    case Doctorate = 'doctorate';

    public function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::HighSchool => 1,
            self::Associate => 2,
            self::Bachelor => 3,
            self::Master => 4,
            self::Doctorate => 5,
        };
    }}
