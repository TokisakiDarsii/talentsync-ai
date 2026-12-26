<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JobCategory;
use Illuminate\Http\JsonResponse;

class JobCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = JobCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return response()->json(['data' => $categories]);
    }
}