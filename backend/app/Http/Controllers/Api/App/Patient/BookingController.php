<?php

namespace App\Http\Controllers\Api\App\Patient;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Booking\BookingPresenter;
use App\Services\Booking\BookingService;
use App\Services\Waitlist\WaitlistService;
use App\Support\AppError;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(protected BookingService $bookings, protected BookingPresenter $presenter, protected WaitlistService $waitlist) {}

    public function index(Request $request)
    {
        $params = $request->validate(Pagination::rules() + ['status' => ['sometimes', Rule::in(Booking::STATUSES)]]);

        return response()->json($this->presenter->patientList($request->user(), $params));
    }

    public function show(Request $request, int $booking)
    {
        $found = $this->presenter->patientBooking($request->user(), $booking) ?? throw AppError::notFound();

        return response()->json($this->presenter->forPatient($found, $this->waitlist->priorityBookingId($request->user())));
    }

    public function store(Request $request)
    {
        $validated = $request->validate(['task_id' => 'required|integer']);
        $booking = $this->bookings->create($request->user(), (int) $validated['task_id']);

        return response()->json($this->presenter->loadForPatient($booking), 201);
    }

    public function cancel(Request $request, int $booking)
    {
        $validated = $request->validate(['reason' => 'required|string|min:3|max:500']);
        [$cancelled, $info] = $this->bookings->cancelByPatient($request->user(), $booking, $validated['reason']);

        return response()->json($this->presenter->loadForPatient($cancelled) + $info);
    }

    public function report(Request $request, int $booking)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(config('patients.report_types'))],
            'note' => 'required|string|min:3|max:1000',
        ]);
        $report = $this->bookings->report($request->user(), $booking, $validated['type'], $validated['note']);

        return response()->json([
            'id' => $report->id,
            'booking_id' => $report->booking_id,
            'type' => $report->type,
            'note' => $report->note,
            'status' => $report->status,
            'created_at' => $report->created_at,
        ], 201);
    }
}
