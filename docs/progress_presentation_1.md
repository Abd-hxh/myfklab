# MyFKLab — Progress Presentation 1
English speaker notes and live demonstration guide. Insert screenshots from your running local installation after completing the checks below.

## Slide 1 — Project introduction
**Fakulti Komputeran Lab Equipment & Space Reservation System** brings four faculty workflows into one PHP/MySQL application. Students reserve space and borrow hardware. Technical staff handle equipment and incidents. Administrators approve accounts and manage facilities.
1. Login, user management and equipment registration.
2. Lab venue and slot reservation.
3. Hardware lending and returning.
4. Penalty and demerit management.

Stack: XAMPP, Apache, PHP 8.2+, PDO, MariaDB/MySQL, Bootstrap 5, vanilla JavaScript, Chart.js and QR generation/scanning.

## Slide 2 — Development environment
Show XAMPP Control Panel with Apache/MySQL running, phpMyAdmin, the project in VS Code and the Git working tree. In the project show public/, app/, database/, tests/ and docs/. Serve only public/. Start services, import schema then lab seed, configure .env and run bin/demo.php. Open the loopback health page. Use README for commands. GitHub CI configuration is included for the team.
 
## Slide 3 — Database created
Open myfklab in phpMyAdmin and display the actual health result. Expected count after schema import: eleven physical tables.
| Core tables | Relationship to demonstrate |
|---|---|
| users, student_verifications | A student submits documents reviewed by an administrator |
| labs, spaces, lab_reservations | A laboratory contains spaces; each reservation links one user and space |
| equipment, borrowing | One asset has a history of individual borrowing transactions |
| violations, penalties, privilege_restrictions | A loan may cause a violation; one issued penalty can trigger a restriction |

Show payment_records as the supporting ledger for partial payments and monthly collections. Expand the reservation table to show PK, FKs and overlap index.

## Slide 4 — Web page design
Open sign-in and registration. Compare the teal primary actions, navy navigation, form labels and status feedback across the three dashboards. As a student show availability, a reservable space and the equipment catalogue. As staff show penalty management, inspection controls and reports. Resize the browser to show the collapsible mobile menu. The UWE units map to the page inventory in docs/page_inventory.md.

## Slide 5 — Login module
Explain that the public form always registers a student. Passwords are hashed server-side. A correct password still requires account approval. The authenticated role selects the dashboard, the session ID is regenerated, and restricted routes repeat authorization. Logout destroys the session. Document approval is a separate decision for equipment borrowing.

## Slide 6 — Live demonstration sequence
1. Open the local entry point in a private browser window. Register a fictional student with a new email and student number.
2. In phpMyAdmin show the new users row, role Student and account_status Pending. Point out the password hash.
3. Try to sign in. Show the pending approval message.
4. In a second window sign in using the generated administrator credentials. Open User accounts, search the student, select Review, set Approved and save.
5. Sign in as the student in the first window. Show the student's dashboard and personal profile.
6. Search tomorrow's laboratory availability, reserve one workstation and open the confirmation QR from My bookings.
7. Log out. Reopen the dashboard URL and verify the sign-in screen.
8. Sign in as technical staff and show borrowing requests, inspection, penalty records and role-specific navigation.
9. For a lending demonstration use the seeded verified student or approve both eligibility documents for the newly registered student first.

## Slide 7 — Current progress
| Milestone area | Acceptance status at handoff | Evidence and remaining local check |
|---|---|---|
| Development environment | In Progress | Configuration, private document root and local startup documented; verify XAMPP services and health |
| Database created | In Progress | Schema, demo SQL and account seeder supplied; import and verify PK/FK behavior in MariaDB |
| Web page design | In Progress | Role-specific PHP pages and responsive CSS implemented; capture real desktop/mobile screens locally |
| Login module | In Progress | Registration, approval, role sessions and logout implemented; execute HTTP tests |
| Module 1 | In Progress | Account lifecycle, documents and asset approval connected in source; verify upload/review |
| Module 2 | In Progress | Booking, locking, QR and check-in implemented; run concurrent request test |
| Module 3 | In Progress | Request, approval, checkout, inspection and incident creation implemented; run return scenarios |
| Module 4 | In Progress | Points, fines, ledger, restriction rules, receipts and reporting implemented; reconcile totals locally |

All rows distinguish implementation from end-to-end acceptance. PHP/MySQL execution was unavailable in the build workspace. QR generation and independent decoding were verified there.

## Slide 8 — Next development steps
Run the integration and HTTP tests on XAMPP. Confirm session expiry and role changes, verify CRUD and concurrency, scan a current booking and a loan on the demonstration device, and reconcile penalty collections with receipts. Capture the actual pages for slides 2–5. Agree institutional operating hours and restriction policy before deployment, then apply the deployment checklist.
