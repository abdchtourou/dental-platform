# Booking rules

Code: `app/Services/Booking/BookingService.php` (every transition), `app/Models/Booking.php` (scopes),
`config/booking.php`, `config/patients.php` (monthly limit, report types), command `bookings:expire`.

## State machine

```
                 patient books (task visible, seat free)
                                  |
                                  v
            +---------------- PENDING ----------------+------------------+
            |                 (48 h)                  |                  |
   student accepts        student rejects     patient cancels     48 h pass (job, or lazily
            |              (reason)             (reason)           on the next action)
            v                  v                   v                   v
        ACCEPTED           REJECTED       CANCELLED (by patient)    EXPIRED
            |
   +--------+---------------------+------------------------+
   |                              |                        |
student completes        student cancels (reason)   patient cancels (reason)
   v                              v                        v
  DONE                CANCELLED (by student)      CANCELLED (by patient)
```

| From \ action | accept (student) | reject (student) | complete (student) | cancel (student) | cancel (patient) | expire (job) |
|---|---|---|---|---|---|---|
| pending (not past 48 h) | accepted (409 `subscription_not_usable` if the credit expired or is held) | rejected | 409 | 409 | cancelled | – (not due) |
| pending (past 48 h) | expired + 409 `booking_expired` | expired + 409 | expired + 409 | expired + 409 | expired + 409 | expired |
| accepted | 409 | 409 | done | cancelled | cancelled | – |
| done, rejected, cancelled, expired | 409 | 409 | 409 | 409 | 409 | – |

Every 409 for a wrong state is `invalid_booking_state` with the current `status`. Terminal states:
done, rejected, cancelled, expired. Admins can't change bookings at all (hard rule, tested).

## Seat rules (one definition, used everywhere)

- **Holds a seat** (`Booking::scopeHoldingSeat`): accepted or done, or pending with `expires_at > now`.
- A seat **offered to a waiting patient** is taken too: `docs/waitlist_rules.md`.
- **Active for the patient** (`Booking::scopeActiveForPatient`): accepted, or pending with `expires_at > now`.
  A patient may have one active booking at a time. done is finished, not active.
- `seats_remaining = required_patients - bookings holding a seat` (patient directory, student task screens).
- `filled_patients = count(accepted + done)`; a task is `closed` iff `filled_patients >= required_patients`.
- After every transition: `Task::syncStatus()` then `CourseProgressService::sync()` (see Course completion).

## Course completion (decided, product decision 4)

- A **task** is complete when its patient count is reached: `filled_patients >= required_patients` (`closed`).
- A **course** (one subscription) is complete according to `config('booking.course_completion_mode')`
  (env `COURSE_COMPLETION_MODE`):

  | Mode | Complete when |
  |---|---|
  | `all_templates` (default) | the student added a task for EVERY task template of the course, and all those tasks are closed |
  | `added_tasks` | at least one task, and every task the student added is closed (the earlier rule) |

- `subscriptions.completed_at` is set when the rule becomes true and cleared when it stops being true: a
  booking is cancelled (by the student or the patient) and a task reopens, the student adds a task or raises
  `required_patients`, or an admin adds a template to the course. The student app shows `state: completed`.
- **Template changes by an admin** (`PUT /admin/courses/{id}` adding or removing a template) re-evaluate every
  subscription of that course after the course update commits (`CourseProgressService::recomputeCourse`): in
  chunks, one subscription per transaction, locking student -> subscription (the documented order; no
  patient, task or booking row is written). Idempotent: running it twice changes nothing.
- **Patients never see a completed course**: the directory excludes completed subscriptions explicitly (on
  top of excluding closed tasks), and booking one of its tasks answers 404 `task_not_found`. A doctor's card
  disappears when none of their tasks is bookable any more; if another active course still has an open
  task, the card stays with those tasks only. The admin student detail `published` flag follows the same rule.
- Tested for both modes, including an opt-in MySQL race: two bookings accepted at the same time fill the last
  two tasks of a course while the recompute runs; the course ends up complete and no deadlock occurs.

**Why a pending booking past 48 h stops holding its seat at once:** the `bookings:expire` job runs every
minute, but if the scheduler is late, stopped or not installed, the database would still say `pending`.
The rules therefore look at `expires_at` themselves: from that instant the seat is free, the patient may
book again, and any action on it marks it expired (lazily) and answers 409 `booking_expired`. The job
only catches up on the stored status and fires `BookingExpired`.

## Lock order

Every operation locks rows in ONE global order and may skip rows, but never goes backwards:

```
patient  ->  student  ->  subscription  ->  task  ->  booking
```

- The ids are read before the transaction; inside it, locks come first and every rule is re-checked after them.
- `subscription` sits between student and task because course completion is written on the
  subscription row: two transitions on different tasks of one course take turns there, so neither can
  miss the other's change. (The suggested order was patient -> student -> task -> booking; this adds one
  step and keeps the same direction.)
- Task edits/deletes (student app) lock subscription -> task; photo changes lock the task only;
  course picking locks student -> subscription; admin card hiding locks the student only; the admin-side
  completion recompute locks student -> subscription, one subscription per transaction. All follow the order.
- Transactions use `attempts: 3`, so a rare MySQL deadlock is retried instead of failing.

What each lock protects:

| Lock | Protects |
|---|---|
| patient | one active booking per patient; the monthly cancellation count and the block |
| student | the doctor's visibility (verified, card shown) while a booking is created |
| subscription | course completion (`completed_at`) |
| task | the seat count (no overbooking) |
| booking | its status (exactly one transition wins) |

## Booking (patient)

`POST /api/app/v1/patient/bookings {task_id}` (optional `Idempotency-Key`). Checks, in this order, all under the locks:

1. `booking_blocked_until` in the future: 403 `booking_blocked` (+ `blocked_until`).
2. Medical form not completed: 422 `medical_profile_required`.
3. An active booking exists: 409 `active_booking_exists`.
4. Task unknown, or its doctor / subscription not visible (unverified, card hidden, held, expired, no course): 404 `task_not_found`.
5. Task closed or no free seat: 409 `task_unavailable`.

Then: pending, `expires_at = now + 48 h`, `student_id` = the task's owner. Event `BookingCreated`.

## Cancellations and the monthly limit

- Patient cancels (pending or accepted, reason 3–500 chars): `cancelled_by = patient`. It counts toward the
  3 a month, also when the booking was accepted (**decided rule**, product decision 3: otherwise a patient
  would be stuck with an accepted booking and could never book elsewhere). Cancelling an accepted booking
  frees the seat, reopens the task and may clear course completion.
- Student cancels (accepted only, reason): `cancelled_by = student`. Frees the seat, reopens the task,
  may clear course completion. Never counts against the patient.
- Rejections and expiries never count.
- **Count** = the patient's own cancellations with `cancelled_at` in the current calendar month of
  `Asia/Damascus` (`PatientCancellations`). Derived from bookings, so it is right without any scheduled job;
  the patient app, the admin patient list and the stats read the same function. There is no counter column.
- At the 3rd own cancellation of the month, `patients.booking_blocked_until` = the 1st of next month,
  00:00 Damascus time. The block ends by itself at that instant.

## Phones

The doctor's phone (patient view) and the patient's phone (student view) appear only when the booking is
accepted or done; otherwise `phone: null`. A student's email, university number and device never appear.

## Reports

`POST /api/app/v1/patient/bookings/{id}/report {type, note}`: only on accepted or done bookings, one open
report per booking (409 `report_already_open`). Types: `config('patients.report_types')`.

## Assumptions (open product questions in docs/TODO.md)

1. (Decided, no longer open: a patient may cancel an ACCEPTED booking and it counts. See Cancellations.)
2. The student marks a booking DONE (`/complete`); the seat stays used. Patient confirmation is a later wave.
3. Any action on a pending booking past 48 h marks it expired and answers 409 `booking_expired`.
4. Deleting a task is refused if it has any booking at all (history is kept).
