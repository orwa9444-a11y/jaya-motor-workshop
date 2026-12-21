<?php
declare(strict_types=1);
/**
 * Creates the database tables and loads the sample workshop data.
 *   Command line:  php database/install.php          (first install)
 *                  php database/install.php --reset  (wipe everything and start again)
 *   Browser:       http://localhost/car-workshop/database/install.php  (only works while there are no users yet)
 */
require __DIR__ . '/../api/lib.php';
$cli = PHP_SAPI === 'cli';
$reset = $cli && in_array('--reset', $argv ?? [], true);
if (!$cli) header('Content-Type: text/plain; charset=utf-8');

$c = cfg()['db']; $sqlite = $c['driver'] === 'sqlite';
if (!$sqlite) {
    $root = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $root->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} elseif ($reset && is_file($c['path'])) unlink($c['path']);

$pdo = db();
$tables = ['notifications','invoice_lines','invoices','stock_moves','parts_used','work_logs','estimate_lines','job_status_log','jobs','bookings','parts','suppliers','services','vehicles','users'];
if ($reset) {
    if (!$sqlite) $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($tables as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
    if (!$sqlite) $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}
$exists = (bool)($sqlite ? val("SELECT name FROM sqlite_master WHERE type='table' AND name='users'") : val("SHOW TABLES LIKE 'users'"));
if ($exists && (int)val('SELECT COUNT(*) FROM users') > 0) { echo "Already installed. Use the command line with --reset to start again.\n"; exit(0); }

if (!$exists) {
    $sql = file_get_contents(__DIR__ . '/schema.sql');
    if ($sqlite) $sql = str_replace(['INT NOT NULL AUTO_INCREMENT PRIMARY KEY', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'], ['INTEGER PRIMARY KEY AUTOINCREMENT', ''], $sql);
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) $pdo->exec($stmt);
}

/* ---------- sample data (clearly fictional) ---------- */
$H = 3600; $D = 86400; $t0 = time();
$ts = fn(float $secsAgo) => date('Y-m-d H:i:s', (int)($t0 - $secsAgo));
$hashDemo = password_hash('demo1234', PASSWORD_DEFAULT);
$pdo->beginTransaction();

$U = [ // username, name, role, phone, email, channel
  ['aiman','Aiman Hakimi','customer','012-555 0184','aiman.h@example.com','WhatsApp'],
  ['mei','Tan Mei Ling','customer','016-555 2730','meiling.tan@example.com','Email'],
  ['ravi','Ravi Shankar','customer','019-555 4417','ravi.s@example.com','SMS'],
  ['nurul','Nurul Izzah','customer','013-555 9021','nurul.i@example.com','WhatsApp'],
  ['jason','Jason Lim','customer','017-555 6602','jason.lim@example.com','WhatsApp'],
  ['farah','Farah Aziz','advisor',null,null,'SMS'],
  ['hafiz','Hafiz Rahman','mechanic',null,null,'SMS'],['kumar','Kumar Selvam','mechanic',null,null,'SMS'],['daniel','Daniel Wong','mechanic',null,null,'SMS'],
  ['siti','Siti Aminah','parts',null,null,'SMS'],['zul','Zulkifli Hisham','manager',null,null,'SMS'],
  ['ali','Ali Hassan','mechanic',null,'ali.hassan@example.com','SMS'],
];
$uid = [];
foreach ($U as [$un,$nm,$role,$ph,$em,$ch]) { q('INSERT INTO users (username,name,role,phone,email,channel,pass_hash,active,approval,created_at) VALUES (?,?,?,?,?,?,?,1,?,?)', [$un,$nm,$role,$ph,$em,$ch,$hashDemo,$un==='ali'?'pending':'approved',$ts($un==='ali'?2*$H:90*$D)]); $uid[$un] = lastId(); }

$V = [['aiman','JHB 4521','Perodua','Myvi 1.5 AV',2019,68210],['aiman','JTR 882','Proton','Saga 1.3',2016,121400],['mei','WXY 8832','Honda','City 1.5 V',2021,41050],
      ['ravi','BKL 3305','Toyota','Vios 1.5 G',2018,95330],['nurul','VDH 1209','Perodua','Axia 1.0 SE',2022,22480],['jason','PKN 7781','Honda','Civic 1.5 TC',2020,58900]];
$vid = [];
foreach ($V as $i => [$o,$pl,$mk,$md,$yr,$km]) { q('INSERT INTO vehicles (owner_id,plate,make,model,year,km) VALUES (?,?,?,?,?,?)', [$uid[$o],$pl,$mk,$md,$yr,$km]); $vid[$i+1] = lastId(); }

$S = [['Minor service (oil + filter, 20-point check)','oil',180,1],['Major service (plugs, filters, fluids)','engine',420,1],['Brake pad replacement (labour, per axle)','brake',80,1],
      ['Aircond service and gas top-up','snow',150,1],['Wheel alignment and balancing','wheel',60,1],['Diagnosis and road test','search',50,1],['General labour (per hour)','wrench',60,0]];
$sid = [];
foreach ($S as $i => [$n,$ic,$p,$b]) { q('INSERT INTO services (name,icon,price,bookable) VALUES (?,?,?,?)', [$n,$ic,$p,$b]); $sid[$i+1] = lastId(); }

$SP = [['Parit Raja Auto Parts','07-555 3381','Next day'],['JB Lubricants Sdn Bhd','07-555 8842','2–3 days'],['Batu Pahat Battery Centre','07-555 1190','Same day']];
$spid = [];
foreach ($SP as $i => $s) { q('INSERT INTO suppliers (name,phone,lead_time) VALUES (?,?,?)', $s); $spid[$i+1] = lastId(); }

$P = [['OIL-5W30-4L','Engine oil 5W-30 fully synthetic, 4 L',135,18,10,2],['OF-PER-01','Oil filter, Perodua / Toyota',18,24,15,1],['OF-HON-02','Oil filter, Honda',25,6,8,1],
      ['BP-MYV-F','Front brake pads, Myvi',95,4,4,1],['AF-GEN-11','Engine air filter',38,12,6,1],['CF-GEN-07','Cabin air filter',30,9,6,1],['SP-NGK-IR','Spark plug, NGK iridium',22,40,16,1],
      ['CLT-1L','Coolant, long life, 1 L',28,14,8,2],['WB-22','Wiper blade 22"',32,2,5,1],['BAT-NS60','Battery NS60 maintenance-free',260,5,3,3],['ATF-1L','Automatic transmission fluid, 1 L',42,11,8,2],['BF-DOT4','Brake fluid DOT 4, 500 ml',24,7,6,2]];
$pid = [];
foreach ($P as $i => [$cd,$n,$pr,$q,$mn,$sp]) { q('INSERT INTO parts (code,name,price,qty,min_qty,supplier_id) VALUES (?,?,?,?,?,?)', [$cd,$n,$pr,$q,$mn,$spid[$sp]]); $pid[$i+1] = lastId(); }

/* jobs: id fixed so the demo job numbers (JC-0147...) look natural */
$svcRow = fn(int $k) => ['svc', $sid[$k], $S[$k-1][0], 1, $S[$k-1][2]];
$partRow = fn(int $k, int $qty = 1) => ['part', $pid[$k], $P[$k-1][1], $qty, $P[$k-1][2]];
function addJob(int $id, int $veh, string $cust, ?string $mech, string $status, string $est, int $km, string $problems, array $lines, array $log, array $work, array $used): void {
    global $vid, $uid, $ts;
    q('INSERT INTO jobs (id,job_no,vehicle_id,customer_id,mechanic_id,status,km,problems,est_state,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
      [$id, 'JC-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $vid[$veh], $uid[$cust], $mech ? $uid[$mech] : null, $status, $km, $problems, $est, $ts($log[0][1] * 3600)]);
    foreach ($lines as [$k,$r,$d,$qy,$u]) q('INSERT INTO estimate_lines (job_id,kind,ref_id,description,qty,unit_price) VALUES (?,?,?,?,?,?)', [$id,$k,$r,$d,$qy,$u]);
    foreach ($log as [$s,$h,$by]) q('INSERT INTO job_status_log (job_id,status,by_user,at) VALUES (?,?,?,?)', [$id,$s,$uid[$by],$ts($h * 3600)]);
    foreach ($work as [$h,$by,$d,$hrs]) q('INSERT INTO work_logs (job_id,user_id,description,hours,at) VALUES (?,?,?,?,?)', [$id,$uid[$by],$d,$hrs,$ts($h * 3600)]);
    foreach ($used as [$h,$p,$qy]) { global $pid; q('INSERT INTO parts_used (job_id,part_id,qty,at) VALUES (?,?,?,?)', [$id,$pid[$p],$qy,$ts($h * 3600)]); }
}
addJob(147, 1, 'aiman', 'hafiz', 'in repair', 'approved', 68210, 'Squealing noise when braking, worse in the morning. Due for minor service.',
  [$svcRow(1), $svcRow(3), $partRow(1), $partRow(2), $partRow(4)], [['received',4.5,'farah'],['inspection',3.2,'hafiz'],['in repair',2,'hafiz']],
  [[3,'hafiz','Inspected brakes: front pads at 2 mm, discs OK',0.5],[1.5,'hafiz','Drained oil, replaced oil filter',0.75]], [[1.5,1,1],[1.5,2,1]]);
addJob(148, 3, 'mei', 'kumar', 'inspection', 'sent', 41050, 'Aircond not cold at idle. Tyre pressure warning light came on twice.',
  [$svcRow(4), $svcRow(6), $partRow(6)], [['received',3,'farah'],['inspection',2.4,'kumar']], [], []);
addJob(149, 4, 'ravi', 'daniel', 'quality check', 'approved', 95330, 'Major service at 95,000 km. Car pulls slightly to the left.',
  [$svcRow(2), $svcRow(5), $partRow(1), $partRow(2), $partRow(7, 4), $partRow(5)], [['received',7.5,'farah'],['inspection',7,'daniel'],['in repair',6.5,'daniel'],['quality check',1,'daniel']],
  [[6,'daniel','Major service done, plugs and filters replaced',2],[3,'daniel','Alignment and balancing, road test',1]], [[6,1,1],[6,2,1],[6,7,4],[6,5,1]]);
addJob(150, 5, 'nurul', null, 'received', 'draft', 22480, 'Clicking sound from front left wheel when turning.', [], [['received',0.6,'farah']], [], []);
addJob(146, 2, 'aiman', 'kumar', 'ready', 'approved', 121400, 'Battery flat in the morning, slow cranking.', [$svcRow(6), $partRow(10)],
  [['received',27,'farah'],['inspection',26,'kumar'],['in repair',24,'kumar'],['quality check',22,'kumar'],['ready',21,'kumar']],
  [[22,'kumar','Battery tested at 9.8 V under load, alternator OK. Battery replaced.',0.75]], [[22,10,1]]);
/* its invoice, waiting for payment */
q('INSERT INTO invoices (inv_no,job_id,total,created_at) VALUES (?,?,?,?)', ['INV-2299', 146, 310, $ts(21*$H)]); $iv = lastId();
foreach ([['svc','Diagnosis and road test',1,50],['part','Battery NS60 maintenance-free',1,260]] as [$k,$d,$qy,$u]) q('INSERT INTO invoice_lines (invoice_id,kind,description,qty,unit_price) VALUES (?,?,?,?,?)', [$iv,$k,$d,$qy,$u]);

/* completed history, spread over the last 100 days */
$hist = [[1,'aiman','hafiz',98,1,[1,2]],[3,'mei','kumar',120,1,[1,3]],[4,'ravi','daniel',150,5,[]],[6,'jason','hafiz',55,2,[1,2,5,6]],[1,'aiman','daniel',19,4,[6]],[5,'nurul','kumar',40,1,[1,2]],
         [2,'aiman','hafiz',33,3,[12]],[3,'mei','daniel',26,6,[9]],[6,'jason','kumar',12,4,[6]],[4,'ravi','hafiz',9,1,[1,2]],[5,'nurul','daniel',8,5,[]],[2,'aiman','kumar',5,1,[1,2,8]],[1,'aiman','hafiz',3,6,[9]]];
$hrsList = [1,2.5,1,3,1.5,1,1,0.5,1.5,1,1,1.2,0.5];
$invN = 2300;
foreach ($hist as $i => [$veh,$cust,$mech,$ago,$svc,$ps]) {
    $id = 100 + $i * 3; $when = $ago * 24;
    $lines = [$svcRow($svc)]; foreach ($ps as $p) $lines[] = $partRow($p);
    addJob($id, $veh, $cust, $mech, 'completed', 'approved', 0, $S[$svc-1][0], $lines,
        [['received', $when + 5, 'farah'],['inspection', $when + 4, $mech],['in repair', $when + 3, $mech],['quality check', $when + 1, $mech],['ready', $when + 0.5, $mech],['completed', $when, 'farah']],
        [[$when + 2, $mech, $S[$svc-1][0], $hrsList[$i]]], array_map(fn($p) => [$when + 2, $p, 1], $ps));
    $tot = 0; foreach ($lines as $l) $tot += $l[3] * $l[4];
    q('INSERT INTO invoices (inv_no,job_id,total,paid_method,paid_at,created_at) VALUES (?,?,?,?,?,?)', ['INV-' . (++$invN), $id, $tot, ['Cash','Card','DuitNow QR'][$i % 3], $ts($when * $H), $ts(($when + 0.5) * $H)]);
    $iv = lastId(); foreach ($lines as [$k,$r,$d,$qy,$u]) q('INSERT INTO invoice_lines (invoice_id,kind,description,qty,unit_price) VALUES (?,?,?,?,?)', [$iv,$k,$d,$qy,$u]);
}

/* bookings */
$today = date('Y-m-d'); $tom = date('Y-m-d', $t0 + $D); $wk = date('Y-m-d', $t0 + 6 * $D);
$bn = 151;
foreach ([['jason',6,2,$today,'15:00','Please check the rear wiper too.','pending'],['mei',3,5,$tom,'10:00','','accepted'],['ravi',4,4,$wk,'09:00','Can wait in the lounge.','pending']] as [$c,$v,$s,$d,$t,$n,$st])
    q('INSERT INTO bookings (customer_id,vehicle_id,service_id,job_no,book_date,book_time,note,status,created_at) VALUES (?,?,?,?,?,?,?,?,?)', [$uid[$c],$vid[$v],$sid[$s],'JC-'.str_pad((string)$bn++,4,'0',STR_PAD_LEFT),$d,$t,$n,$st,$ts(5*$H)]);

q("INSERT INTO notifications (user_id,audience,channel,job_no,message,at) VALUES (NULL,'staff','System','','New staff sign-up: Ali Hassan (mechanic) is waiting for your approval. Open Staff to approve or decline.',?)", [$ts(2*$H)]);

/* stock history and a few messages */
foreach ([[1,12,'Delivery from JB Lubricants',50*$H],[1,-1,'JC-0149',6*$H],[7,-4,'JC-0149',6*$H],[1,-1,'JC-0147',1.5*$H]] as [$p,$q,$why,$ago]) q('INSERT INTO stock_moves (part_id,qty_change,reason,at) VALUES (?,?,?,?)', [$pid[$p],$q,$why,$ts($ago)]);
foreach ([['aiman','WhatsApp','JC-0147','Your Perodua Myvi (JHB 4521) is now In repair. Mechanic: Hafiz.',2*$H],['aiman','WhatsApp','JC-0146','Your Proton Saga (JTR 882) is now Ready for pickup. Total RM 310.00.',21*$H],['mei','Email','JC-0148','An estimate of RM 230.00 for WXY 8832 is waiting for your approval.',2.3*$H]] as [$u,$ch,$j,$m,$ago])
    q("INSERT INTO notifications (user_id,audience,channel,job_no,message,at) VALUES (?,?,?,?,?,?)", [$uid[$u],'customer',$ch,$j,$m,$ts($ago)]);
q("INSERT INTO notifications (user_id,audience,channel,job_no,message,at) VALUES (NULL,'parts','System','','Low stock: Wiper blade 22\" (2 left, reorder level 5).',?)", [$ts(30*$H)]);
$pdo->commit();

echo "Installed. Sample accounts (password demo1234): aiman, farah, hafiz, siti, zul\n";
