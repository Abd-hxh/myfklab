# MyFKLab
Fakulti Komputeran Lab Equipment & Space Reservation System. A PHP/PDO and MariaDB/MySQL coursework application for students, technical staff and administrators. Four modules share one identity, one inventory and one transaction history.

## Quick start on Windows with XAMPP
1. Install XAMPP with PHP 8.2+, Apache and MariaDB. Extract the folder **outside htdocs**, for example to `C:\projects\myfklab`. Start Apache and MySQL in the XAMPP Control Panel. Check `C:\xampp\php\php.exe -v` and `C:\xampp\php\php.exe -m` for PDO, pdo_mysql, session and fileinfo. In php.ini enable missing extensions, allow file uploads, set upload_max_filesize to at least 3M and post_max_size to at least 8M, then restart Apache.
2. Add this block to XAMPP's `apache\conf\extra\httpd-xampp.conf` and restart Apache. Only the public directory should be web-accessible.

       Alias /myfklab/ "C:/projects/myfklab/public/"
       <Directory "C:/projects/myfklab/public">
           AllowOverride None
           Options -Indexes
           DirectoryIndex index.php
           Require local
       </Directory>

3. Open phpMyAdmin at `http://localhost/phpmyadmin/`. Use **Import → Choose File → database/schema.sql → Import**, then repeat with **database/seed.sql**. Run these imports once against a fresh installation. The first creates the database, ten ERD tables and a payment ledger. The second creates the four labs and their rooms/workstations. For an existing XAMPP database, select myfklab in phpMyAdmin and import `database/upgrade_proposal.sql` to add venue descriptions, space booking hours and the cancelled borrowing status.
4. In phpMyAdmin create a local database user for the application. Grant SELECT, INSERT, UPDATE and DELETE on myfklab only. For example, run the following as the local database administrator, substituting a new private password before execution.

       CREATE USER 'myfklab_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_YOUR_OWN_PASSWORD';
       GRANT SELECT, INSERT, UPDATE, DELETE ON myfklab.* TO 'myfklab_app'@'localhost';

5. In Command Prompt, run the following. Edit DB_PASS in .env to match that user, then save the file. Prefer a password without double quotes when using double-quoted .env values.

       cd /d C:\projects\myfklab
       copy .env.example .env
       notepad .env
       C:\xampp\php\php.exe bin\demo.php

   The command prints newly generated credentials for an administrator, technical staff member, eligible student and restricted student. Save them privately for the demonstration. Running the command again preserves existing accounts. No demo password is shipped.
   To seed only approved administrator, staff and student accounts, run `C:\xampp\php\php.exe bin\demo.php --users-only` after importing the schema and setting `APP_ENV=development`. It prints passwords for newly created accounts and keeps existing ones. Use the full demo command on a fresh database if you also need sample equipment, bookings and borrowing records.
6. Open **http://localhost/myfklab/** and sign in. Registration accepts passwords of 10 to 128 characters and requires a PHP build with Argon2id support. Registration is public, login requires account approval, and borrowing separately requires approved documents.
7. QR codes and charts use bundled JavaScript. Camera scanning requires localhost or HTTPS and camera permission. The scanner also accepts the printed QR reference.
8. Follow [the eight-slide demonstration guide](docs/progress_presentation_1.md). Use [testing instructions](docs/testing.md) before the presentation. Run `C:\xampp\php\php.exe bin\maintain.php` for persisted completed/expired history. Date checks apply immediately even between runs.

### Alternative development entry point
With the same MariaDB running and .env configured, run `C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public` from the project directory, then open `http://127.0.0.1:8080/`. This also keeps uploads, credentials and SQL outside the web root.

## Troubleshooting
| Symptom | Check |
|---|---|
| 404 at /myfklab/ | Check the trailing slash, Alias, directory path and Apache restart. |
| Database operation failed | Start MariaDB, check credentials and grants, check pdo_mysql and verify both SQL imports. |
| New student cannot log in | Administrator → User accounts → Review → Approved → Save. |
| Approved student cannot borrow | Submit both eligibility documents, review them as administrator, then check borrowing restrictions. |
| Upload failed | Check fileinfo, MIME, 3 MB per file, PHP upload limits and write permission on storage. |
| QR camera unavailable | Use localhost or HTTPS, grant camera access, or paste the text printed below the QR. |

| Apache port 80 busy | Use your configured port in the URL or use the alternative server. |

## Project guide
- **app/** — authorization, transactions, queries and PHP page renderers.
- **public/** — front controller, responsive CSS, browser interactions and local QR encoder.
- **database/** — schema and lab/space seed.
- **bin/** — development account/sample seeding, asset cache, lifecycle maintenance.
- **.github/workflows/** — PHP and JavaScript syntax checks, a MariaDB schema and demo seed check, and an HTTP sign-in page check.
- **docs/** — source assumptions, database design, page inventory, milestone, test status and deployment.
- **Local configuration** — Git ignores `.env` and `storage/`, which contains private documents and generated demo credentials.
