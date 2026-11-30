# Relational design
| ERD table | Key and relationships | Purpose and extensions |
|---|---|---|
| users | user_id; verified_by_id → users | Identity, account approval, roles. Unique email and student number. Optional phone from profile model. |
| student_verifications | verification_id; student_id/reviewed_by_id → users | Two private document filenames, timestamps and decision; added feedback. The repeated student_id in the image is represented once. Latest submission controls lending eligibility. |
| labs | lab_id; unique lab_code | Location, capacity, lifecycle and closure reason. Four named labs. |
| spaces | space_id; lab_id → labs | Room or workstation; unique code within its lab. |
| lab_reservations | reservation_id; user_id → users; space_id → spaces | Date, half-open time interval, purpose, status, unique QR. Added checked_in_at/by for one-time check-in during the slot. |
| equipment | equipment_id; lab_id → labs; approved_by_id → users | Unique asset code, owner, condition and lending state. Added description and opaque QR token for catalogue details. |
| borrowing | borrowing_id; student_id/inspected_by_id → users; equipment_id → equipment | Requested pickup separate from actual checkout, expected return date, purpose, QR token and inspection remarks. |
| violations | violation_id; student_id/recorded_by_id → users; optional borrowing_id → borrowing | Manual or automatic incident. Unique (borrowing_id, violation_type) permits one late and one damage/loss incident per loan. |
| penalties | penalty_id; unique violation_id → violations; issued_by_id → users | Money is DECIMAL(10,2). Added due date and receipt token. demerit_points is authoritative. Ambiguous issue_points is intentionally omitted pending clarification. |
| privilege_restrictions | restriction_id; student_id → users; optional source_penalty_id → penalties | Scope, inclusive dates, reason and cancellation. |
| payment_records (supporting ledger) | payment_id; penalty_id → penalties; recorded_by → users | Records partial receipts individually with unique payment reference, amount and actual payment date. Needed for monthly collections and correct audit history; issue date cannot stand in for collection date. |

The ledger and penalty paid total are updated under the same row lock. Only staff/admin record a payment already received. No payment gateway is involved. Cancellation preserves history and is blocked after a payment. Point totals and fine reports exclude cancelled penalties. Cancellation releases restrictions sourced to the cancelled penalty; separate manual restrictions remain independent.

The original diagram's misspelled restriction entity is implemented as privilege_restrictions. Staff/Admin approve assets by setting serviceable equipment to Available; Reserved/Borrowed are controlled by lending transactions. Pending requests hold their asset until rejection, release or return. The student sees the loan reference on approval so staff can verify checkout; the same reference identifies a checked-out loan at return. Possession of a reference alone grants no write privileges.

A reservation locks the student and selected space/lab and uses an indexed locking overlap lookup (existing start < requested end AND existing end > requested start). Equal endpoints are allowed. Rooms and workstations are independent reservable spaces. Closures block new bookings and check-in. Existing reservations remain in history for administrative follow-up. Availability counts only open eligible spaces. Both date validation and reports use Asia/Kuala_Lumpur.
 
Demo locations, capacities, example amounts, 08:00–20:00 operating window and sample restriction durations are configurable/demo values. No official fine rates are assumed. POINT_THRESHOLD=0 disables automated restrictions. A positive threshold creates a Both restriction when an issued penalty leaves the accumulated points at/above the chosen value; RESTRICTION_DAYS controls duration. Each trigger has its own source penalty. Dates and status are checked on every prohibited operation.
