# Alexandria National University — Faculty of Computer and Data Sciences

## Introduction to Database Systems — Final Project

### Car Rental System

**Project purpose.** Replace manual rental procedures with a database-backed application for customer registration, vehicle search, reservation, pick-up, return, payment recording, fleet management, and operational reports across multiple offices.

## 1. Requirements and implementation

| Assignment requirement | Implementation |
|---|---|
| Register cars and maintain model, year, plate and status | Admin **Cars** screen inserts and edits fleet records. Plate IDs are unique. Operational status is active, out of service, or inactive; every change is stored with an effective time and user in `car_status_history`. |
| Multiple offices | `branches` stores office details. Cars have a home office, and reservations keep separate pick-up and return offices. Demo data includes Alexandria, Cairo, and Giza. |
| Customer account creation | Registration collects name, email, phone, and password. Email is unique and passwords are hashed. New users receive the customer role. |
| Reserve online | Signed-in customers submit dates, car, pick-up office, and return office. The application validates dates and confirms availability inside a database transaction. |
| Reserve, pick up, return, payment | Reservation lifecycle: `confirmed → active → completed`; a confirmed reservation may be cancelled. Admin records pick-up and return. At return, any outstanding balance is recorded as a payment with a selected method. |
| Search using car specifications | Customers search by dates, brand, model, year, color, transmission, minimum seats, daily price ceiling, and office. Results show rate, plate, seats, transmission, and office. |
| Reservations in a period | Report joins reservation, full customer contact details, vehicle specifications, and home-office details for reservations overlapping the selected date range. The return date is treated as an exclusive boundary. |
| Car status on a date | Report derives whether a car was operational, out of service, inactive, rented, or available for the selected day. |
| Reservations of a customer | Report includes customer details, reservation dates/status, car model, plate, and total. |
| Daily payments within a period | Report groups paid transactions by calendar day and displays count and amount. |
| Enough demo data for system demonstration | `seed.php` creates 3 branches, 6 cars (4 active, 1 out of service, and 1 inactive), an admin, 3 customers, and confirmed, active, and completed reservations with a payment. It is repeatable and records fleet status history. |
| ERD and screen logic | Included in `ERD.md` and Section 4 below. |

## 2. Database design

The schema contains six tables: `users`, `branches`, `cars`, `car_status_history`, `reservations`, and `payments`. Primary keys identify rows; foreign keys prevent orphaned rental records. Unique constraints protect email and plate ID. Date and amount checks reject invalid intervals and non-positive prices/payments. Indexes support vehicle filtering, date-overlap checks, customer reservation history, and daily payment reports.

The design separates customers, vehicles, branches, reservations, and payments to reduce repeated facts. Reservation records reference their related entities and retain the agreed daily rate and computed total. A payment is a separate row so one reservation can have more than one transaction. Status history is separate from the current car row so administrators can audit when operational status changed.

See `ERD.md` for the relationship diagram and keys.

## 3. Main business rules

1. Only active cars can be reserved. Cars marked out of service or inactive are excluded.
2. A valid rental starts today or later and ends after its start date. The rental duration is the number of days from pick-up to return; the estimated total equals duration × saved daily rate.
3. Two reservations overlap when the existing start is before the requested end and the existing end is after the requested start. Reservations with cancelled or completed status do not block availability.
4. Car and branch IDs are checked against database rows. A transaction and row lock protect the reservation insert from concurrent submissions.
5. Only an administrator may manage fleet records, record pick-up/return, and view reports. Customers can view and cancel their own confirmed reservations.
6. At return, the system adds any remaining balance as a paid payment, records the selected payment method, and marks the reservation completed. The demonstration does not connect to a card processor.

## 4. Screens and logic

### Home (`?page=home`)
Shows the service introduction and entry point to car search. Signed-out visitors can create an account; signed-in customers proceed to search.

### Create account (`?page=register`)
Accepts customer name, email, phone, and password. The server validates the fields, hashes the password, stores the customer account, and rejects duplicate email addresses.

### Sign in (`?page=login`)
Looks up the account by email and verifies the submitted password against the stored password hash. A new session ID is issued after successful authentication. The user's role determines the dashboard destination.

### Search cars (`?page=search`)
Collects requested dates and optional brand, model, year, color, transmission, minimum seats, price ceiling, and office filters. It queries only operational cars and excludes cars with overlapping confirmed or active reservations. Each result displays car details, the current daily price, and pick-up/return office selectors.

### Reservation confirmation (`POST ?page=reserve`)
Revalidates dates, branch IDs, car operational status, and availability on the server. It calculates days and total using the current daily rate, then saves the reservation with a rate snapshot. A successful booking appears in My Reservations.

### My reservations (`?page=my-bookings`)
Lists only the signed-in customer's bookings, including car, plate, date range, offices, status, total and paid amounts. A customer can cancel a confirmed reservation; active or completed rentals cannot be cancelled from this screen.

### Admin dashboard (`?page=admin`)
Summarizes fleet size, customer count, open reservations, and paid revenue. Links lead to fleet, rental operations, and reports.

### Manage cars (`?page=cars`)
Allows an administrator to add a vehicle or edit its office, make/model/year, plate, color, transmission, seats, rate, and operational status. Each status edit is written to the status history table. The fleet screen shows a separate status for today: a car with an operational booking is shown as rented; otherwise its active/out-of-service/inactive state is shown. Rented is derived from the reservation lifecycle so it cannot go stale as a manually edited field.

### Reservations / rental operations (`?page=reservations`)
Lists reservations with customer, car, dates, offices, total and amount paid. Admin can record pick-up for confirmed reservations. For active rentals, admin records return and selects cash, card, or bank transfer; the outstanding balance is recorded as a payment and the reservation becomes completed. Admin can cancel confirmed reservations.

### Reports (`?page=reports`)
The four forms run parameterized database queries: date-range reservations, car status on one day, reservations by customer ID, and payments grouped by day. Results are shown in tabular form.

### Sign out (`?page=logout`)
Clears the current session and returns the visitor to the home page.

## 5. Security and data integrity

The application uses PDO prepared statements, `password_hash`/`password_verify`, output escaping, role-based page checks, session regeneration at sign-in, CSRF tokens for state-changing forms, database transactions for reservations and rental actions, foreign keys, unique constraints, and input validation. Demo credentials are for classroom demonstration only and should be changed before any public deployment.

## 6. Demonstration plan

1. Sign in as Mona and search for an available car using a date range and one or more filters. Search by the model or brand of an out-of-service or inactive demo car and verify it is not offered.
2. Reserve the car and show the saved reservation in **My reservations**. Try the search again with the out-of-service or inactive vehicle's office to confirm those cars are excluded.
3. Sign in as the admin and record pick-up. Confirm the status changes to active.
4. Record return with a payment method. Confirm the balance is recorded and the status becomes completed.
5. Add or edit a car and show a status update in the history table; seeded out-of-service and inactive cars can also be used to demonstrate status reporting.
6. Run the four reports with the seeded data.

## 7. Group contribution record

The instructor updated the group size to five students. The proposed allocation below lists each member's role; confirm that the roles reflect their actual contributions before submission.

| Student | University ID | Proposed role and contribution |
|---|---|---|
| Mahmoud Hamdi | 2505263 | Database schema, constraints, and ERD |
| Mohamed Mahmoud | 2505257 | Registration, authentication, and customer car search |
| Zyad Mahmoud | 2505189 | Reservations, availability checks, pick-up, return, and payments |
| Mohamed Mostafa | 2505259 | Reports, testing, and project documentation |
| Kareem Fadeel | 2505229 | Responsive interface styling and demo preparation |

## 8. Limitations and possible extensions

This classroom version records a payment method and payment received; it does not process real card payments. The administrator manually confirms a pick-up and return. Possible extensions include a payment gateway, email notifications, damage/fuel inspection, late-return fees, and detailed office inventory transfers.
