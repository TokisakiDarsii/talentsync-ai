<?php

namespace App\Services\Resumes;

use RuntimeException;

/** A problem with the file itself. The message is safe to show to the applicant. */
class ResumeParseException extends RuntimeException
{
}