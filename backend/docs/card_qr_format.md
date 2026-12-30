# Card QR codes and activation

Each printed scratch card carries two QR codes and two codes for humans.

| Where | What | Content |
|---|---|---|
| Outside (visible) | Serial QR | the serial, e.g. `DM-000123` |
| Under the scratch layer | Activation QR | `v1:<serial>:<activation_code>` |
| Under the scratch layer, printed | Backup code | `XXXX-XXXX-XXXX` (typed by hand if the QR can't be read) |

## Activation QR payload (version 1)

```
v1:DM-000123:7KQ4ZP2M9XH3TR8WCN5BVJ6Y
```

- `v1` is the format version. The app must reject any other prefix with "unsupported card".
- `<serial>` is the canonical serial (`PFX-` + 6 digits).
- `<activation_code>` is the 24-character activation code (alphabet without 0/O/1/I/L).
- Separator `:`. Neither part can contain `:`.

The student app parses the payload and calls the API with the parts **separately**. First
`POST /api/app/v1/activations/check`, which answers how many courses the card opens and leaves it unused;
then, with the picked courses, the activation itself:

```http
POST /api/app/v1/activations
Authorization: Bearer <student token>
{ "serial": "DM-000123", "code": "7KQ4ZP2M9XH3TR8WCN5BVJ6Y", "method": "qr", "device_id": "<stable device id>",
  "course_ids": [2, 5] }
```

For the backup code: `"method": "manual"` and `"code": "ABCD-EFGH-JKLM"`. Case, spaces and dashes in the
code don't matter; `dm-123`, `DM123` and `DM-000123` are the same serial.

The CSV export (today) has the columns `serial, activation_code, backup_code`; the future PDF export
renders the Activation QR from `v1:` + serial + `:` + activation_code.

## Server rules (summary)

Checks run in a fixed order and stop at the first failure; every attempt is recorded in
`activation_attempts` (serial only, never the code):

| # | code | HTTP | counted |
|---|---|---|---|
| 1 | `RATE_LIMITED` (with `retry_after`) | 429 | no |
| 2 | `NOT_VERIFIED` | 403 | no |
| – | `FREE_COURSE_FIRST` (a term is running and its free course is not chosen) | 422 | no |
| – | `MANUAL_ENTRY_BLOCKED` (with `retry_after`) | 423 | no |
| 3 | `CODE_INVALID` (unknown serial or wrong code: identical) | 422 | **yes** |
| 4 | `BATCH_NOT_DELIVERED` / `BATCH_DISABLED` | 422 | no |
| 5 | `UNIVERSITY_WRONG` | 422 | no |
| 6 | `PAUSED_UNIVERSITY` | 422 | no |
| 7 | `EXPIRED` (only if `ACTIVATION_DEADLINE_DAYS` is set) | 422 | no |
| 8 | `USED_ALREADY` | 409 | **yes** |
| 9 | `TOO_MANY_COURSES` (with `course_count`, `available`) | 422 | no |

- **Check, then activate.** Both run every check above. A passed check is not recorded and resets nothing;
  a failed one is an attempt like any other.
- **Courses.** `course_ids` holds exactly as many courses as the card opens. The free course is not counted,
  unless the locked courses are too few: then it joins the card (`free_course_id` of the check), keeps its
  tasks and bookings, and the student has no free course left this term. Its end date never gets earlier.
- 5 counted failures within 15 minutes freeze the **student** and the **device** for 15 minutes from
  the 5th failure. Attempts during a freeze are recorded but don't count and don't extend it.
  A successful activation resets the counters.
- **Assumption:** the backup code is the weaker secret (~59 bits, typed by hand). After 10 failed
  manual attempts on one serial within 24 hours, by anyone, manual entry for that serial is blocked
  for 24 hours (`MANUAL_ENTRY_BLOCKED`); the QR keeps working. The block is decided on the serial
  string alone, so it behaves identically for serials that don't exist.
- Thresholds: `config/activation.php`. Messages (Arabic): `lang/ar/activation.php`.
