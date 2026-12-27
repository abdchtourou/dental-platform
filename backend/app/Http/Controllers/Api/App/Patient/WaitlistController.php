<?php

namespace App\Http\Controllers\Api\App\Patient;

use App\Http\Controllers\Controller;
use App\Services\Booking\BookingPresenter;
use App\Services\Booking\BookingService;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Http\Request;

class WaitlistController extends Controller
{
    public function __construct(
        protected WaitlistService $waitlist,
        protected BookingService $bookings,
        protected BookingPresenter $presenter,
    ) {}

    public function show(Request $request)
    {
        return response()->json($this->waitlist->current($request->user()));
    }

    /** Either a treatment (with an optional city / university), or `booking_id` for a place at the front. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'treatment' => 'required_without:booking_id|string|max:255',
            'city' => 'sometimes|nullable|string|max:255',
            'university_id' => 'sometimes|nullable|integer|exists:universities,id',
            'booking_id' => 'sometimes|integer',
            'whatsapp_consent' => 'sometimes|boolean',
        ]);
        $consent = (bool) ($data['whatsapp_consent'] ?? false);

        return response()->json(isset($data['booking_id'])
            ? $this->waitlist->joinFirst($request->user(), (int) $data['booking_id'], $consent)
            : $this->waitlist->join($request->user(), $data), 201);
    }

    public function confirm(Request $request, int $entry)
    {
        return response()->json($this->presenter->loadForPatient($this->bookings->confirmOffer($request->user(), $entry)), 201);
    }

    public function destroy(Request $request, int $entry)
    {
        $this->waitlist->leave($request->user(), $entry);

        return response()->json($this->waitlist->current($request->user()));
    }
}
