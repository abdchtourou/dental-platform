<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactTask;
use App\Services\Admin\ContactService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContactController extends Controller
{
    public function __construct(protected ContactService $contacts) {}

    public function index(Request $request)
    {
        $rules = Pagination::rules();
        unset($rules['q']);

        return response()->json($this->contacts->list($request->validate($rules + [
            'status' => ['sometimes', Rule::in([ContactTask::OPEN, ContactTask::DONE])],
            'kind' => ['sometimes', Rule::in(ContactTask::KINDS)],
        ])));
    }

    public function done(Request $request, ContactTask $contact)
    {
        return response()->json($this->contacts->done($contact, $request->user()));
    }
}
