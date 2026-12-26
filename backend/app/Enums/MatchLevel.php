<?php

namespace App\Enums;

enum MatchLevel: string
{
    case Strong = 'strong';
    case Partial = 'partial';
    case Weak = 'weak';

    public static function fromScore(int|float $score, int $strong = 75, int $partial = 50): self
    {
        return $score >= $strong ? self::Strong : ($score >= $partial ? self::Partial : self::Weak);
    }}
