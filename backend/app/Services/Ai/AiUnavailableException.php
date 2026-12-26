<?php

namespace App\Services\Ai;

use RuntimeException;

/** The AI service is off, not running, too slow or missing the model. Everything else keeps working. */
class AiUnavailableException extends RuntimeException
{
}