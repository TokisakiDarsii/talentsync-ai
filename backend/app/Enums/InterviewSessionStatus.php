<?php

namespace App\Enums;

enum InterviewSessionStatus: string
{
    case Generating = 'generating';
    case GenerationFailed = 'generation_failed';
    case Ready = 'ready';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Abandoned = 'abandoned';
}
