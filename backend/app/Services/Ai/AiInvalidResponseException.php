<?php

namespace App\Services\Ai;

use RuntimeException;

/** The AI answered, but not with something that can be trusted or used. */
class AiInvalidResponseException extends RuntimeException
{
}