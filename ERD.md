# Entity Relationship Diagram

```mermaid
erDiagram
    BRANCHES ||--o{ CARS : houses
    BRANCHES ||--o{ RESERVATIONS : pickup_location
    BRANCHES ||--o{ RESERVATIONS : return_location
    USERS ||--o{ RESERVATIONS : places
    CARS ||--o{ RESERVATIONS : booked_for
    CARS ||--o{ CAR_STATUS_HISTORY : status_changes
    USERS o|--o{ CAR_STATUS_HISTORY : records
    RESERVATIONS ||--o{ PAYMENTS : paid_by
    USERS o|--o{ PAYMENTS : receives

    BRANCHES {
        int branch_id PK
        varchar branch_name
        varchar city
        varchar address
        varchar phone
    }
    USERS {
        int user_id PK
        varchar full_name
        varchar email UK
        varchar phone
        varchar password_hash
        enum role
        timestamp created_at
    }
    CARS {
        int car_id PK
        int branch_id FK
        varchar brand
        varchar model
        smallint model_year
        varchar plate_id UK
        varchar color
        enum transmission
        tinyint seats
        decimal daily_price
        enum status
    }
    CAR_STATUS_HISTORY {
        bigint history_id PK
        int car_id FK
        enum status
        datetime from_date
        datetime to_date
        int changed_by FK
        varchar note
    }
    RESERVATIONS {
        bigint reservation_id PK
        int user_id FK
        int car_id FK
        int pickup_branch FK
        int return_branch FK
        date start_date
        date end_date
        decimal daily_rate
        decimal total_amount
        enum status
        timestamp created_at
        datetime picked_up_at
        datetime returned_at
    }
    PAYMENTS {
        bigint payment_id PK
        bigint reservation_id FK
        decimal amount
        enum payment_method
        enum payment_status
        datetime payment_date
        int received_by FK
        varchar reference_no
    }
```

## Relationship notes

- A branch houses many cars. Each car has one current office.
- A customer can place many reservations; each reservation refers to one car and has one pick-up and one return branch.
- Reservation dates are stored as a half-open interval in availability checks (`start_date < requested_end` and `end_date > requested_start`), so a car returned on a date can be booked for a new rental beginning that date.
- The daily rate is copied into the reservation to preserve the agreed price if the current fleet price changes later.
- Fleet availability is derived from the car's operational status and overlapping reservations. A car's rented status is derived from its reservation rather than manually stored, so a completed/cancelled rental cannot leave a stale rented flag. Historical operational status changes are recorded separately in `car_status_history`.
- A reservation can have multiple payments, supporting installments or later adjustments; each payment is assigned to a reservation.
- `users.role` separates customer and administrator accounts in the single users entity.
