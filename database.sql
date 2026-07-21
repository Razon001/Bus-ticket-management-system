-- ============================================================
--  BusGo — Bus Ticket Management System
--  Full database schema + seed data (MySQL 5.7+ / MariaDB 10+)
--  Import:  mysql -u root -p < database.sql   (or via phpMyAdmin)
-- ============================================================

CREATE DATABASE IF NOT EXISTS bus_ticket_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bus_ticket_system;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS wallet_transactions, reviews, contact_messages, seat_locks,
    payments, booking_seats, bookings, coupons, boarding_points, schedules,
    routes, buses, settings, users;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------
-- USERS  (customers + admins, with built-in wallet)
-- ------------------------------------------------------------
CREATE TABLE users (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    email           VARCHAR(150) NOT NULL UNIQUE,
    phone           VARCHAR(20)  NOT NULL,
    password        VARCHAR(255) NOT NULL,
    role            ENUM('admin','customer') NOT NULL DEFAULT 'customer',
    wallet_balance  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status          ENUM('active','blocked') NOT NULL DEFAULT 'active',
    reset_token     VARCHAR(64) DEFAULT NULL,
    reset_expires   DATETIME    DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- BUSES  (fleet)
-- ------------------------------------------------------------
CREATE TABLE buses (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    bus_name    VARCHAR(100) NOT NULL,
    bus_number  VARCHAR(50)  NOT NULL UNIQUE,
    bus_type    ENUM('AC','Non-AC','Sleeper','Semi-Sleeper') NOT NULL DEFAULT 'Non-AC',
    seat_layout ENUM('2x2','2x1') NOT NULL DEFAULT '2x2',
    total_seats INT NOT NULL DEFAULT 40,
    amenities   VARCHAR(255) DEFAULT NULL,
    status      ENUM('active','maintenance','inactive') NOT NULL DEFAULT 'active',
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- ROUTES  (source -> destination)
-- ------------------------------------------------------------
CREATE TABLE routes (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    source           VARCHAR(100) NOT NULL,
    destination      VARCHAR(100) NOT NULL,
    distance_km      INT NOT NULL DEFAULT 0,
    duration_minutes INT NOT NULL DEFAULT 0,
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_route (source, destination)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- BOARDING / DROPPING POINTS per route
-- ------------------------------------------------------------
CREATE TABLE boarding_points (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    route_id  INT NOT NULL,
    name      VARCHAR(120) NOT NULL,
    type      ENUM('boarding','dropping') NOT NULL DEFAULT 'boarding',
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- SCHEDULES  (recurring trips: bus + route + time + fare + days)
-- ------------------------------------------------------------
CREATE TABLE schedules (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    bus_id         INT NOT NULL,
    route_id       INT NOT NULL,
    departure_time TIME NOT NULL,
    arrival_time   TIME NOT NULL,
    fare           DECIMAL(10,2) NOT NULL,
    operating_days SET('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL DEFAULT 'Mon,Tue,Wed,Thu,Fri,Sat,Sun',
    status         ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bus_id)   REFERENCES buses(id),
    FOREIGN KEY (route_id) REFERENCES routes(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- COUPONS
-- ------------------------------------------------------------
CREATE TABLE coupons (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    code         VARCHAR(20) NOT NULL UNIQUE,
    type         ENUM('flat','percent') NOT NULL DEFAULT 'flat',
    value        DECIMAL(10,2) NOT NULL,
    min_amount   DECIMAL(10,2) NOT NULL DEFAULT 0,
    max_discount DECIMAL(10,2) DEFAULT NULL,
    valid_from   DATE NOT NULL,
    valid_to     DATE NOT NULL,
    usage_limit  INT NOT NULL DEFAULT 100,
    used_count   INT NOT NULL DEFAULT 0,
    status       ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- BOOKINGS  (one row per PNR)
-- ------------------------------------------------------------
CREATE TABLE bookings (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    pnr            VARCHAR(12) NOT NULL UNIQUE,
    user_id        INT NOT NULL,
    schedule_id    INT NOT NULL,
    journey_date   DATE NOT NULL,
    boarding_point VARCHAR(120) DEFAULT NULL,
    dropping_point VARCHAR(120) DEFAULT NULL,
    seats_count    INT NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,           -- base fare x seats
    discount       DECIMAL(10,2) NOT NULL DEFAULT 0, -- coupon discount
    total          DECIMAL(10,2) NOT NULL,           -- amount - discount
    coupon_id      INT DEFAULT NULL,
    status         ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
    refund_amount  DECIMAL(10,2) NOT NULL DEFAULT 0,
    cancelled_at   DATETIME DEFAULT NULL,
    created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)     REFERENCES users(id),
    FOREIGN KEY (schedule_id) REFERENCES schedules(id),
    FOREIGN KEY (coupon_id)   REFERENCES coupons(id),
    KEY idx_trip (schedule_id, journey_date)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- BOOKING SEATS  (one row per seat / passenger)
-- ------------------------------------------------------------
CREATE TABLE booking_seats (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    booking_id       INT NOT NULL,
    seat_number      VARCHAR(5) NOT NULL,
    passenger_name   VARCHAR(100) NOT NULL,
    passenger_age    INT NOT NULL,
    passenger_gender ENUM('Male','Female','Other') NOT NULL DEFAULT 'Male',
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- PAYMENTS
-- ------------------------------------------------------------
CREATE TABLE payments (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    method     ENUM('wallet','card','mobile_banking') NOT NULL,
    amount     DECIMAL(10,2) NOT NULL,
    txn_id     VARCHAR(30) NOT NULL,
    status     ENUM('success','failed','refunded') NOT NULL DEFAULT 'success',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- SEAT LOCKS  (temporary holds while a user is checking out)
-- ------------------------------------------------------------
CREATE TABLE seat_locks (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id  INT NOT NULL,
    journey_date DATE NOT NULL,
    seat_number  VARCHAR(5) NOT NULL,
    session_id   VARCHAR(64) NOT NULL,
    expires_at   DATETIME NOT NULL,
    UNIQUE KEY uq_lock (schedule_id, journey_date, seat_number),
    FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- WALLET TRANSACTIONS
-- ------------------------------------------------------------
CREATE TABLE wallet_transactions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    type        ENUM('credit','debit') NOT NULL,
    amount      DECIMAL(10,2) NOT NULL,
    description VARCHAR(255) NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- REVIEWS  (one per booking, after journey completes)
-- ------------------------------------------------------------
CREATE TABLE reviews (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    booking_id INT NOT NULL UNIQUE,
    rating     TINYINT NOT NULL,
    comment    TEXT,
    status     ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
    FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- CONTACT MESSAGES
-- ------------------------------------------------------------
CREATE TABLE contact_messages (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL,
    subject    VARCHAR(150) NOT NULL,
    message    TEXT NOT NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- SETTINGS  (key/value, editable from admin panel)
-- ------------------------------------------------------------
CREATE TABLE settings (
    setting_key   VARCHAR(50) PRIMARY KEY,
    setting_value TEXT NOT NULL
) ENGINE=InnoDB;

-- ============================================================
--  SEED DATA
-- ============================================================

-- Both seeded accounts use the password:  password
-- (Change it after login, or run tools/reset_admin.php)
INSERT INTO users (id, name, email, phone, password, role, wallet_balance) VALUES
(1, 'System Admin', 'admin@busgo.com', '01700000000',
 '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 0),
(2, 'John Doe', 'john@example.com', '01811111111',
 '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer', 500);

INSERT INTO buses (id, bus_name, bus_number, bus_type, seat_layout, total_seats, amenities) VALUES
(1, 'Green Line Express',    'GL-1101', 'AC',         '2x2', 40, 'WiFi, AC, Water, Blanket'),
(2, 'Shyamoli Deluxe',       'SH-2202', 'Non-AC',     '2x2', 44, 'Water, Reading Light'),
(3, 'Hanif Volvo',           'HF-3303', 'AC',         '2x2', 40, 'WiFi, AC, Snacks, USB Charging'),
(4, 'Ena Sleeper Coach',     'EN-4404', 'Sleeper',    '2x1', 30, 'AC, Blanket, Pillow, Curtains'),
(5, 'Soudia Classic',        'SD-5505', 'Non-AC',     '2x2', 44, 'Water'),
(6, 'Desh Travels Platinum', 'DT-6606', 'AC',         '2x2', 36, 'WiFi, AC, Snacks, Blanket, USB Charging');

INSERT INTO routes (id, source, destination, distance_km, duration_minutes) VALUES
(1, 'Dhaka', 'Chattogram', 264, 420),
(2, 'Chattogram', 'Dhaka', 264, 420),
(3, 'Dhaka', 'Sylhet', 240, 360),
(4, 'Sylhet', 'Dhaka', 240, 360),
(5, 'Dhaka', "Cox's Bazar", 400, 600),
(6, "Cox's Bazar", 'Dhaka', 400, 600),
(7, 'Dhaka', 'Rajshahi', 245, 390),
(8, 'Dhaka', 'Khulna', 270, 420);

INSERT INTO boarding_points (route_id, name, type) VALUES
(1, 'Gabtoli Counter', 'boarding'), (1, 'Kallyanpur Counter', 'boarding'), (1, 'Sayedabad Counter', 'boarding'),
(1, 'A.K. Khan', 'dropping'), (1, 'GEC Circle', 'dropping'), (1, 'Station Road', 'dropping'),
(2, 'A.K. Khan', 'boarding'), (2, 'GEC Circle', 'boarding'),
(2, 'Sayedabad Counter', 'dropping'), (2, 'Gabtoli Counter', 'dropping'),
(3, 'Fakirapool Counter', 'boarding'), (3, 'Sayedabad Counter', 'boarding'),
(3, 'Kadamtali', 'dropping'), (3, 'Humayun Rashid Chattar', 'dropping'),
(4, 'Kadamtali', 'boarding'), (4, 'Fakirapool Counter', 'dropping'),
(5, 'Arambagh Counter', 'boarding'), (5, 'Sayedabad Counter', 'boarding'),
(5, 'Kolatoli', 'dropping'), (5, 'Jhautola', 'dropping'),
(6, 'Kolatoli', 'boarding'), (6, 'Arambagh Counter', 'dropping'),
(7, 'Gabtoli Counter', 'boarding'), (7, 'Rajshahi Terminal', 'dropping'),
(8, 'Gabtoli Counter', 'boarding'), (8, 'Sonadanga Terminal', 'dropping');

INSERT INTO schedules (id, bus_id, route_id, departure_time, arrival_time, fare, operating_days) VALUES
(1,  1, 1, '08:00:00', '15:00:00', 1200, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(2,  3, 1, '22:30:00', '05:30:00', 1400, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(3,  2, 1, '09:30:00', '17:00:00',  700, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(4,  1, 2, '08:00:00', '15:00:00', 1200, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(5,  4, 5, '21:00:00', '07:00:00', 1800, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(6,  6, 5, '07:30:00', '17:30:00', 1600, 'Mon,Wed,Fri,Sun'),
(7,  2, 3, '07:00:00', '13:00:00',  600, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(8,  3, 3, '23:00:00', '05:00:00', 1100, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(9,  5, 7, '08:15:00', '14:45:00',  650, 'Mon,Tue,Wed,Thu,Fri,Sat'),
(10, 6, 4, '15:00:00', '21:00:00', 1100, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(11, 5, 8, '06:45:00', '13:45:00',  650, 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'),
(12, 1, 6, '09:00:00', '19:00:00', 1650, 'Tue,Thu,Sat,Sun');

INSERT INTO coupons (code, type, value, min_amount, max_discount, valid_from, valid_to, usage_limit) VALUES
('WELCOME10',  'percent', 10, 500,  150,  '2026-01-01', '2026-12-31', 500),
('FLAT100',    'flat',    100, 800,  NULL, '2026-01-01', '2026-12-31', 200),
('EIDSPECIAL', 'percent', 15, 1000, 300,  '2026-06-01', '2026-09-30', 100);

INSERT INTO settings (setting_key, setting_value) VALUES
('site_name', 'BusGo'),
('currency', '৳'),
('support_email', 'support@busgo.com'),
('support_phone', '16234'),
('max_seats_per_booking', '6'),
('seat_lock_minutes', '10'),
('refund_full_hours', '24'),
('refund_full_percent', '90'),
('refund_partial_hours', '12'),
('refund_partial_percent', '50');

-- Two completed demo bookings (so the dashboard / reviews are not empty)
INSERT INTO bookings (id, pnr, user_id, schedule_id, journey_date, boarding_point, dropping_point,
                      seats_count, amount, discount, total, status) VALUES
(1, 'BGDEMO001', 2, 1, '2026-07-10', 'Gabtoli Counter', 'GEC Circle', 2, 2400, 0, 2400, 'confirmed'),
(2, 'BGDEMO002', 2, 7, '2026-07-12', 'Fakirapool Counter', 'Kadamtali', 1, 600, 0, 600, 'confirmed');

INSERT INTO booking_seats (booking_id, seat_number, passenger_name, passenger_age, passenger_gender) VALUES
(1, 'A1', 'John Doe', 32, 'Male'),
(1, 'B1', 'Jane Doe', 29, 'Female'),
(2, 'C3', 'John Doe', 32, 'Male');

INSERT INTO payments (booking_id, method, amount, txn_id, status) VALUES
(1, 'card', 2400, 'TXNDEMO0001', 'success'),
(2, 'mobile_banking', 600, 'TXNDEMO0002', 'success');

INSERT INTO reviews (user_id, booking_id, rating, comment, status) VALUES
(2, 1, 5, 'Very comfortable journey. The bus left right on time and the seats were spacious.', 'approved'),
(2, 2, 4, 'Good service and friendly staff. Reached Sylhet a little late but overall a smooth ride.', 'approved');
