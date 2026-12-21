<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kuala_Lumpur');

const STATUSES = ['booked','received','inspection','in repair','quality check','ready','completed'];
const STATUS_LABEL = ['booked'=>'Booked','received'=>'Received','inspection'=>'Inspection','in repair'=>'In repair','quality check'=>'Quality check','ready'=>'Ready for pickup','completed'=>'Completed'];

function cfg(): array { static $c; return $c ??= require __DIR__ . '/../config.php'; }

function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    $d = cfg()['db'];
    if ($d['driver'] === 'sqlite') {
        $pdo = new PDO('sqlite:' . $d['path']);
        $pdo->exec('PRAGMA foreign_keys=ON');
    } else {
        $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass']);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { $r = q($sql, $p)->fetch(); return $r ?: null; }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
function now(): string { return date('Y-m-d H:i:s'); }
function lastId(): int { return (int)db()->lastInsertId(); }

class HttpError extends Exception { public function __construct(string $m, public int $status = 400) { parent::__construct($m); } }
function fail(string $m, int $code = 400): never { throw new HttpError($m, $code); }
function out($data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function startSession(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_name('cwsts');
    session_start();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function body(): array {
    static $b;
    if ($b === null) { $raw = file_get_contents('php://input'); $b = $raw ? (json_decode($raw, true) ?: []) : []; }
    return $b;
}
function str(array $a, string $k, int $max = 300, bool $req = true): string {
    $v = trim((string)($a[$k] ?? ''));
    if ($req && $v === '') fail("Missing: $k");
    if (mb_strlen($v) > $max) fail("$k is too long");
    return $v;
}
function intv(array $a, string $k, int $min = 0, int $max = 10000000): int {
    if (!isset($a[$k]) || !is_numeric($a[$k])) fail("Missing: $k");
    $n = (int)$a[$k];
    if ($n < $min || $n > $max) fail("$k is out of range");
    return $n;
}

function me(): ?array {
    static $u = false;
    if ($u === false) $u = empty($_SESSION['uid']) ? null : row('SELECT id,username,name,role,phone,email,channel FROM users WHERE id=? AND active=1 AND approval=\'approved\'', [$_SESSION['uid']]);
    return $u;
}
function need(string ...$roles): array {
    $u = me();
    if (!$u) fail('Please sign in first.', 401);
    if ($roles && !in_array($u['role'], $roles, true)) fail('Your role cannot do this.', 403);
    return $u;
}

/** Store a message and return a short description of who got it (shown to the staff member who triggered it). */
function notify(?int $userId, string $audience, string $jobNo, string $msg): string {
    $ch = 'System';
    $who = $audience === 'parts' ? 'parts manager' : ($audience === 'staff' ? 'staff' : 'customer');
    if ($userId) {
        $u = row('SELECT name,channel FROM users WHERE id=?', [$userId]);
        if ($u) { $ch = $u['channel']; $who = $u['name']; }
    }
    q('INSERT INTO notifications (user_id,audience,channel,job_no,message,at) VALUES (?,?,?,?,?,?)', [$userId, $audience, $ch, $jobNo, mb_substr($msg, 0, 300), now()]);
    return "$ch to $who: $msg";
}
