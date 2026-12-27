<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\ContactTask;
use App\Models\WaitlistEntry;
use App\Support\AppError;
use App\Support\Pagination;
use Illuminate\Support\Facades\DB;

/** «بحاجة تواصل»: whom the team writes to on WhatsApp, and «تم التواصل». Never changes a booking. */
class ContactService
{
    public function __construct(protected AuditLogger $audit) {}

    public function list(array $params): array
    {
        $status = $params['status'] ?? ContactTask::OPEN;
        $query = ContactTask::query()->with($this->relations())
            ->where('status', $status)
            ->when($params['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind));
        // Who waits longest comes first; the finished ones newest first.
        $status === ContactTask::OPEN ? $query->orderBy('id') : $query->orderByDesc('done_at')->orderByDesc('id');

        return Pagination::paginate($query, $params, fn (ContactTask $c) => $this->present($c))
            + ['open_count' => ContactTask::where('status', ContactTask::OPEN)->count()];
    }

    /** «تم التواصل». For an offered seat the patient's 24 hours start now. */
    public function done(ContactTask $contact, Admin $actor): array
    {
        DB::transaction(function () use ($contact, $actor) {
            // Lock order: waitlist entry, then contact task.
            $entry = $contact->waitlist_entry_id ? WaitlistEntry::whereKey($contact->waitlist_entry_id)->lockForUpdate()->first() : null;
            $contact = ContactTask::whereKey($contact->id)->lockForUpdate()->firstOrFail();
            if ($contact->status !== ContactTask::OPEN) {
                throw AppError::admin($contact->status === ContactTask::DONE ? 'contact_already_done' : 'contact_not_needed', 409);
            }
            $contact->update(['status' => ContactTask::DONE, 'done_at' => now(), 'done_by' => $actor->id]);
            $entry?->update(['contacted_at' => now(), 'offer_expires_at' => now()->addHours((int) config('waitlist.confirm_hours'))]);
            $this->audit->log($actor, 'contact_done', 'contact_task', $contact->id, ['kind' => $contact->kind]);
        }, 3);

        return $this->present($contact->refresh()->load($this->relations()));
    }

    private function relations(): array
    {
        return [
            'patient:id,full_name,phone,whatsapp_consent_at', 'student:id,full_name,phone', 'doneBy:id,full_name',
            'booking:id,task_id,student_id,status,expires_at', 'booking.student:id,full_name', 'booking.task:id,definition_id', 'booking.task.definition:id,task_name',
            'entry:id,task_name,task_id,status,offer_expires_at', 'entry.task:id,subscription_id', 'entry.task.subscription:id,student_id', 'entry.task.subscription.student:id,full_name',
        ];
    }

    private function present(ContactTask $c): array
    {
        $person = $c->patient ?? $c->student;
        $message = trans("contact.{$c->kind}", [
            'url' => config('waitlist.site_url').($c->patient_id ? '/patient/bookings' : '/student/bookings'),
            'hours' => config('waitlist.confirm_hours'),
        ], 'ar');
        // Students are written to about their work; a patient has to have agreed.
        $mayWrite = $c->student_id !== null || $c->patient->whatsapp_consent_at !== null;
        $number = self::internationalNumber($person->phone);

        return [
            'id' => $c->id,
            'kind' => $c->kind,
            'status' => $c->status,
            'recipient' => ['type' => $c->patient_id ? 'patient' : 'student', 'id' => $person->id, 'full_name' => $person->full_name, 'phone' => $person->phone],
            'treatment' => $c->entry?->task_name ?? $c->booking?->task->definition->task_name,
            'doctor' => $c->patient_id ? ($c->entry ? $c->entry->task?->subscription->student->full_name : $c->booking?->student->full_name) : null,
            'booking_status' => $c->booking?->effectiveStatus(),
            'offer_status' => $c->entry?->effectiveStatus(),
            'offer_expires_at' => $c->entry?->offer_expires_at,
            'whatsapp_consent' => $mayWrite,
            'whatsapp_url' => $mayWrite && $number ? "https://wa.me/{$number}?text=".rawurlencode($message) : null,
            'message' => $message,
            'created_at' => $c->created_at,
            'done_at' => $c->done_at,
            'done_by' => $c->doneBy?->only(['id', 'full_name']),
        ];
    }

    /** 0944 812 093, +963 944…, 00963944… -> 963944812093. Null when it is no usable number. */
    public static function internationalNumber(?string $phone): ?string
    {
        $code = config('waitlist.phone_country_code');
        $digits = preg_replace('/\D/', '', strtr((string) $phone, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9))));
        $digits = match (true) {
            str_starts_with($digits, '00') => substr($digits, 2),
            str_starts_with($digits, '0') => $code.substr($digits, 1),
            strlen($digits) === 9 && $digits[0] === '9' => $code.$digits,
            default => $digits,
        };

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }
}
