# Alexandria Car Rental System

A PHP 8 + MySQL 8.0.16+ (or MariaDB 10.2.1+) course-project implementation of the supplied car-rental brief. The package is self-contained and intended for XAMPP; these versions enforce the schema's `CHECK` constraints.

## Setup

1. Copy this folder into `D:\xammp\htdocs\car_rental_system` (or your XAMPP `htdocs` directory).
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`, choose **Import**, and import `database.sql`.
4. If your MySQL root user has a password or a different account, edit `config.php` (`DB_USER`, `DB_PASS`).
5. Open `http://localhost/car_rental_system/seed.php` once to add the demo branches, users, cars, and reservations. The sample fleet includes active, out-of-service, and inactive cars. It is safe to rerun; demo records are reused, and demo-car statuses are restored to the sample values if they were changed.
6. Sign in at `http://localhost/car_rental_system/`.

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Admin | `admin@carrental.test` | `Admin123!` |
| Customer | `mona@example.test` | `Customer123!` |
| Customer | `omar@example.test` | `Customer123!` |

Change or remove demo credentials before using this system outside a classroom demonstration. `seed.php` stores passwords with PHP's password hashing function.

## Demo path

1. Sign in as Mona and open **Find a car**. Pick future dates and try filtering by brand, model, year, price, color, and office.
2. Reserve a car and check **My bookings**.
3. Sign in as the admin in a separate browser session. Under **Reservations**, record the pick-up. The reservation becomes active.
4. Record the return and select the payment method. Any outstanding reservation balance is added to Payments and the reservation is completed.
5. Add or edit a fleet car under **Cars**. The former and current fleet status are recorded in the history table.
6. Run each report under **Reports**.

## Included files

- `database.sql` — normalized MySQL schema, constraints, and indexes.
- `config.php` — PDO connection and shared security/rendering helpers.
- `index.php` — public pages, registration/login, search, reservation, admin fleet and rental operations, and four reports.
- `seed.php` — repeatable sample-data loader.
- `style.css` — responsive UI.
- `ERD.md` — entity relationship diagram and relationship notes.
- `PROJECT_REPORT.md` — project report with requirements mapping and screen logic.

The implementation uses prepared PDO statements, password hashing, role checks, session ID regeneration at sign-in, CSRF tokens on forms that change data, escaped output, database transactions for booking and rental status changes, overlap checks, and a saved daily-rate snapshot per reservation. Online payment gateway processing is outside the brief's stated scope; the system records payment method and payment received at return for the demonstration.
