<?php
declare(strict_types=1);

const NEXT = ['received'=>'inspection','inspection'=>'in repair','in repair'=>'quality check','quality check'=>'ready'];
const PAY_METHODS = ['Cash','Card','DuitNow QR','Bank transfer'];

/* ---------- shared queries ---------- */
function jobSelect(): string {
    return "SELECT j.id,j.job_no,j.status,j.est_state,j.km,j.problems,j.created_at,j.mechanic_id,j.customer_id,
        v.plate,v.make,v.model,v.year,c.name AS customer,c.phone,c.channel,m.name AS mechanic,
        (SELECT COALESCE(SUM(qty*unit_price),0) FROM estimate_lines e WHERE e.job_id=j.id) AS est_total,
        i.inv_no,i.total AS inv_total,i.paid_at
      FROM jobs j JOIN vehicles v ON v.id=j.vehicle_id JOIN users c ON c.id=j.customer_id
      LEFT JOIN users m ON m.id=j.mechanic_id LEFT JOIN invoices i ON i.job_id=j.id";
}
function getJob(int|string $id): array { $j = row(jobSelect() . ' WHERE j.id=?', [$id]); if (!$j) fail('Job not found', 404); return $j; }
function canSee(array $u, array $j): bool {
    return match ($u['role']) { 'customer' => (int)$j['customer_id'] === (int)$u['id'], 'mechanic' => (int)$j['mechanic_id'] === (int)$u['id'], 'parts' => false, default => true };
}
function jobDetail(array $u, int|string $id): array {
    $j = getJob($id);
    if (!canSee($u, $j)) fail('You cannot open this job.', 403);
    $j['lines']  = rows('SELECT id,kind,ref_id,description,qty,unit_price FROM estimate_lines WHERE job_id=? ORDER BY id', [$j['id']]);
    $j['work']   = rows('SELECT w.description,w.hours,w.at,u.name AS by_name FROM work_logs w JOIN users u ON u.id=w.user_id WHERE w.job_id=? ORDER BY w.id', [$j['id']]);
    $j['used']   = rows('SELECT pu.qty,pu.at,p.name FROM parts_used pu JOIN parts p ON p.id=pu.part_id WHERE pu.job_id=? ORDER BY pu.id', [$j['id']]);
    $j['log']    = rows('SELECT l.status,l.at,u.name AS by_name FROM job_status_log l LEFT JOIN users u ON u.id=l.by_user WHERE l.job_id=? ORDER BY l.id', [$j['id']]);
    $inv = row('SELECT id,inv_no,total,paid_method,paid_at,created_at FROM invoices WHERE job_id=?', [$j['id']]);
    if ($inv) $inv['lines'] = rows('SELECT kind,description,qty,unit_price FROM invoice_lines WHERE invoice_id=? ORDER BY id', [$inv['id']]);
    $j['invoice'] = $inv;
    return $j;
}
function logStatus(int $jobId, string $status, ?int $by): void { q('INSERT INTO job_status_log (job_id,status,by_user,at) VALUES (?,?,?,?)', [$jobId, $status, $by, now()]); }

function nextJobNo(): string {
    $m = 0;
    foreach (['SELECT job_no FROM jobs', "SELECT job_no FROM bookings WHERE job_no<>''"] as $sql)
        foreach (rows($sql) as $r) $m = max($m, (int)substr($r['job_no'], 3));
    return 'JC-' . str_pad((string)($m + 1), 4, '0', STR_PAD_LEFT);
}
function newJob(int $vehicleId, int $customerId, ?int $bookingId, ?int $mechId, int $km, string $problems, ?array $svc, int $by, ?string $jobNo = null): array {
    $pdo = db(); $pdo->beginTransaction();
    try {
        q('INSERT INTO jobs (job_no,vehicle_id,customer_id,booking_id,mechanic_id,status,km,problems,est_state,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
          [$jobNo ?: nextJobNo(), $vehicleId, $customerId, $bookingId, $mechId, 'received', $km, $problems, 'draft', now()]);
        $id = lastId(); $no = (string)val('SELECT job_no FROM jobs WHERE id=?', [$id]);
        if ($svc) q('INSERT INTO estimate_lines (job_id,kind,ref_id,description,qty,unit_price) VALUES (?,?,?,?,1,?)', [$id, 'svc', $svc['id'], $svc['name'], $svc['price']]);
        logStatus($id, 'received', $by);
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    $v = row('SELECT plate,make,model FROM vehicles WHERE id=?', [$vehicleId]);
    $sent = notify($customerId, 'customer', $no, "Your {$v['make']} {$v['model']} ({$v['plate']}) is now Received. Your job card number is $no. Use it with the plate number on the Track page.");
    if ($mechId) notify($mechId, 'staff', $no, "New job $no assigned to you: {$v['make']} {$v['model']} ({$v['plate']}).");
    return ['id' => $id, 'job_no' => $no, 'sent' => $sent];
}
function freeSlots(string $date): array {
    $c = cfg(); $out = [];
    $isToday = $date === date('Y-m-d'); $hr = (int)date('G');
    foreach ($c['slots'] as $s) {
        if ($isToday && (int)substr($s, 0, 2) <= $hr) continue;
        $n = (int)val("SELECT COUNT(*) FROM bookings WHERE (status IN ('pending','accepted') AND book_date=? AND book_time=?) OR (status='proposed' AND prop_date=? AND prop_time=?)", [$date, $s, $date, $s]);
        if ($n < $c['bays']) $out[] = ['time' => $s, 'free' => $c['bays'] - $n];
    }
    return $out;
}
function makeInvoice(array $j): void {
    if (row('SELECT id FROM invoices WHERE job_id=?', [$j['id']])) return;
    $lines = rows("SELECT kind,description,qty,unit_price FROM estimate_lines WHERE job_id=? AND kind='svc'", [$j['id']]);
    foreach (rows('SELECT p.name,SUM(pu.qty) AS qty,p.price FROM parts_used pu JOIN parts p ON p.id=pu.part_id WHERE pu.job_id=? GROUP BY pu.part_id,p.name,p.price', [$j['id']]) as $p)
        $lines[] = ['kind' => 'part', 'description' => $p['name'], 'qty' => (int)$p['qty'], 'unit_price' => $p['price']];
    $total = 0.0; foreach ($lines as $l) $total += $l['qty'] * (float)$l['unit_price'];
    $seq = (int)val("SELECT COALESCE(MAX(id),0) FROM invoices") + 1;
    q('INSERT INTO invoices (inv_no,job_id,total,created_at) VALUES (?,?,?,?)', ['INV-' . (2300 + $seq), $j['id'], round($total, 2), now()]);
    $iid = lastId();
    foreach ($lines as $l) q('INSERT INTO invoice_lines (invoice_id,kind,description,qty,unit_price) VALUES (?,?,?,?,?)', [$iid, $l['kind'], $l['description'], $l['qty'], $l['unit_price']]);
}
function lowStock(int $partId, string $jobNo): ?string {
    $p = row('SELECT name,qty,min_qty FROM parts WHERE id=?', [$partId]);
    if ($p && $p['qty'] <= $p['min_qty']) return notify(null, 'parts', $jobNo, "Low stock: {$p['name']} ({$p['qty']} left, reorder level {$p['min_qty']}).");
    return null;
}
function userRow(array $r): array { unset($r['pass_hash']); return $r; }

function pendingBooking($id): array {
    $bk = row("SELECT * FROM bookings WHERE id=? AND status='pending'", [$id]);
    if (!$bk) fail('This request was already answered or does not exist.', 404);
    return $bk;
}

function decideStaff($id, bool $yes): array {
    need('manager'); $u = row("SELECT id,name,role FROM users WHERE id=? AND approval='pending' AND role<>'customer'", [$id]);
    if (!$u) fail('This sign-up was already answered.', 404);
    q('UPDATE users SET approval=? WHERE id=?', [$yes ? 'approved' : 'declined', $u['id']]);
    $msg = $yes ? "Welcome {$u['name']}! The workshop manager approved your account. You can sign in now." : 'The workshop manager declined your staff sign-up.';
    return ['sent' => notify((int)$u['id'], 'staff', '', $msg), 'approval' => $yes ? 'approved' : 'declined'];
}

/* ---------- routes ---------- */
function routes(): array { return [

/* auth */
['GET', 'auth/me', fn() => ['user' => me(), 'csrf' => $_SESSION['csrf']]],
['POST', 'auth/login', function () {
    $b = body(); $name = strtolower(str($b, 'username', 30)); $pw = str($b, 'password', 200);
    $tries = $_SESSION['tries'] ?? 0;
    if ($tries >= 8) fail('Too many wrong attempts. Close the browser and try again later.', 429);
    $u = row('SELECT * FROM users WHERE username=?', [$name]);
    if (!$u || !password_verify($pw, $u['pass_hash'])) { $_SESSION['tries'] = $tries + 1; fail('Wrong username or password.', 401); }
    if ($u['approval'] === 'pending') fail('Your staff account is waiting for the workshop manager to approve it. You will be able to sign in once it is approved.', 403);
    if ($u['approval'] === 'declined') fail('Your staff sign-up was declined by the workshop manager.', 403);
    if (!(int)$u['active']) fail('This account is deactivated. Ask the workshop manager.', 403);
    session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id']; $_SESSION['tries'] = 0;
    return ['user' => userRow($u), 'csrf' => $_SESSION['csrf']];
}],
['POST', 'auth/logout', function () { $_SESSION = []; session_regenerate_id(true); $_SESSION['csrf'] = bin2hex(random_bytes(16)); return ['ok' => true, 'csrf' => $_SESSION['csrf']]; }],
['POST', 'auth/register', function () {
    $b = body(); $un = strtolower(str($b, 'username', 20));
    if (!preg_match('/^[a-z0-9._]{3,20}$/', $un)) fail('Username: 3–20 lowercase letters, numbers, dot or underscore.');
    $pw = str($b, 'password', 200); if (mb_strlen($pw) < 8) fail('Password needs at least 8 characters.');
    $email = str($b, 'email', 120); if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email address.');
    $ch = in_array($b['channel'] ?? '', ['SMS','Email','WhatsApp'], true) ? $b['channel'] : 'SMS';
    $role = $b['role'] ?? 'customer'; if (!in_array($role, ['customer','advisor','mechanic','parts'], true)) fail('Pick a role.');
    if (row('SELECT id FROM users WHERE username=?', [$un])) fail('That username is taken.', 409);
    $staff = $role !== 'customer';
    q('INSERT INTO users (username,name,role,phone,email,channel,pass_hash,active,approval,created_at) VALUES (?,?,?,?,?,?,?,1,?,?)',
      [$un, str($b, 'name', 100), $role, str($b, 'phone', 30, !$staff), $email, $ch, password_hash($pw, PASSWORD_DEFAULT), $staff ? 'pending' : 'approved', now()]);
    $id = lastId();
    if ($staff) {
        notify(null, 'staff', '', 'New staff sign-up: ' . str($b, 'name', 100) . " ($role) is waiting for your approval. Open Staff to approve or decline.");
        return ['pending' => true, 'message' => 'Thank you. Your sign-up was sent to the workshop manager. You can sign in as soon as it is approved.', 'csrf' => $_SESSION['csrf']];
    }
    session_regenerate_id(true); $_SESSION['uid'] = $id;
    return ['user' => me(), 'csrf' => $_SESSION['csrf']];
}],

/* public */
['GET', 'public/info', function () {
    $act = (int)val("SELECT COUNT(*) FROM jobs WHERE status IN ('inspection','in repair','quality check')");
    return [
        'services' => rows('SELECT id,name,icon,price,bookable FROM services ORDER BY id'),
        'in_bay' => $act, 'bays' => cfg()['bays'],
        'ready' => (int)val("SELECT COUNT(*) FROM jobs WHERE status='ready'"),
        'due_today' => (int)val("SELECT COUNT(*) FROM bookings WHERE book_date=? AND status IN ('pending','accepted')", [date('Y-m-d')]),
    ];
}],
['GET', 'public/track', function () {
    $no = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['no'] ?? ''))); $pl = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['plate'] ?? '')));
    if ($no === '' || $pl === '') fail('Enter the job card number and the plate number.');
    $j = null;
    foreach (rows(jobSelect() . ' WHERE REPLACE(UPPER(j.job_no), \'-\', \'\')=?', [$no]) as $r) if (strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $r['plate'])) === $pl) $j = $r;
    if (!$j) {
        $bk = row("SELECT b.book_date,b.book_time,v.plate FROM bookings b JOIN vehicles v ON v.id=b.vehicle_id WHERE REPLACE(UPPER(b.job_no), '-', '')=? AND b.status IN ('pending','accepted','proposed')", [$no]);
        if ($bk && strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $bk['plate'])) === $pl) fail("This job card is booked for {$bk['book_date']} at {$bk['book_time']}. Tracking starts when your car is received.", 404);
        fail('No job found. Check the number in your message and the plate.', 404);
    }
    $j['log'] = rows('SELECT status,at FROM job_status_log WHERE job_id=? ORDER BY id', [$j['id']]);
    foreach (['phone','channel','customer','customer_id','id'] as $k) unset($j[$k]);
    return $j;
}],
['GET', 'slots', function () {
    $d = (string)($_GET['date'] ?? ''); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || $d < date('Y-m-d')) fail('Pick today or a later date.');
    return ['slots' => freeSlots($d)];
}],

/* customer */
['GET', 'vehicles', function () { $u = need('customer'); return rows('SELECT id,plate,make,model,year,km,(SELECT COUNT(*) FROM jobs j WHERE j.vehicle_id=vehicles.id AND j.status=\'completed\') AS visits FROM vehicles WHERE owner_id=? ORDER BY id', [$u['id']]); }],
['POST', 'vehicles', function () {
    $u = need('customer'); $b = body();
    $pl = strtoupper(preg_replace('/\s+/', ' ', str($b, 'plate', 15)));
    if (!preg_match('/^[A-Z0-9 ]{2,15}$/', $pl)) fail('Plate number can only have letters, numbers and spaces.');
    if (row('SELECT id FROM vehicles WHERE REPLACE(plate,\' \',\'\')=?', [str_replace(' ', '', $pl)])) fail("$pl is already registered.", 409);
    q('INSERT INTO vehicles (owner_id,plate,make,model,year,km) VALUES (?,?,?,?,?,0)', [$u['id'], $pl, str($b, 'make', 40), str($b, 'model', 60), intv($b, 'year', 1980, (int)date('Y') + 1)]);
    return ['id' => lastId()];
}],
['GET', 'bookings', function () {
    $u = need('customer', 'advisor', 'manager');
    $sql = "SELECT b.id,b.job_no,b.book_date,b.book_time,b.note,b.status,b.reason,b.prop_date,b.prop_time,b.customer_id,c.name AS customer,c.phone,v.plate,v.make,v.model,s.name AS service
            FROM bookings b JOIN users c ON c.id=b.customer_id JOIN vehicles v ON v.id=b.vehicle_id JOIN services s ON s.id=b.service_id";
    return $u['role'] === 'customer' ? rows("$sql WHERE b.customer_id=? ORDER BY b.book_date DESC,b.book_time", [$u['id']])
                                      : rows("$sql WHERE b.status IN ('pending','accepted','proposed') ORDER BY b.status='pending' DESC,b.book_date,b.book_time");
}],
['POST', 'bookings', function () {
    $u = need('customer'); $b = body();
    $v = row('SELECT id FROM vehicles WHERE id=? AND owner_id=?', [intv($b, 'vehicle_id'), $u['id']]); if (!$v) fail('That is not your car.', 403);
    $s = row('SELECT id,name FROM services WHERE id=? AND bookable=1', [intv($b, 'service_id')]); if (!$s) fail('Pick a service.');
    $d = str($b, 'date', 10); $t = str($b, 'time', 5);
    if (!in_array($t, array_column(freeSlots($d), 'time'), true)) fail('That time is full or not available. Pick another.', 409);
    $no = nextJobNo();
    q('INSERT INTO bookings (customer_id,vehicle_id,service_id,job_no,book_date,book_time,note,status,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
      [$u['id'], $v['id'], $s['id'], $no, $d, $t, str($b, 'note', 300, false), 'pending', now()]);
    $sent = notify((int)$u['id'], 'customer', $no, "Booking request received: {$s['name']} on $d at $t. Your job card number is $no. The workshop will accept it, or suggest another time, and you will get a message here.");
    notify(null, 'staff', $no, "New booking request $no from {$u['name']}: {$s['name']} on $d at $t. Open Bookings to accept, reject or suggest a new time.");
    return ['id' => lastId(), 'job_no' => $no, 'sent' => $sent];
}],
['POST', 'bookings/{id}/cancel', function ($a) {
    $u = need('customer'); $bk = row("SELECT job_no,book_date,book_time FROM bookings WHERE id=? AND customer_id=? AND status IN ('pending','accepted','proposed')", [$a['id'], $u['id']]);
    if (!$bk) fail('Booking not found.', 404);
    q("UPDATE bookings SET status='cancelled' WHERE id=?", [$a['id']]);
    notify(null, 'staff', $bk['job_no'], "{$u['name']} cancelled booking {$bk['job_no']} ({$bk['book_date']} {$bk['book_time']}).");
    return ['ok' => true];
}],
['POST', 'bookings/{id}/accept', function ($a) {
    need('advisor', 'manager'); $bk = pendingBooking($a['id']);
    q("UPDATE bookings SET status='accepted',reason='' WHERE id=?", [$bk['id']]);
    return ['sent' => notify((int)$bk['customer_id'], 'customer', $bk['job_no'], "Good news: your booking {$bk['job_no']} was accepted. We will see you on {$bk['book_date']} at {$bk['book_time']}. Your job card number is {$bk['job_no']}.")];
}],
['POST', 'bookings/{id}/reject', function ($a) {
    need('advisor', 'manager'); $b = body(); $bk = pendingBooking($a['id']); $why = str($b, 'reason', 300);
    q("UPDATE bookings SET status='rejected',reason=? WHERE id=?", [$why, $bk['id']]);
    return ['sent' => notify((int)$bk['customer_id'], 'customer', $bk['job_no'], "Sorry, your booking {$bk['job_no']} could not be accepted. Reason: $why. You are welcome to book another time.")];
}],
['POST', 'bookings/{id}/propose', function ($a) {
    need('advisor', 'manager'); $b = body(); $bk = pendingBooking($a['id']); $d = str($b, 'date', 10); $t = str($b, 'time', 5);
    if ($d === $bk['book_date'] && $t === $bk['book_time']) fail('Suggest a different time from the one the customer asked for.');
    if ($d < date('Y-m-d') || !in_array($t, array_column(freeSlots($d), 'time'), true)) fail('That time is full or not available. Pick another.', 409);
    q("UPDATE bookings SET status='proposed',prop_date=?,prop_time=?,reason=? WHERE id=?", [$d, $t, str($b, 'reason', 300, false), $bk['id']]);
    return ['sent' => notify((int)$bk['customer_id'], 'customer', $bk['job_no'], "We cannot take booking {$bk['job_no']} on {$bk['book_date']} at {$bk['book_time']}. Can you come on $d at $t instead? Open Bookings to accept or decline.")];
}],
['POST', 'bookings/{id}/respond', function ($a) {
    $u = need('customer'); $b = body();
    $bk = row("SELECT * FROM bookings WHERE id=? AND customer_id=? AND status='proposed'", [$a['id'], $u['id']]); if (!$bk) fail('There is no suggestion waiting for you.', 404);
    if (($b['decision'] ?? '') === 'accept') {
        q("UPDATE bookings SET status='accepted',book_date=prop_date,book_time=prop_time,prop_date=NULL,prop_time=NULL WHERE id=?", [$bk['id']]);
        notify(null, 'staff', $bk['job_no'], "{$u['name']} accepted the new time for {$bk['job_no']}: {$bk['prop_date']} at {$bk['prop_time']}.");
        return ['state' => 'accepted', 'sent' => notify((int)$u['id'], 'customer', $bk['job_no'], "Booking {$bk['job_no']} is now confirmed for {$bk['prop_date']} at {$bk['prop_time']}.")];
    }
    q("UPDATE bookings SET status='cancelled' WHERE id=?", [$bk['id']]);
    notify(null, 'staff', $bk['job_no'], "{$u['name']} declined the suggested time, booking {$bk['job_no']} is cancelled.");
    return ['state' => 'declined', 'sent' => notify((int)$u['id'], 'customer', $bk['job_no'], "Booking {$bk['job_no']} was cancelled. You can book another time any time.")];
}],
['GET', 'notifications', function () {
    $u = need();
    $sql = 'SELECT n.channel,n.job_no,n.message,n.at,n.audience,u.name AS to_name FROM notifications n LEFT JOIN users u ON u.id=n.user_id';
    return match ($u['role']) {
        'customer' => rows("$sql WHERE n.user_id=? ORDER BY n.id DESC LIMIT 60", [$u['id']]),
        'parts' => rows("$sql WHERE n.audience='parts' OR n.user_id=? ORDER BY n.id DESC LIMIT 60", [$u['id']]),
        'mechanic' => rows("$sql WHERE n.user_id=? ORDER BY n.id DESC LIMIT 60", [$u['id']]),
        default => rows("$sql WHERE n.audience IN ('customer','staff') OR n.user_id=? ORDER BY n.id DESC LIMIT 60", [$u['id']]),
    };
}],

/* jobs */
['GET', 'jobs', function () {
    $u = need('customer', 'advisor', 'mechanic', 'manager');
    $sql = jobSelect();
    return match ($u['role']) {
        'customer' => rows("$sql WHERE j.customer_id=? ORDER BY j.id DESC", [$u['id']]),
        'mechanic' => rows("$sql WHERE j.mechanic_id=? AND j.status NOT IN ('completed') ORDER BY j.id", [$u['id']]),
        default => rows("$sql ORDER BY j.id DESC LIMIT 300"),
    };
}],
['GET', 'jobs/{id}', fn($a) => jobDetail(need('customer', 'advisor', 'mechanic', 'manager'), $a['id'])],

['POST', 'bookings/{id}/arrive', function ($a) {
    $u = need('advisor', 'manager'); $b = body();
    $bk = row("SELECT b.*,s.name AS sname,s.price FROM bookings b JOIN services s ON s.id=b.service_id WHERE b.id=? AND b.status='accepted'", [$a['id']]); if (!$bk) fail('Accept the booking first, then mark the car as arrived.', 404);
    $mech = !empty($b['mechanic_id']) ? (int)$b['mechanic_id'] : null;
    if ($mech && !row("SELECT id FROM users WHERE id=? AND role='mechanic' AND active=1", [$mech])) fail('Pick a valid mechanic.');
    $r = newJob((int)$bk['vehicle_id'], (int)$bk['customer_id'], (int)$bk['id'], $mech, intv($b, 'km', 0, 2000000), str($b, 'problems', 1000), ['id' => $bk['service_id'], 'name' => $bk['sname'], 'price' => $bk['price']], (int)$u['id'], $bk['job_no'] ?: null);
    q("UPDATE bookings SET status='arrived' WHERE id=?", [$bk['id']]);
    return $r;
}],
['POST', 'walkin', function () {
    $u = need('advisor', 'manager'); $b = body();
    $cid = (int)($b['customer_id'] ?? 0);
    if (!$cid) {
        $name = str($b, 'name', 100); $ph = str($b, 'phone', 30);
        $un = 'w' . bin2hex(random_bytes(4));
        q('INSERT INTO users (username,name,role,phone,email,channel,pass_hash,active,created_at) VALUES (?,?,?,?,?,?,?,1,?)', [$un, $name, 'customer', $ph, null, 'SMS', '!', now()]);
        $cid = lastId();
    } elseif (!row("SELECT id FROM users WHERE id=? AND role='customer'", [$cid])) fail('Customer not found.');
    $pl = strtoupper(preg_replace('/\s+/', ' ', str($b, 'plate', 15)));
    $v = row('SELECT id,owner_id FROM vehicles WHERE REPLACE(plate,\' \',\'\')=?', [str_replace(' ', '', $pl)]);
    if ($v && (int)$v['owner_id'] !== $cid) fail("$pl belongs to another customer.", 409);
    if (!$v) { q('INSERT INTO vehicles (owner_id,plate,make,model,year,km) VALUES (?,?,?,?,?,?)', [$cid, $pl, str($b, 'make', 40), str($b, 'model', 60), intv($b, 'year', 1980, (int)date('Y') + 1), intv($b, 'km', 0, 2000000)]); $v = ['id' => lastId()]; }
    $mech = !empty($b['mechanic_id']) ? (int)$b['mechanic_id'] : null;
    return newJob((int)$v['id'], $cid, null, $mech, intv($b, 'km', 0, 2000000), str($b, 'problems', 1000), null, (int)$u['id']);
}],
['POST', 'jobs/{id}/assign', function ($a) {
    need('advisor', 'manager'); $b = body(); $j = getJob($a['id']);
    if ($j['status'] === 'completed') fail('This job is already completed.');
    $m = !empty($b['mechanic_id']) ? (int)$b['mechanic_id'] : null;
    if ($m && !($mu = row("SELECT name FROM users WHERE id=? AND role='mechanic' AND active=1", [$m]))) fail('Pick a valid mechanic.');
    q('UPDATE jobs SET mechanic_id=? WHERE id=?', [$m, $j['id']]);
    if ($m) notify($m, 'staff', $j['job_no'], "New job {$j['job_no']} assigned to you: {$j['make']} {$j['model']} ({$j['plate']}).");
    return ['sent' => $m ? notify((int)$j['customer_id'], 'customer', $j['job_no'], explode(' ', $mu['name'])[0] . " has been assigned to your {$j['make']} {$j['model']} ({$j['plate']}).") : null];
}],

/* estimate */
['POST', 'jobs/{id}/estimate/line', function ($a) {
    need('advisor', 'manager'); $b = body(); $j = getJob($a['id']);
    if ($j['status'] === 'completed' || $j['est_state'] === 'approved') fail('The estimate is already approved and locked.');
    $qty = intv($b, 'qty', 1, 99); $kind = ($b['kind'] ?? '') === 'part' ? 'part' : 'svc';
    $src = $kind === 'svc' ? row('SELECT id,name,price FROM services WHERE id=?', [intv($b, 'ref_id')]) : row('SELECT id,name,price FROM parts WHERE id=?', [intv($b, 'ref_id')]);
    if (!$src) fail('Item not found.', 404);
    q('INSERT INTO estimate_lines (job_id,kind,ref_id,description,qty,unit_price) VALUES (?,?,?,?,?,?)', [$j['id'], $kind, $src['id'], $src['name'], $qty, $src['price']]);
    q("UPDATE jobs SET est_state='draft' WHERE id=?", [$j['id']]);
    return ['ok' => true];
}],
['POST', 'jobs/{id}/estimate/clear', function ($a) {
    need('advisor', 'manager'); $j = getJob($a['id']);
    if ($j['est_state'] === 'approved') fail('The estimate is already approved and locked.');
    q('DELETE FROM estimate_lines WHERE job_id=?', [$j['id']]); q("UPDATE jobs SET est_state='draft' WHERE id=?", [$j['id']]); return ['ok' => true];
}],
['POST', 'jobs/{id}/estimate/send', function ($a) {
    need('advisor', 'manager'); $j = getJob($a['id']);
    if ($j['est_state'] === 'approved') fail('Already approved.');
    if ((float)$j['est_total'] <= 0) fail('Add at least one line first.');
    q("UPDATE jobs SET est_state='sent' WHERE id=?", [$j['id']]);
    return ['sent' => notify((int)$j['customer_id'], 'customer', $j['job_no'], 'An estimate of RM ' . number_format((float)$j['est_total'], 2) . " for {$j['plate']} is waiting for your approval.")];
}],
['POST', 'jobs/{id}/estimate/decision', function ($a) {
    $u = need('customer'); $b = body(); $j = getJob($a['id']);
    if ((int)$j['customer_id'] !== (int)$u['id']) fail('This is not your job.', 403);
    if ($j['est_state'] !== 'sent') fail('There is no estimate waiting for you.');
    $ok = ($b['decision'] ?? '') === 'approve';
    q('UPDATE jobs SET est_state=? WHERE id=?', [$ok ? 'approved' : 'rejected', $j['id']]);
    return ['ok' => true, 'state' => $ok ? 'approved' : 'rejected'];
}],

/* mechanic */
['POST', 'jobs/{id}/status', function ($a) {
    $u = need('mechanic', 'manager'); $b = body(); $j = getJob($a['id']);
    if ($u['role'] === 'mechanic' && (int)$j['mechanic_id'] !== (int)$u['id']) fail('This job is not assigned to you.', 403);
    $to = NEXT[$j['status']] ?? null;
    if (!$to || ($b['status'] ?? $to) !== $to) fail('This job cannot move to that stage.');
    if ($to === 'in repair' && $j['est_state'] !== 'approved') fail('The customer must approve the estimate before repair starts.', 409);
    q('UPDATE jobs SET status=? WHERE id=?', [$to, $j['id']]); logStatus((int)$j['id'], $to, (int)$u['id']);
    if ($to === 'ready') makeInvoice($j);
    $msg = "Your {$j['make']} {$j['model']} ({$j['plate']}) is now " . STATUS_LABEL[$to] . '.';
    if ($to === 'in repair' && $j['mechanic']) $msg .= ' Mechanic: ' . explode(' ', $j['mechanic'])[0] . '.';
    if ($to === 'ready') $msg .= ' Total RM ' . number_format((float)val('SELECT total FROM invoices WHERE job_id=?', [$j['id']]), 2) . '.';
    return ['status' => $to, 'sent' => notify((int)$j['customer_id'], 'customer', $j['job_no'], $msg)];
}],
['POST', 'jobs/{id}/work', function ($a) {
    $u = need('mechanic'); $b = body(); $j = getJob($a['id']);
    if ((int)$j['mechanic_id'] !== (int)$u['id']) fail('This job is not assigned to you.', 403);
    if (in_array($j['status'], ['ready', 'completed'], true)) fail('This job is already finished.');
    $h = (float)($b['hours'] ?? 0); if ($h <= 0 || $h > 24) fail('Hours must be between 0.25 and 24.');
    q('INSERT INTO work_logs (job_id,user_id,description,hours,at) VALUES (?,?,?,?,?)', [$j['id'], $u['id'], str($b, 'description', 300), $h, now()]);
    return ['ok' => true];
}],
['POST', 'jobs/{id}/parts', function ($a) {
    $u = need('mechanic'); $b = body(); $j = getJob($a['id']);
    if ((int)$j['mechanic_id'] !== (int)$u['id']) fail('This job is not assigned to you.', 403);
    if (in_array($j['status'], ['ready', 'completed'], true)) fail('This job is already finished.');
    $pid = intv($b, 'part_id'); $qty = intv($b, 'qty', 1, 99);
    $pdo = db(); $pdo->beginTransaction();
    try {
        $n = q('UPDATE parts SET qty=qty-? WHERE id=? AND qty>=?', [$qty, $pid, $qty])->rowCount();
        if (!$n) { $have = val('SELECT qty FROM parts WHERE id=?', [$pid]); $pdo->rollBack(); fail($have === null ? 'Part not found.' : "Only $have in stock.", 409); }
        q('INSERT INTO parts_used (job_id,part_id,qty,at) VALUES (?,?,?,?)', [$j['id'], $pid, $qty, now()]);
        q('INSERT INTO stock_moves (part_id,qty_change,reason,at) VALUES (?,?,?,?)', [$pid, -$qty, $j['job_no'], now()]);
        $pdo->commit();
    } catch (HttpError $e) { throw $e; } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return ['sent' => lowStock($pid, $j['job_no'])];
}],

/* payment */
['POST', 'jobs/{id}/pay', function ($a) {
    $u = need('advisor', 'manager'); $b = body(); $j = getJob($a['id']);
    $m = $b['method'] ?? ''; if (!in_array($m, PAY_METHODS, true)) fail('Choose a payment method.');
    if ($j['status'] !== 'ready' || !$j['inv_no'] || $j['paid_at']) fail('This job is not waiting for payment.');
    q('UPDATE invoices SET paid_method=?,paid_at=? WHERE job_id=?', [$m, now(), $j['id']]);
    q("UPDATE jobs SET status='completed' WHERE id=?", [$j['id']]); logStatus((int)$j['id'], 'completed', (int)$u['id']);
    if ((int)$j['km'] > 0) q('UPDATE vehicles SET km=? WHERE id=(SELECT vehicle_id FROM jobs WHERE id=?)', [$j['km'], $j['id']]);
    return ['sent' => notify((int)$j['customer_id'], 'customer', $j['job_no'], "Thank you. Payment of RM " . number_format((float)$j['inv_total'], 2) . " received for {$j['plate']}. Your service history is updated.")];
}],
['GET', 'invoices', function () {
    need('advisor', 'manager');
    return rows('SELECT i.inv_no,i.total,i.paid_method,i.paid_at,i.created_at,j.id AS job_id,j.job_no,c.name AS customer FROM invoices i JOIN jobs j ON j.id=i.job_id JOIN users c ON c.id=j.customer_id ORDER BY i.id DESC LIMIT 100');
}],

/* staff lookups */
['GET', 'staff/mechanics', function () { need('advisor', 'manager'); return rows("SELECT u.id,u.name,(SELECT COUNT(*) FROM jobs j WHERE j.mechanic_id=u.id AND j.status<>'completed') AS open FROM users u WHERE u.role='mechanic' AND u.active=1 ORDER BY u.name"); }],
['GET', 'customers', function () { need('advisor', 'manager'); return rows("SELECT id,name,phone FROM users WHERE role='customer' AND active=1 ORDER BY name"); }],

/* inventory */
['GET', 'parts', function () { need('advisor', 'mechanic', 'parts', 'manager'); return rows('SELECT p.id,p.code,p.name,p.price,p.qty,p.min_qty,p.supplier_id,s.name AS supplier FROM parts p LEFT JOIN suppliers s ON s.id=p.supplier_id ORDER BY p.name'); }],
['POST', 'parts', function () {
    need('parts', 'manager'); $b = body(); $code = str($b, 'code', 30);
    if (row('SELECT id FROM parts WHERE code=?', [$code])) fail('That part code already exists.', 409);
    $price = (float)($b['price'] ?? -1); if ($price < 0) fail('Enter a price.');
    q('INSERT INTO parts (code,name,price,qty,min_qty,supplier_id) VALUES (?,?,?,?,?,?)', [$code, str($b, 'name', 120), $price, intv($b, 'qty', 0, 100000), intv($b, 'min_qty', 0, 100000), !empty($b['supplier_id']) ? (int)$b['supplier_id'] : null]);
    $id = lastId(); if ((int)$b['qty'] > 0) q('INSERT INTO stock_moves (part_id,qty_change,reason,at) VALUES (?,?,?,?)', [$id, (int)$b['qty'], 'Opening stock', now()]);
    return ['id' => $id];
}],
['POST', 'parts/{id}/receive', function ($a) {
    need('parts', 'manager'); $b = body(); $n = intv($b, 'qty', 1, 100000);
    if (!q('UPDATE parts SET qty=qty+? WHERE id=?', [$n, $a['id']])->rowCount()) fail('Part not found.', 404);
    q('INSERT INTO stock_moves (part_id,qty_change,reason,at) VALUES (?,?,?,?)', [$a['id'], $n, 'Delivery ' . str($b, 'ref', 60, false), now()]);
    return ['qty' => (int)val('SELECT qty FROM parts WHERE id=?', [$a['id']])];
}],
['GET', 'stock-moves', function () { need('parts', 'manager'); return rows('SELECT m.qty_change,m.reason,m.at,p.name FROM stock_moves m JOIN parts p ON p.id=m.part_id ORDER BY m.id DESC LIMIT 60'); }],
['GET', 'suppliers', function () { need('parts', 'manager'); return rows('SELECT s.id,s.name,s.phone,s.lead_time,(SELECT COUNT(*) FROM parts p WHERE p.supplier_id=s.id) AS parts FROM suppliers s ORDER BY s.name'); }],
['POST', 'suppliers', function () { need('parts', 'manager'); $b = body(); q('INSERT INTO suppliers (name,phone,lead_time) VALUES (?,?,?)', [str($b, 'name', 100), str($b, 'phone', 30), str($b, 'lead_time', 40)]); return ['id' => lastId()]; }],

/* manager */
['GET', 'reports/summary', function () {
    need('manager', 'parts');
    $since = date('Y-m-d H:i:s', time() - 30 * 86400);
    $paid = rows('SELECT i.total,i.paid_at,i.job_id FROM invoices i WHERE i.paid_at IS NOT NULL AND i.paid_at>=?', [$since]);
    $rev = array_sum(array_map(fn($r) => (float)$r['total'], $paid));
    $turn = [];
    foreach ($paid as $p) { $t = val('SELECT MIN(at) FROM job_status_log WHERE job_id=?', [$p['job_id']]); if ($t) $turn[] = (strtotime($p['paid_at']) - strtotime($t)) / 3600; }
    $weeks = [];
    for ($w = 0; $w < 4; $w++) {
        $to = date('Y-m-d H:i:s', time() - $w * 7 * 86400); $from = date('Y-m-d H:i:s', time() - ($w + 1) * 7 * 86400);
        $weeks[] = ['label' => $w ? "$w week" . ($w > 1 ? 's' : '') . ' ago' : 'This week', 'value' => (float)val('SELECT COALESCE(SUM(total),0) FROM invoices WHERE paid_at>=? AND paid_at<?', [$from, $to])];
    }
    return [
        'completed' => count($paid), 'revenue' => round($rev, 2), 'avg_hours' => $turn ? round(array_sum($turn) / count($turn), 1) : null,
        'open' => (int)val("SELECT COUNT(*) FROM jobs WHERE status<>'completed'"),
        'weeks' => array_reverse($weeks),
        'workload' => rows('SELECT u.name AS label,COALESCE(SUM(w.hours),0) AS value FROM users u LEFT JOIN work_logs w ON w.user_id=u.id AND w.at>=? WHERE u.role=\'mechanic\' GROUP BY u.id,u.name ORDER BY u.name', [$since]),
        'usage' => rows('SELECT p.name AS label,SUM(pu.qty) AS value FROM parts_used pu JOIN parts p ON p.id=pu.part_id GROUP BY p.id,p.name ORDER BY value DESC LIMIT 8'),
        'stages' => rows("SELECT status AS label,COUNT(*) AS value FROM jobs WHERE status<>'completed' GROUP BY status"),
    ];
}],
['GET', 'users', function () { need('manager'); return rows("SELECT id,username,name,role,phone,email,active,approval FROM users WHERE role<>'customer' ORDER BY approval='pending' DESC,role,name"); }],
['POST', 'users', function () {
    need('manager'); $b = body(); $un = strtolower(str($b, 'username', 20));
    if (!preg_match('/^[a-z0-9._]{3,20}$/', $un)) fail('Username: 3–20 lowercase letters, numbers, dot or underscore.');
    $role = $b['role'] ?? ''; if (!in_array($role, ['advisor','mechanic','parts','manager'], true)) fail('Pick a role.');
    $pw = str($b, 'password', 200); if (mb_strlen($pw) < 8) fail('Password needs at least 8 characters.');
    if (row('SELECT id FROM users WHERE username=?', [$un])) fail('That username already exists.', 409);
    q('INSERT INTO users (username,name,role,channel,pass_hash,active,created_at) VALUES (?,?,?,?,?,1,?)', [$un, str($b, 'name', 100), $role, 'SMS', password_hash($pw, PASSWORD_DEFAULT), now()]);
    return ['id' => lastId()];
}],
['POST', 'users/{id}/approve', function ($a) { return decideStaff($a['id'], true); }],
['POST', 'users/{id}/decline', function ($a) { return decideStaff($a['id'], false); }],
['POST', 'users/{id}/toggle', function ($a) {
    $u = need('manager'); if ((int)$a['id'] === (int)$u['id']) fail('You cannot deactivate yourself.');
    if (!q('UPDATE users SET active=1-active WHERE id=?', [$a['id']])->rowCount()) fail('User not found.', 404); return ['ok' => true];
}],
['POST', 'services/prices', function () {
    need('manager'); $b = body();
    foreach (($b['prices'] ?? []) as $id => $p) { if (!is_numeric($p) || $p < 0 || $p > 100000) fail('Invalid price.'); q('UPDATE services SET price=? WHERE id=?', [round((float)$p, 2), (int)$id]); }
    return ['ok' => true];
}],
]; }
