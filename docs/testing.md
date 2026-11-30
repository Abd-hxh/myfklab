# Test record and execution
| Check | Result in the build workspace |
|---|---|
| JavaScript syntax (app.js and qr.js) | Passed Node syntax checks |
| QR interoperability | Generated a 29×29 matrix for a 48-character opaque reference; the independent ZBar decoder recovered the exact reference from its rendered image |
| PHP source structural scan | All 15 PHP files had balanced tokenized delimiters. This checks structure only. |
| Schema structural scan | 10 core tables plus payment_records declared; every foreign-key target table was declared |
| HTTP test harness | Python bytecode compilation passed |
| PHP lint, database import, authentication and module integration | Pending. PHP CLI, PDO MySQL and the MariaDB server were unavailable on the build host. |
| Browser rendering / screenshots | Pending. The Chromium launcher on the build host had no browser binary, and no PHP server was available. |
| GitHub verification workflow | Included. No external repository or workflow run was initiated. |

## Reproducible automated checks
Use a separate database called **myfklab_test**. Create temporary copies of schema.sql and seed.sql replacing the database name myfklab with myfklab_test in CREATE DATABASE and USE, then import them in order. Grant your development account access to this test database. In a new Windows Command Prompt from the project folder:
 
    set DB_NAME=myfklab_test
    set APP_ENV=development
    C:\xampp\php\php.exe tests\integration.php
    C:\xampp\php\php.exe tests\race.php

The integration suite creates temporary students/labs, exercises the actual services and rolls back. It tests approval-gated login, password verification and uniqueness, FK rejection, closed/overlapping/adjacent slots, rejection of unavailable equipment, restrictions, checkout verification, good/damaged/missing/late returns, duplicate prevention, penalties, balances, receipts and cancellation. The race suite starts two PHP processes with distinct connections and cleans up its committed test fixtures. Use the default demo operating window while testing. A nonzero process exit is a failed run.

For HTTP coverage, seed the test DB with bin/demo.php and start php -S as in README, from the same environment. In a second shell set MYFKLAB_URL to the localhost URL, MYFKLAB_STUDENT_PASSWORD, MYFKLAB_STAFF_PASSWORD and MYFKLAB_ADMIN_PASSWORD to the generated credentials, and MYFKLAB_FOREIGN_PENALTY_ID to the restricted demo student's seeded penalty ID. Run python tests/http_smoke.py. It checks linked pages for all three roles, CSRF rejection, protected administrator access, foreign receipt isolation and logout. Close the test shell to return to the presentation DB. The included GitHub Actions workflow provisions these test dependencies when run in a connected repository.

## Browser acceptance checklist
| Sequence | Expected evidence |
|---|---|
| Register twice using the same email | First registration pending, second rejected; hash visible only in private DB inspection |
| Approve student; sign in then log out | Correct dashboard; protected URL redirects after logout |
| Submit two supported documents; reject, resubmit, approve | Feedback/timestamps in profile; another student cannot download the files |
| Search, reserve, try overlapping and adjacent slots | Overlap rejected, adjacent accepted; closed laboratory absent; QR visible on own booking |
| Staff scans booking during its slot twice | First records one check-in; repeat rejected |
| Register an asset, approve it, request and approve loan | Asset transitions Pending → Available → Reserved; one competing request fails |
| Scan reference, check out, inspect and return | Borrowed → Returned. Damage/missing creates an incident; late return adds a distinct incident |
| Issue penalties by type; adjust amounts; record partial payment | 10/15/20 points, accurate balance, unique payment and QR receipt |
| Cancel unpaid penalty; attempt to cancel paid penalty | History preserved, paid record protected, totals agree with ledger |
| Add manual restriction, expire/cancel, retry booking/lending | Only affected current privileges are blocked |
| Compare reports against underlying rows and ledger; use an empty database | Counts, chart data and empty states reflect actual records |
| Test phone and desktop widths; cache assets then disconnect internet | Menus, wrapping, table scroll/paging, form labels, offline data and QR remain usable |
| Scan equipment and borrowing references on the presentation device | Correct record selected; manual input works if camera is unavailable |

Record PHP/MariaDB versions, date, expected/observed results and browser screenshots when performing these local tests. Persist maintenance history with bin/maintain.php before reviewing expired bookings or restrictions.
