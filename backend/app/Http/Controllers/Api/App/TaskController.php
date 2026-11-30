<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Services\App\StudentTaskService;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(protected StudentTaskService $tasks) {}

    public function store(Request $request, int $subscription)
    {
        $validated = $request->validate([
            'definition_id' => 'required|integer',
            'description' => $this->descriptionRule('required'),
            'required_patients' => 'required|integer|min:1|max:1000',
            'images' => 'sometimes|array|max:'.config('tasks.images.max_per_task'),
            'images.*' => $this->imageRule(),
        ]);

        return response()->json($this->tasks->add($request->user(), $subscription, $validated, $request->file('images', [])), 201);
    }

    public function update(Request $request, int $task)
    {
        $validated = $request->validate([
            'description' => $this->descriptionRule('required_without:required_patients'),
            'required_patients' => 'required_without:description|integer|min:1|max:1000',
        ]);

        return response()->json($this->tasks->update($request->user(), $task, $validated));
    }

    public function destroy(Request $request, int $task)
    {
        return response()->json($this->tasks->delete($request->user(), $task));
    }

    public function storeImages(Request $request, int $task)
    {
        $request->validate([
            'images' => 'required|array|min:1|max:'.config('tasks.images.max_per_task'),
            'images.*' => $this->imageRule(),
        ]);

        return response()->json($this->tasks->addImages($request->user(), $task, $request->file('images', [])), 201);
    }

    public function destroyImage(Request $request, int $task, int $image)
    {
        return response()->json($this->tasks->deleteImage($request->user(), $task, $image));
    }

    private function descriptionRule(string $presence): string
    {
        return "{$presence}|string|min:".config('tasks.description_min').'|max:'.config('tasks.description_max');
    }

    /** `mimetypes` checks the type detected from the file content, not the extension. */
    private function imageRule(): string
    {
        return 'file|max:'.config('tasks.images.max_upload_kb').'|mimetypes:'.implode(',', array_keys(config('tasks.images.allowed_mimes')));
    }
}
