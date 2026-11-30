# Page inventory
Paths are relative to the public entry point. Add ?p= followed by the route. Navigation is built from the same role map used to admit pages.
| Route | Users | Presentation units / behavior |
|---|---|---|
| login, register | Public | Credentials, show password, approval message and registration form |
| dashboard | All | Student borrowing cards/charts, current reservations and recent loans; staff operations and violations; administrator resource counts and approvals |
| profile | All | Identity, profile editing, student eligibility and verification link |
| verification, document | Student / Administrator | Two-document submission, status, feedback, review and protected download |
| users | Administrator | Search, filters, account details, roles and approval/disable |
| labs | Administrator | Laboratories, rooms, workstations, closures, capacities and editing |
| availability | Student / Staff | Time and lab filters, available spaces, selected space and reservation confirmation |
| bookings | All | Personal history or administrator reservation records, details, QR and permitted cancellation |
| catalogue | All | Search by name, asset, lab, category, status; asset details and student borrowing request |
| inventory | Staff / Administrator | Registration, approval, asset QR, condition and deactivation |
| loans | All | Personal or operational request history, dates, QR, approval, verified checkout, return and inspection |
| scanner | Staff / Administrator | Camera/manual lookup for equipment, borrowing, penalty receipts and booking check-in |
| penalties | All | Personal summary / staff search and issuance, transaction details, receipt QR, payment, adjustment and cancellation |
| restrictions | All | Personal or operational restrictions; administrator creation and cancellation |
| reports | Staff / Administrator | Penalty totals, trend, type distribution and actual collections |
| health | Development loopback only | PHP version, connected database and table count |

The UWE borrowing dashboard is integrated into the student overview. Detail and create/edit screens use the same route with a selected record so primary actions stay beside their data. Cancellation and decision forms request confirmation. Tables paginate after twelve rows on the client.
