<?php
/** End-to-end API test. Start the server first:  php -S 127.0.0.1:8080  (in the project folder)
 *  Then:  php tests/api_test.php   — it works on a freshly installed database. */
$base = $argv[1] ?? 'http://127.0.0.1:8080/api/index.php/';
$fails = 0; $n = 0;
class Client {
    public $jar, $csrf = '';
    function __construct(public string $base) { $this->jar = tempnam(sys_get_temp_dir(), 'cj'); $this->call('GET', 'auth/me'); }
    function call(string $m, string $p, array $b = null) {
        $ch = curl_init($this->base . $p);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_CUSTOMREQUEST => $m, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $this->csrf]]);
        if ($b !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($b));
        $r = json_decode(curl_exec($ch), true); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (isset($r['csrf'])) $this->csrf = $r['csrf'];
        return [$code, $r];
    }
    function login($u) { return $this->call('POST', 'auth/login', ['username' => $u, 'password' => 'demo1234']); }
}
function t(string $name, bool $ok, $info = '') { global $fails, $n; $n++; if (!$ok) { $fails++; echo "FAIL  $name  " . (is_scalar($info) ? $info : json_encode($info)) . "\n"; } else echo "ok    $name\n"; }

$anon = new Client($base);
[$c] = $anon->call('GET', 'jobs'); t('jobs need login', $c === 401);
[$c, $r] = $anon->call('GET', 'public/track?no=JC-0147&plate=jhb4521'); t('public track works', $c === 200 && $r['status'] === 'in repair' && !isset($r['customer']), $r);
[$c] = $anon->call('GET', 'public/track?no=JC-0147&plate=WRONG1'); t('track needs matching plate', $c === 404);
[$c, $r] = $anon->call('POST', 'auth/login', ['username' => 'aiman', 'password' => 'nope']); t('wrong password rejected', $c === 401);
$bad = new Client($base); $bad->csrf = 'x'; [$c] = $bad->call('POST', 'auth/login', ['username' => 'aiman', 'password' => 'demo1234']); t('csrf enforced', $c === 419);

$cust = new Client($base); [$c, $r] = $cust->login('aiman'); t('customer login', $c === 200 && $r['user']['role'] === 'customer');
[$c, $r] = $cust->call('GET', 'jobs'); t('customer sees only own jobs', $c === 200 && count($r) > 0 && count(array_unique(array_column($r, 'customer_id'))) === 1);
[$c] = $cust->call('GET', 'users'); t('customer blocked from users', $c === 403);
[$c] = $cust->call('GET', 'jobs/148'); t('customer cannot open others job', $c === 403);
[$c, $r] = $cust->call('GET', 'vehicles'); $veh = $r[0]['id'];
$day = date('Y-m-d', strtotime('+3 day'));
[$c, $r] = $cust->call('GET', "slots?date=$day"); t('slots listed', $c === 200 && count($r['slots']) === 8);
for ($i = 0; $i < 3; $i++) { [$c, $r] = $cust->call('POST', 'bookings', ['vehicle_id' => $veh, 'service_id' => 1, 'date' => $day, 'time' => '11:00', 'note' => "t$i"]); }
t('3 bookings fill a slot', $c === 200, $r);
[$c, $r] = $cust->call('POST', 'bookings', ['vehicle_id' => $veh, 'service_id' => 1, 'date' => $day, 'time' => '11:00']); t('4th booking refused (3 bays)', $c === 409, $r);
[$c, $r] = $cust->call('POST', 'bookings', ['vehicle_id' => 5, 'service_id' => 1, 'date' => $day, 'time' => '12:00']); t('cannot book someone elses car', $c === 403, $r);
[$c, $r] = $cust->call('POST', 'vehicles', ['plate' => 'jhb 4521', 'make' => 'x', 'model' => 'y', 'year' => 2020]); t('duplicate plate refused', $c === 409, $r);
[$c, $r] = $cust->call('POST', 'vehicles', ['plate' => 'abc 1234', 'make' => 'Proton', 'model' => 'X50', 'year' => 2023]); t('add car', $c === 200, $r);

$adv = new Client($base); $adv->login('farah');
[$c, $r] = $adv->call('GET', 'bookings'); $bk = null; foreach ($r as $b) if ($b['note'] === 't0') $bk = $b;
[$c, $r] = $adv->call('POST', "bookings/{$bk['id']}/arrive", ['problems' => 'x', 'km' => 1]); t('pending booking cannot arrive before it is accepted', $c === 404, $r);
[$c, $r] = $adv->call('POST', "bookings/{$bk['id']}/accept"); t('advisor accepts the request', $c === 200, $r);
[$c, $m] = $cust->call('GET', 'notifications'); t('customer is told it was accepted', count(array_filter($m, fn($x) => str_contains($x['message'], 'was accepted') && $x['job_no'] === $bk['job_no'])) === 1, $m[0] ?? '');
[$c, $r] = $adv->call('POST', "bookings/{$bk['id']}/accept"); t('cannot answer a request twice', $c === 404);
[$c, $r] = $adv->call('POST', "bookings/{$bk['id']}/arrive", ['problems' => 'Service due', 'km' => 70000, 'mechanic_id' => 7]); t('booking becomes job card', $c === 200 && str_starts_with($r['job_no'], 'JC-'), $r);
t('job card keeps the number given at booking', $r['job_no'] === $bk['job_no'] && $bk['job_no'] !== '', [$r['job_no'], $bk['job_no']]);
[$c, $m] = $cust->call('GET', 'notifications'); $hit = array_filter($m, fn($x) => $x['job_no'] === $bk['job_no'] && str_contains($x['message'], 'Booking request received') && str_contains($x['message'], $bk['job_no']));
t('booking message carries the job card number', count($hit) === 1, $m[count($m) - 1] ?? '');
$jid = $r['id'];
$mech = new Client($base); $mech->login('hafiz'); [$c, $m] = $mech->call('GET', 'notifications'); t('mechanic is told about the new job', count(array_filter($m, fn($x) => str_contains($x['message'], 'assigned to you'))) >= 1, $m);
// reject, propose, respond
[$c, $all] = $adv->call('GET', 'bookings'); $other = array_values(array_filter($all, fn($b) => $b['note'] === 't1'))[0]; $third = array_values(array_filter($all, fn($b) => $b['note'] === 't2'))[0];
[$c, $r] = $adv->call('POST', "bookings/{$other['id']}/reject", []); t('reject needs a reason', $c === 400, $r);
[$c, $r] = $adv->call('POST', "bookings/{$other['id']}/reject", ['reason' => 'Workshop closed that morning']); t('advisor rejects with reason', $c === 200, $r);
[$c, $m] = $cust->call('GET', 'notifications'); t('customer sees the reason', count(array_filter($m, fn($x) => str_contains($x['message'], 'Workshop closed that morning'))) === 1);
[$c, $r] = $adv->call('POST', "bookings/{$third['id']}/propose", ['date' => '2020-01-01', 'time' => '11:00']); t('cannot suggest a time in the past', $c === 409, $r);
[$c, $r] = $adv->call('POST', "bookings/{$third['id']}/propose", ['date' => $day, 'time' => '15:00']); t('advisor suggests a new time', $c === 200, $r);
[$c, $r] = $cust->call('POST', "bookings/{$third['id']}/respond", ['decision' => 'accept']); t('customer accepts the new time', $c === 200 && $r['state'] === 'accepted', $r);
[$c, $all] = $cust->call('GET', 'bookings'); $moved = array_values(array_filter($all, fn($b) => $b['id'] == $third['id']))[0]; t('booking moved to the new time', $moved['book_time'] === '15:00' && $moved['status'] === 'accepted', $moved);
[$c, $m] = $adv->call('GET', 'notifications'); t('staff are told what the customer chose', count(array_filter($m, fn($x) => str_contains($x['message'], 'accepted the new time'))) >= 1);
// staff sign-up
$new = new Client($base); [$c, $r] = $new->call('POST', 'auth/register', ['name' => 'Test Mechanic', 'username' => 'testmech', 'password' => 'password1', 'email' => 'tm@example.com', 'role' => 'mechanic', 'channel' => 'SMS']);
t('staff sign-up waits for approval', $c === 200 && !empty($r['pending']), $r);
[$c, $r] = $new->call('POST', 'auth/login', ['username' => 'testmech', 'password' => 'password1']); t('pending staff cannot sign in', $c === 403, $r);
[$c, $r] = $new->call('POST', 'auth/register', ['name' => 'Bad', 'username' => 'badboss', 'password' => 'password1', 'email' => 'b@example.com', 'role' => 'manager']); t('cannot sign up as manager', $c === 400, $r);
$mgr = new Client($base); $mgr->login('zul'); [$c, $r] = $mgr->call('GET', 'users'); $tm = array_values(array_filter($r, fn($x) => $x['username'] === 'testmech'))[0];
t('manager sees the pending sign-up', $tm['approval'] === 'pending');
[$c, $r] = $adv->call('POST', "users/{$tm['id']}/approve"); t('advisor cannot approve staff', $c === 403);
[$c, $r] = $mgr->call('POST', "users/{$tm['id']}/approve"); t('manager approves staff', $c === 200, $r);
[$c, $r] = $new->call('POST', 'auth/login', ['username' => 'testmech', 'password' => 'password1']); t('approved staff can sign in', $c === 200 && $r['user']['role'] === 'mechanic', $r);
[$c, $m] = $new->call('GET', 'notifications'); t('approved staff got a welcome message', count(array_filter($m, fn($x) => str_contains($x['message'], 'approved your account'))) === 1, $m);
[$c, $r] = $adv->call('POST', "bookings/{$bk['id']}/arrive", ['problems' => 'x', 'km' => 1]); t('booking cannot arrive twice', $c === 404);
[$c, $r] = $adv->call('POST', "jobs/$jid/estimate/line", ['kind' => 'part', 'ref_id' => 1, 'qty' => 1]); t('add estimate part', $c === 200, $r);
[$c, $r] = $adv->call('POST', "jobs/$jid/estimate/send"); t('estimate sent', $c === 200 && str_contains($r['sent'], 'RM 315.00'), $r);

$mech = new Client($base); $mech->login('hafiz');
[$c, $r] = $mech->call('GET', 'jobs'); t('mechanic sees only assigned', $c === 200 && count(array_filter($r, fn($j) => $j['mechanic'] !== 'Hafiz Rahman')) === 0);
$st = fn($s) => $mech->call('POST', "jobs/$jid/status", ['status' => $s]);
[$c] = $st('inspection'); t('received -> inspection', $c === 200);
[$c, $r] = $st('in repair'); t('repair blocked before approval', $c === 409, $r);
[$c, $r] = $cust->call('POST', "jobs/$jid/estimate/decision", ['decision' => 'approve']); t('customer approves', $c === 200, $r);
[$c] = $st('in repair'); t('inspection -> in repair', $c === 200);
[$c, $r] = $mech->call('POST', "jobs/$jid/parts", ['part_id' => 1, 'qty' => 99]); t('cannot use more than stock', $c === 409, $r);
[$c, $r] = $mech->call('POST', "jobs/$jid/parts", ['part_id' => 9, 'qty' => 1]); t('using part drops stock + low-stock alert', $c === 200 && str_contains((string)$r['sent'], 'Low stock'), $r);
[$c] = $mech->call('POST', "jobs/$jid/work", ['description' => 'Replaced wiper', 'hours' => 0.5]); t('log work', $c === 200);
[$c] = $mech->call('POST', "jobs/148/work", ['description' => 'x', 'hours' => 1]); t('mechanic cannot log on others job', $c === 403);
[$c] = $st('quality check'); [$c, $r] = $st('ready'); t('job reaches ready', $c === 200 && str_contains($r['sent'], 'Ready for pickup'), $r);
[$c, $r] = $adv->call('GET', "jobs/$jid"); t('invoice auto-built from labour + parts', (float)$r['invoice']['total'] === 212.0, $r['invoice'] ?? null);
t('invoice has parts used (wiper blade)', count(array_filter($r['invoice']['lines'], fn($l) => $l['kind'] === 'part')) === 1);
[$c, $r] = $adv->call('POST', "jobs/$jid/pay", ['method' => 'Card']); t('payment completes job', $c === 200, $r);
[$c, $r] = $adv->call('POST', "jobs/$jid/pay", ['method' => 'Card']); t('cannot pay twice', $c === 400);

$prt = new Client($base); $prt->login('siti');
[$c, $r] = $prt->call('GET', 'parts'); $w = array_values(array_filter($r, fn($p) => $p['code'] === 'WB-22'))[0]; t('stock was deducted', $w['qty'] === 1, $w);
[$c, $r] = $prt->call('POST', "parts/{$w['id']}/receive", ['qty' => 10, 'ref' => 'DO-1']); t('delivery adds stock', $r['qty'] === 11, $r);
[$c] = $prt->call('GET', 'reports/summary'); t('parts manager sees usage report', $c === 200);
[$c] = $prt->call('GET', 'jobs'); t('parts manager has no job access', $c === 403);

$mgr = new Client($base); $mgr->login('zul');
[$c, $r] = $mgr->call('GET', 'reports/summary'); t('manager report', $c === 200 && $r['completed'] > 5 && $r['revenue'] > 1000 && count($r['weeks']) === 4, $r['revenue'] ?? '');
[$c, $r] = $mgr->call('POST', 'users', ['name' => 'New Mech', 'username' => 'newmech', 'role' => 'mechanic', 'password' => 'abcd1234']); t('manager adds staff', $c === 200, $r);
$nm = new Client($base); [$c] = $nm->call('POST', 'auth/login', ['username' => 'newmech', 'password' => 'abcd1234']); t('new staff can sign in', $c === 200);
[$c, $r] = $mgr->call('POST', 'users/' . $r['id'] . '/toggle'); t('deactivate staff', $c === 200);
[$c] = $nm->call('GET', 'jobs'); t('deactivated session is cut off', $c === 401);
[$c, $r] = $mgr->call('POST', 'auth/register', ['name' => 'x', 'username' => 'ab', 'password' => 'abcd1234', 'email' => 'a@b.co', 'phone' => '1']); t('bad register refused', $c === 400);
[$c, $r] = $anon->call('POST', 'auth/register', ['name' => 'Test User', 'username' => 'tester1', 'password' => 'abcd1234', 'email' => 'a@b.co', 'phone' => '012-555 1111', 'channel' => 'Email']); t('customer registers', $c === 200 && $r['user']['role'] === 'customer', $r);
echo "\n$n checks, $fails failed\n"; exit($fails ? 1 : 0);
