<?php

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingPresenter;
use App\Services\Booking\BookingService;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The student's booking inbox and the student-side transitions. */
class BookingController extends Controller
{
    public function __construct(protected BookingService $bookings, protected BookingPresenter $presenter) {}

    public function index(Request $request)
    {
        $params = $request->validate(Pagination::rules() + ['status' => ['sometimes', Rule::in(Booking::STATUSES)]]);

        return response()->json($this->presenter->studentList($request->user()->id, $params));
    }

    public function accept(Request $request, int $booking)
    {
        return response()->json($this->presenter->loadForStudent($this->bookings->accept($request->user(), $booking)));
    }

    public function reject(Request $request, int $booking)
    {
        $validated = $request->validate(['reason' => 'required|string|min:3|max:500']);

        return response()->json($this->presenter->loadForStudent($this->bookings->reject($request->user(), $booking, $validated['reason'])));
    }

    public function cancel(Request $request, int $booking)
    {
        $validated = $request->validate(['reason' => 'required|string|min:3|max:500']);

        return response()->json($this->presenter->loadForStudent($this->bookings->cancelByStudent($request->user(), $booking, $validated['reason'])));
    }

    public function complete(Request $request, int $booking)
    {
        return response()->json($this->presenter->loadForStudent($this->bookings->complete($request->user(), $booking)));
    }
}
