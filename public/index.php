<?php
declare(strict_types=1);
session_start();
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
date_default_timezone_set('Asia/Kolkata');

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function field(array $source, string $key): string {
    return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
}
function finish(string $tone, string $title, string $detail): never {
    $_SESSION['flash'] = compact('tone', 'title', 'detail');
    header('Location: /', true, 303);
    exit;
}

$root = dirname(__DIR__);
$folder = $root . '/storage';
if (!is_dir($folder) && !mkdir($folder, 0700) && !is_dir($folder)) {
    throw new RuntimeException('Cannot create data directory.');
}
$db = new PDO('sqlite:' . $folder . '/garba.sqlite', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec('PRAGMA busy_timeout = 5000');
$db->exec(file_get_contents($root . '/schema.sql'));
$db->exec("INSERT OR IGNORE INTO passes (code, guest, tier, checked_at) VALUES
 ('GARBA-001', 'Aarav Shah', 'General', NULL),
 ('GARBA-002', 'Mira Desai', 'VIP', '2026-10-18 14:46:00'),
 ('GARBA-003', 'Riya Mehta', 'General', NULL),
 ('GARBA-004', 'Dev Joshi', 'Crew', '2026-10-18 14:19:00'),
 ('GARBA-005', 'Isha Shah', 'VIP', NULL),
 ('GARBA-006', 'Neel Trivedi', 'General', NULL)");
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, field($_POST, 'csrf'))) {
        http_response_code(403);
        exit('This form expired. Reload the page and try again.');
    }
    $action = field($_POST, 'action');
    if ($action === 'check') {
        $code = strtoupper(field($_POST, 'code'));
        if (!preg_match('/\AGARBA-[A-F0-9]{3,8}\z/', $code)) {
            finish('error', 'Check the pass code', 'Enter a code such as GARBA-001.');
        }
        // This single conditional UPDATE admits each pass at most once.
        $update = $db->prepare("UPDATE passes SET checked_at = CURRENT_TIMESTAMP
                                WHERE code = ? AND checked_at IS NULL");
        $update->execute([$code]);
        $accepted = $update->rowCount() === 1;
        $find = $db->prepare('SELECT guest, tier, checked_at FROM passes WHERE code = ?');
        $find->execute([$code]);
        $pass = $find->fetch();
        if ($accepted) {
            finish('success', 'Guest checked in', $pass['guest'] . ' · ' . $pass['tier'] . ' · ' . $code);
        }
        if ($pass) {
            finish('warning', 'Pass already used', $pass['guest'] . ' has already checked in. No new entry recorded.');
        }
        finish('error', 'Pass not found', 'No pass matches ' . $code . '. Check the code and try again.');
    }
    if ($action === 'create') {
        $guest = field($_POST, 'guest');
        $tier = field($_POST, 'tier');
        if (!preg_match('/\A.{1,60}\z/us', $guest) || preg_match('/[\x00-\x1F\x7F]/', $guest) ||
            !in_array($tier, ['General', 'VIP', 'Crew'], true)) {
            finish('error', 'Check the guest details', 'Enter a name up to 60 characters and select a pass type.');
        }
        $insert = $db->prepare('INSERT OR IGNORE INTO passes (code, guest, tier) VALUES (?, ?, ?)');
        for ($i = 0; $i < 5; $i++) {
            $code = 'GARBA-' . strtoupper(bin2hex(random_bytes(4)));
            $insert->execute([$code, $guest, $tier]);
            if ($insert->rowCount() === 1) {
                finish('success', 'Pass created', $guest . ' · ' . $tier . ' · ' . $code);
            }
        }
        finish('error', 'Pass not created', 'Couldn’t find an unused code. Please try again.');
    }
    http_response_code(400);
    exit('Unknown action.');
}
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$summary = $db->query('SELECT COUNT(*) AS total, COUNT(checked_at) AS admitted FROM passes')->fetch();
$query = substr(field($_GET, 'q'), 0, 100);
$status = field($_GET, 'status');
if (!in_array($status, ['waiting', 'admitted'], true)) $status = '';
$where = []; $parameters = [];
if ($status !== '') $where[] = $status === 'waiting' ? 'checked_at IS NULL' : 'checked_at IS NOT NULL';
if ($query !== '') {
    $where[] = '(instr(lower(guest), lower(?)) > 0 OR instr(lower(code), lower(?)) > 0)';
    $parameters = [$query, $query];
}
$stmt = $db->prepare('SELECT code, guest, tier, checked_at FROM passes' .
    ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC');
$stmt->execute($parameters);
$passes = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="theme-color" content="#151123">
  <title>Garba Pass Check-In</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="wrap">
  <header class="mast">
    <div class="brand"><span class="logo" aria-hidden="true">✷</span><span>GARBA <strong>PASS</strong></span></div>
    <span class="demo">LOCAL DEMO</span>
  </header>
  <main>
    <section class="hero" aria-labelledby="title">
      <div class="hero-copy">
        <p class="eyebrow"><span></span> NAVRATRI · GATE DESK</p>
        <h1 id="title">Garba Pass<br><em>Check-In.</em></h1>
        <p>Issue passes, check in guests and catch duplicate entries at the gate.</p>
      </div>
      <svg aria-hidden="true" class="art" viewBox="0 0 320 320" fill="none">
        <defs>
          <linearGradient id="festival" x1="65" y1="21" x2="253" y2="289" gradientUnits="userSpaceOnUse"><stop stop-color="#ffd080"/><stop offset="1" stop-color="#f182bf"/></linearGradient>
          <path id="petal" d="M160 31 Q199 75 160 118 Q121 75 160 31Z"/>
          <path id="tick" d="M160 8V17 M160 300V312"/>
        </defs>
        <g stroke="url(#festival)" stroke-width="1.2">
          <circle cx="160" cy="160" r="144" opacity=".55"/><circle cx="160" cy="160" r="130" stroke-dasharray="2 8"/><circle cx="160" cy="160" r="71" opacity=".5"/>
          <use href="#petal"/><use href="#petal" transform="rotate(45 160 160)"/><use href="#petal" transform="rotate(90 160 160)"/><use href="#petal" transform="rotate(135 160 160)"/><use href="#petal" transform="rotate(180 160 160)"/><use href="#petal" transform="rotate(225 160 160)"/><use href="#petal" transform="rotate(270 160 160)"/><use href="#petal" transform="rotate(315 160 160)"/>
          <use href="#tick"/><use href="#tick" transform="rotate(45 160 160)"/><use href="#tick" transform="rotate(90 160 160)"/><use href="#tick" transform="rotate(135 160 160)"/>
          <path d="m160 105 15 40 40 15-40 15-15 40-15-40-40-15 40-15 15-40Z" fill="#f6a2b7" fill-opacity=".3"/><circle cx="160" cy="160" r="10" fill="#ffd080"/>
        </g>
      </svg>
    </section>
    <section class="metrics" aria-label="Event totals">
      <article><p>Passes issued</p><strong data-total="issued"><?= (int)$summary['total'] ?></strong></article>
      <article><p>Checked in</p><strong data-total="admitted"><?= (int)$summary['admitted'] ?></strong></article>
      <article><p>Yet to arrive</p><strong data-total="waiting"><?= (int)$summary['total'] - (int)$summary['admitted'] ?></strong></article>
    </section>
    <?php if ($flash): ?>
      <div class="flash <?= e($flash['tone']) ?>" role="status"><strong><?= e($flash['title']) ?></strong><span><?= e($flash['detail']) ?></span></div>
    <?php endif; ?>
    <div class="actions">
      <section class="panel" aria-labelledby="check-title">
        <p class="label">01 / GATE ENTRY</p>
        <h2 id="check-title">Check a pass</h2>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="check">
          <label for="code">Pass code</label>
          <div class="check-row"><input id="code" name="code" placeholder="GARBA-001" maxlength="14" required autocapitalize="characters" spellcheck="false" autocomplete="off"><button class="primary">Check in <span aria-hidden="true">↗</span></button></div>
          <p class="hint">Demo: try <code>GARBA-001</code> twice.</p>
        </form>
      </section>
      <section class="panel" aria-labelledby="create-title">
        <p class="label">02 / NEW PASS</p>
        <h2 id="create-title">Add a guest</h2>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="create">
          <div class="fields"><div><label for="guest">Guest name</label><input id="guest" name="guest" placeholder="e.g. Priya Shah" maxlength="60" required></div>
          <div><label for="tier">Pass type</label><select id="tier" name="tier"><option>General</option><option>VIP</option><option>Crew</option></select></div></div>
          <button class="secondary">Create pass <span aria-hidden="true">+</span></button>
        </form>
      </section>
    </div>
    <section class="panel roster" aria-labelledby="roster-title">
      <div class="roster-head"><div><p class="label">03 / EVENT ROSTER</p><h2 id="roster-title">Guest list</h2></div>
        <form method="get" class="filters" role="search">
          <label class="sr" for="q">Guest name or pass code</label><input id="q" name="q" placeholder="Search name or code" value="<?= e($query) ?>" maxlength="100">
          <label class="sr" for="status">Arrival status</label><select id="status" name="status"><option value="">All statuses</option><option value="waiting" <?= $status === 'waiting' ? 'selected' : '' ?>>Yet to arrive</option><option value="admitted" <?= $status === 'admitted' ? 'selected' : '' ?>>Checked in</option></select>
          <button class="secondary">Find</button>
        </form>
      </div>
      <div class="table-scroll" tabindex="0" role="region" aria-label="Guest list table">
        <table>
          <thead><tr><th scope="col">Guest</th><th scope="col">Code</th><th scope="col">Type</th><th scope="col">Status</th></tr></thead>
          <tbody>
          <?php foreach ($passes as $pass): ?>
            <tr><td><?= e($pass['guest']) ?></td><td><code><?= e($pass['code']) ?></code></td><td><?= e($pass['tier']) ?></td><td><span class="pill <?= $pass['checked_at'] ? 'in' : 'waiting' ?>"><?= $pass['checked_at'] ? 'Checked in' : 'Waiting' ?></span></td></tr>
          <?php endforeach; ?>
          <?php if (!$passes): ?><tr><td colspan="4">No guests match those filters. <a href="/">Show all guests</a></td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>
  <footer>Garba Pass Check-In <span>Portfolio demo · Sample data only</span></footer>
</div>
</body>
</html>
