<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\TaskImage;
use App\Services\Admin\TaskImageModerationService;
use Illuminate\Http\Request;

class TaskImageController extends Controller
{
    public function __construct(protected TaskImageModerationService $moderation) {}

    public function destroy(Request $request, TaskImage $taskImage)
    {
        $validated = $request->validate(['reason' => 'required|string|min:3|max:500']);

        return response()->json($this->moderation->remove($taskImage, $validated['reason'], $request->user()));
    }
}
