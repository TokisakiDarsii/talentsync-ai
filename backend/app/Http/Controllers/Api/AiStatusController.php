<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ai\OllamaClient;
use Illuminate\Http\JsonResponse;

class AiStatusController extends Controller
{
    // Never includes the server address: that is configuration, not something to show in the browser.
    public function show(OllamaClient $client): JsonResponse
    {
        return response()->json(['data' => $client->status()]);
    }
}