# BusGo — Bus Ticket Management System

A complete intercity bus booking platform built with **pure PHP (PDO/MySQL)** — no
frameworks, no Composer, no build step. Drop it into any PHP + MySQL host and it runs.

The theme is **"Night Highway"**: a deep-indigo night sky with an amber road-line
accent and a ticket-stub e-ticket, so it doesn't look like a generic admin template.

---

## 1. Requirements

- PHP 7.4+ (works on 8.x)
- MySQL 5.7+ or MariaDB 10+
- Apache/Nginx, or just `php -S localhost:8000` for local testing

## 2. Install (3 steps)

1. **Create the database.** Import `database.sql` (phpMyAdmin → Import, or):
   ```bash
   mysql -u root -p < database.sql
   ```
   This creates the `bus_ticket_system` database, all 14 tables, and demo data.

2. **Set your DB credentials** in `config.php`:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'bus_ticket_system');
   define('DB_USER', 'root');
   define('DB_PASS', '');        // your MySQL password
   ```

3. **Open the site.** Point your web root at this folder, or run locally:
   ```bash
   php -S localhost:8000
   ```
   Then visit http://localhost:8000

## 3. Login credentials (from the seed data)

| Role     | Email             | Password   |
|----------|-------------------|------------|
| Admin    | admin@busgo.com   | `password` |
| Customer | john@example.com  | `password` |

> Change these after first login (Profile → Password). If you ever lose the admin
> password, open `tools/reset_admin.php?key=busgo-setup` in your browser, then **delete
> that file**.

---

## 4. Features

### Customer side
- **Search** buses by source, destination, date and coach type — only shows buses that
  actually operate on that weekday, with live seats-left counts.
- **Interactive seat map** drawn as a coach floor plan (2×2 or 2×1 layouts, driver cab,
  aisle). Sold, on-hold and available seats are colour-coded.
- **Seat locking** — the moment you pick seats they're held for a configurable number of
  minutes (default 10) so two people can't book the same seat. Expired holds auto-release.
- **Per-passenger details** (name, age, gender) plus boarding/dropping point selection.
- **Coupons** — flat or percentage, with min-spend, max-discount cap, validity window and
  usage limits. Validated and recomputed server-side at payment time.
- **Payments** — demo gateway with three methods: **wallet**, **card**, and
  **mobile banking** (bKash/Nagad/Rocket). Each is format-validated.
- **E-ticket** with PNR, passenger manifest and a **pure-PHP Code 39 barcode** (rendered
  with CSS `<span>` bars — no image library needed). Print / save-to-PDF styled.
- **My bookings** history with **tiered refund cancellation** (see policy below).
- **Wallet** with full credit/debit transaction history; refunds land here instantly.
- **Reviews & ratings** for completed journeys (one per booking).
- **Account**: register, login, profile edit, password change, **forgot-password** via
  time-limited reset token.
- **Contact form** that files into the admin inbox.

### Admin side (`/admin`)
- **Dashboard** — revenue today/month/lifetime, customer & fleet counts, a pure-CSS
  **7-day revenue bar chart**, and latest bookings.
- **Bookings** — search by PNR/name/email, filter by status and journey-date range, see
  the passenger manifest inline, open any e-ticket, and cancel with automatic wallet refund.
- **Schedules** — CRUD for trips: bus + route + departure/arrival + fare + operating days.
- **Buses (fleet)** — CRUD with type, seat layout, capacity, amenities and status
  (active / maintenance / inactive).
- **Routes** — CRUD plus per-route **boarding & dropping point** management.
- **Coupons** — full CRUD with live "used / limit" and expiry tracking.
- **Users** — list customers with trip count & lifetime spend, **block/unblock**, and
  **top up wallets**.
- **Reviews** — moderation (approve / reject / delete) with an average-rating summary.
- **Messages** — contact-form inbox with read/unread and quick email reply.
- **Reports** — date-range sales summary, top routes, per-bus performance, payment-method
  breakdown, and **CSV export** of all bookings in range.
- **Settings** — edit site name, currency, support contacts, seat limits, hold time and
  the refund tiers — all without touching code.

### Security & correctness
- **Prepared statements everywhere** (PDO) — no string-concatenated SQL.
- **CSRF tokens** on every POST form, verified server-side.
- **Bcrypt password hashing** (`password_hash` / `password_verify`).
- **Session fixation protection** — session ID regenerated on login/register.
- **Role-based guards** — every admin page calls `require_admin()`.
- **Output escaping** via `e()` on all user-supplied data.
- **Atomic bookings** — seat allocation, payment, coupon use and wallet debit all run
  inside a single DB transaction, rolled back on any error.
- **Server-side re-validation** of coupons and prices at payment (never trust the client).
- `.htaccess` blocks direct access to `/includes`, the SQL dump, and directory listings.

### Refund policy (configurable in Admin → Settings)
| Cancel time before departure | Refund |
|------------------------------|--------|
| ≥ 24 hours                   | 90%    |
| ≥ 12 hours                   | 50%    |
| < 12 hours                   | 0%     |

Refunds are credited to the customer's wallet immediately.

---

## 5. File map

```
bus-ticket-system/
├── config.php               DB connection, session, timezone
├── database.sql             Full schema + seed data (import this)
├── index.php                Home: search, popular routes, reviews
├── search.php               Trip results for a route/date
├── seats.php                Interactive seat map + seat locking
├── passenger.php            Per-seat passenger details + boarding points
├── checkout.php             Fare summary, coupon apply, method choice
├── payment.php              Demo gateway + the atomic booking transaction
├── ticket.php               Printable e-ticket with Code 39 barcode
├── my_bookings.php          History + refund-aware cancellation
├── review.php               Rate a completed journey
├── profile.php              Info / password / wallet tabs
├── login.php  register.php  logout.php  forgot_password.php
├── contact.php              Contact form → admin inbox
├── includes/
│   ├── functions.php        All shared logic (auth, CSRF, seats, wallet, barcode…)
│   ├── header.php  footer.php
│   ├── admin_header.php  admin_footer.php
│   └── .htaccess            Denies direct web access
├── admin/
│   ├── index.php            Dashboard + chart
│   ├── bookings.php  schedules.php  buses.php  routes.php
│   ├── coupons.php  users.php  reviews.php  messages.php
│   ├── reports.php  settings.php
├── assets/
│   └── style.css            The whole "Night Highway" theme
├── tools/
│   ├── reset_admin.php      Recover admin password (delete after use)
│   ├── make_hash.php        Generate a bcrypt hash
│   └── cleanup_locks.php    Cron: purge expired seat holds
├── .htaccess                Security headers, blocks .sql/.md
└── README.md
```

---

## 6. Notes

- **Emails** (booking confirmation, password reset) use PHP's `mail()`. Most local
  servers don't have a mail transport, so the forgot-password page **shows the reset link
  on-screen** as a fallback. On a real host with mail configured, the emails just send.
- **No JavaScript is required** for the core flow — seat selection uses native checkboxes,
  and everything is server-rendered. A little inline JS only powers `confirm()` dialogs
  and the print button.
- To reset to a clean state, just re-import `database.sql`.

Enjoy the ride. 🚌

<p align="center">

   <img src="./1.png" alt="Hospital SMS">
   <img src="./2.png" alt="Hospital SMS">
   <img src="./3.png" alt="Hospital SMS">
   <img src="./4.png" alt="Hospital SMS">
   <img src="./5.png" alt="Hospital SMS">
</p>

Still in update sequence 