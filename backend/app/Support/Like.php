<?php

namespace App\Support;

class Like
{
    /** Escapes % _ and \ so user input is matched literally inside a LIKE pattern. */
    public static function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}