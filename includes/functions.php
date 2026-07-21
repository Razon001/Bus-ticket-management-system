<?php
/**
 * BusGo — shared helper functions.
 * Loaded automatically by config.php.
 */

/* =========================================================
   Basics
   ========================================================= */

function db(): PDO {
    global $pdo;
    return $pdo;
}

/** HTML-escape output */
function e($str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void {
    // Discard any partially-rendered output so the Location header is sent cleanly.
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Location: ' . $url);
    exit;
}

/** Flash messages (one-shot, shown by header include) */
function flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/* =========================================================
   Settings (cached per request)
   ========================================================= */

function setting(string $key, $default = null) {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT setting_key, setting_value FROM settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache[$key] ?? $default;
}

function money($amount): string {
    return setting('currency', '৳') . number_format((float)$amount, 0);
}

/* =========================================================
   CSRF protection
   ========================================================= */

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $sent = $_POST['csrf'] ?? '';
        if (!hash_equals(csrf_token(), $sent)) {
            http_response_code(403);
            die('Invalid CSRF token. Go back, refresh the page and try again.');
        }
    }
}

/* =========================================================
   Auth
   ========================================================= */

/** Currently logged-in user row (fresh from DB) or null. */
function user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['user_id'])) {
            $st = db()->prepare('SELECT * FROM users WHERE id = ?');
            $st->execute([$_SESSION['user_id']]);
            $u = $st->fetch() ?: null;
            if ($u && $u['status'] === 'blocked') {
                unset($_SESSION['user_id']);
                $u = null;
            }
        }
    }
    return $u;
}

function is_logged_in(): bool { return user() !== null; }
function is_admin(): bool     { $u = user(); return $u && $u['role'] === 'admin'; }

function require_login(): void {
    if (!is_logged_in()) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? 'index.php';
        flash('error', 'Please log in to continue.');
        redirect('login.php');
    }
}

function require_admin(): void {
    if (!is_logged_in()) {
        flash('error', 'Please log in as an administrator.');
        redirect('../login.php');
    }
    if (!is_admin()) {
        flash('error', 'You are not authorised to open the admin panel.');
        redirect('../index.php');
    }
}

/* =========================================================
   Identifiers
   ========================================================= */

function pnr_new(): string {
    do {
        $pnr = 'BG' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
        $st = db()->prepare('SELECT id FROM bookings WHERE pnr = ?');
        $st->execute([$pnr]);
    } while ($st->fetch());
    return $pnr;
}

function txn_new(): string {
    return 'TXN' . strtoupper(substr(bin2hex(random_bytes(6)), 0, 11));
}

/* =========================================================
   Seat map helpers
   ========================================================= */

/**
 * Build the seat layout for a bus.
 * Returns ['rows' => [ ['A1','B1','C1','D1'], ... ], 'aisle_after' => 2]
 */
function seat_rows(string $layout, int $total): array {
    if ($layout === '2x1') { $left = 2; $right = 1; }
    else                   { $left = 2; $right = 2; }
    $letters = ['A', 'B', 'C', 'D'];
    $perRow  = $left + $right;
    $rows    = [];
    $count   = 0;
    $rowNum  = 1;
    while ($count < $total) {
        $line = [];
        for ($i = 0; $i < $perRow && $count < $total; $i++) {
            $line[] = $letters[$i] . $rowNum;
            $count++;
        }
        $rows[] = $line;
        $rowNum++;
    }
    return ['rows' => $rows, 'aisle_after' => $left];
}

/** Seat numbers already sold for a trip (confirmed bookings). */
function booked_seats(int $scheduleId, string $date): array {
    $st = db()->prepare(
        "SELECT bs.seat_number
           FROM booking_seats bs
           JOIN bookings b ON b.id = bs.booking_id
          WHERE b.schedule_id = ? AND b.journey_date = ? AND b.status = 'confirmed'"
    );
    $st->execute([$scheduleId, $date]);
    return array_column($st->fetchAll(), 'seat_number');
}

/** Remove expired temporary holds. */
function release_expired_locks(): void {
    db()->query('DELETE FROM seat_locks WHERE expires_at < NOW()');
}

/** Seats locked by OTHER sessions right now. */
function locked_seats(int $scheduleId, string $date): array {
    $st = db()->prepare(
        'SELECT seat_number FROM seat_locks
          WHERE schedule_id = ? AND journey_date = ? AND expires_at > NOW() AND session_id <> ?'
    );
    $st->execute([$scheduleId, $date, session_id()]);
    return array_column($st->fetchAll(), 'seat_number');
}

/**
 * Try to hold the given seats for this session.
 * Returns TRUE on success, or the seat number that could not be locked.
 */
function lock_seats(int $scheduleId, string $date, array $seats) {
    release_expired_locks();
    $minutes = (int)setting('seat_lock_minutes', 10);
    $expires = date('Y-m-d H:i:s', time() + $minutes * 60);
    $sid     = session_id();

    // Clear any previous holds owned by this session on this trip.
    $st = db()->prepare('DELETE FROM seat_locks WHERE schedule_id = ? AND journey_date = ? AND session_id = ?');
    $st->execute([$scheduleId, $date, $sid]);

    $ins = db()->prepare(
        'INSERT INTO seat_locks (schedule_id, journey_date, seat_number, session_id, expires_at)
         VALUES (?,?,?,?,?)'
    );
    foreach ($seats as $seat) {
        try {
            $ins->execute([$scheduleId, $date, $seat, $sid, $expires]);
        } catch (PDOException $ex) {
            return $seat; // someone else holds it
        }
    }
    return true;
}

/** Do we still own valid locks for all of these seats? */
function my_locks_valid(int $scheduleId, string $date, array $seats): bool {
    if (!$seats) return false;
    $ph = implode(',', array_fill(0, count($seats), '?'));
    $st = db()->prepare(
        "SELECT COUNT(*) c FROM seat_locks
          WHERE schedule_id = ? AND journey_date = ? AND session_id = ?
            AND expires_at > NOW() AND seat_number IN ($ph)"
    );
    $st->execute(array_merge([$scheduleId, $date, session_id()], $seats));
    return (int)$st->fetch()['c'] === count($seats);
}

/* =========================================================
   Trip helpers
   ========================================================= */

/** Full schedule row joined with bus + route, or null. */
function get_trip(int $scheduleId): ?array {
    $st = db()->prepare(
        'SELECT s.*, b.bus_name, b.bus_number, b.bus_type, b.seat_layout, b.total_seats, b.amenities,
                r.source, r.destination, r.distance_km, r.duration_minutes
           FROM schedules s
           JOIN buses  b ON b.id = s.bus_id
           JOIN routes r ON r.id = s.route_id
          WHERE s.id = ?'
    );
    $st->execute([$scheduleId]);
    return $st->fetch() ?: null;
}

function trip_departure_ts(array $trip, string $date): int {
    return strtotime($date . ' ' . $trip['departure_time']);
}

function fmt_time(string $t): string  { return date('h:i A', strtotime($t)); }
function fmt_date(string $d): string  { return date('D, d M Y', strtotime($d)); }
function fmt_duration(int $m): string { return floor($m / 60) . 'h ' . ($m % 60) . 'm'; }

/* =========================================================
   Refund policy
   ========================================================= */

/** Refund percentage based on hours remaining before departure. */
function refund_percent(float $hoursLeft): int {
    if ($hoursLeft >= (float)setting('refund_full_hours', 24)) {
        return (int)setting('refund_full_percent', 90);
    }
    if ($hoursLeft >= (float)setting('refund_partial_hours', 12)) {
        return (int)setting('refund_partial_percent', 50);
    }
    return 0;
}

/* =========================================================
   Wallet
   ========================================================= */

/**
 * Adjust a user's wallet and record the transaction.
 * Call inside an open PDO transaction when part of a bigger operation.
 */
function wallet_adjust(int $userId, float $amount, string $type, string $desc): void {
    if ($type === 'debit') {
        $st = db()->prepare('UPDATE users SET wallet_balance = wallet_balance - ? WHERE id = ?');
    } else {
        $st = db()->prepare('UPDATE users SET wallet_balance = wallet_balance + ? WHERE id = ?');
    }
    $st->execute([$amount, $userId]);
    $st = db()->prepare(
        'INSERT INTO wallet_transactions (user_id, type, amount, description) VALUES (?,?,?,?)'
    );
    $st->execute([$userId, $type, $amount, $desc]);
}

/* =========================================================
   Email (best effort — requires a configured mail server)
   ========================================================= */

function send_mail(string $to, string $subject, string $html): bool {
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=UTF-8\r\n";
    $headers .= 'From: ' . setting('site_name', 'BusGo') . ' <' . setting('support_email', 'no-reply@busgo.com') . ">\r\n";
    return @mail($to, $subject, $html, $headers);
}

/* =========================================================
   Booking display status
   ========================================================= */

function booking_display_status(array $b, array $trip): string {
    if ($b['status'] === 'cancelled') return 'cancelled';
    if ($b['status'] === 'confirmed' && trip_departure_ts($trip, $b['journey_date']) < time()) {
        return 'completed';
    }
    return $b['status'];
}

/* =========================================================
   Code 39 barcode — rendered with pure PHP + CSS divs
   ========================================================= */

function barcode39(string $code): string {
    $map = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn',
        'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw',
        'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn',
        'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn', 'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww',
        'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww', 'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn',
        'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
        'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw',
        'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn', '-' => 'nwnnnnwnw', ' ' => 'nwwnnnnwn',
        '*' => 'nwnnwnwnn',
    ];
    $code = '*' . strtoupper(preg_replace('/[^0-9A-Z\- ]/', '', $code)) . '*';
    $html = '<div class="barcode" aria-label="' . e($code) . '">';
    foreach (str_split($code) as $ch) {
        if (!isset($map[$ch])) continue;
        $pattern = $map[$ch];
        for ($i = 0; $i < 9; $i++) {
            $wide  = $pattern[$i] === 'w';
            $isBar = ($i % 2 === 0); // bars and spaces alternate, starting with a bar
            $cls   = ($isBar ? 'bar' : 'gap') . ($wide ? ' wide' : '');
            $html .= '<span class="' . $cls . '"></span>';
        }
        $html .= '<span class="gap"></span>'; // inter-character gap
    }
    return $html . '</div>';
}

/* =========================================================
   Coupons
   ========================================================= */

/** Fetch a coupon by code if it is currently usable, else null. */
function find_valid_coupon(string $code): ?array {
    $st = db()->prepare(
        "SELECT * FROM coupons
          WHERE code = ? AND status = 'active'
            AND valid_from <= CURDATE() AND valid_to >= CURDATE()
            AND used_count < usage_limit"
    );
    $st->execute([strtoupper(trim($code))]);
    return $st->fetch() ?: null;
}

/** Discount a coupon gives on a subtotal (0 if below its minimum). */
function coupon_discount(array $c, float $subtotal): float {
    if ($subtotal < (float)$c['min_amount']) return 0.0;
    if ($c['type'] === 'flat') {
        $d = min((float)$c['value'], $subtotal);
    } else {
        $d = $subtotal * (float)$c['value'] / 100;
        if ($c['max_discount'] !== null) $d = min($d, (float)$c['max_discount']);
    }
    return round(min($d, $subtotal), 2);
}

/* =========================================================
   Simple pagination helper
   ========================================================= */

function paginate(int $total, int $perPage = 15): array {
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = max(1, min($pages, (int)($_GET['page'] ?? 1)));
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'per' => $perPage];
}

function pager_links(array $p, array $extraParams = []): string {
    if ($p['pages'] <= 1) return '';
    $html = '<div class="pager">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        $q = http_build_query(array_merge($extraParams, ['page' => $i]));
        $cls = $i === $p['page'] ? 'active' : '';
        $html .= '<a class="' . $cls . '" href="?' . e($q) . '">' . $i . '</a>';
    }
    return $html . '</div>';
}
