# Waiting list and «بحاجة تواصل»

Code: `app/Services/Waitlist/WaitlistService.php`, `ContactQueue.php`, `BookingService::confirmOffer()`,
`app/Services/Admin/ContactService.php`, `config/waitlist.php`, command `waitlist:run` (every minute).

## A turn (`waitlist_entries`)

```
waiting --seat found--> offered --patient confirms--> confirmed (an ordinary pending booking, 48 h)
   |  ^                    |--- patient leaves ------> left    --> seat goes to the next one
   |  +--- seat is gone ---+--- 24 h pass -----------> lapsed  --> seat goes to the next one
   +--- patient leaves, or books the same treatment --> left
```

- One open turn per patient. Same conditions as booking: medical form, not blocked, no active booking.
- WhatsApp consent is required once (`patients.whatsapp_consent_at`); the turn is not saved without it.
- A turn is for a treatment name, with an optional city and university. It is refused (`seats_available`)
  while a matching seat can be booked.
- **Front of the list**: from the patient's newest booking when it was rejected or expired, once per booking.
  Same treatment and city, before everybody without priority. The student of that booking is left out,
  otherwise the seat they just refused would come straight back.
- Leaving and lapsing never count as cancellations.

## An offered seat

- It is **taken for everybody else** (`WaitlistEntry::scopeHoldingSeat`): the search, `Task::seatsInUse()` and
  booking all count it. The student's own pages do not: the student hears of it when the patient confirms.
- The **24 hours start when the team presses «تم التواصل»**. Until then the offer has no end.
- Order: priority first, then the oldest turn. A patient who can't book now (blocked, no medical form, active
  booking) is passed over and keeps the place.
- Seats are offered under the task's lock, in the transaction that freed them (reject, cancel, expiry, a new
  task, more seats). `waitlist:run` finds the rest (a card shown again, a course back, a block that ended).
- When the seat can't be booked any more (card hidden, credit over, task deleted) the patient goes back to
  waiting with the same place.
- Booking another seat from the search ends an offered turn; its seat goes to the next one.

## Lock order

`patient -> student -> subscription -> task -> booking -> waitlist entry -> contact task`

## Students

`waiting_patients` on templates and tasks: waiting turns (not offered ones) that match the student's
university. `null` means some, but fewer than `exact_count_from` (5). Nothing about the patients. Only verified
students reach these endpoints.

## «بحاجة تواصل» (`contact_tasks`)

| kind | to | added when | removed (cancelled) when |
|---|---|---|---|
| `new_booking` | student | a booking is created | it is answered, cancelled or expires first |
| `seat_offered` | patient | a seat is offered | the offer ends first |
| `booking_answered` | patient | accepted, rejected, or cancelled by the student | – |

The WhatsApp texts (`lang/ar/contact.php`) carry no names and nothing medical, only a link. Without the
patient's consent there is no WhatsApp link (`whatsapp_url` null); the team can phone. Nothing here changes a
booking: «تم التواصل» only closes the line and starts the 24 hours. It is written to the audit log.

`APP_WEB_URL` must be the address of the website in production.
