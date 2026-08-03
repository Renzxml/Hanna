<?php
// ============================================================
//  Visitor Logger
//  - Saves visit info to visits.log
//  - Sends you an email notification
// ============================================================

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

// ── CONFIGURE THESE ──────────────────────────────────────────
define('NOTIFY_EMAIL', 'your@email.com');   // <-- your email here
define('LOG_FILE',     'visits.log');
// ─────────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// Read JSON body
$body = json_decode(file_get_contents('php://input'), true);
if (!$body) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid body']);
    exit;
}

// Collect data
$datetime   = date('Y-m-d H:i:s T');
$ip         = $_SERVER['HTTP_X_FORWARDED_FOR']
                ?? $_SERVER['REMOTE_ADDR']
                ?? 'unknown';
$ip         = htmlspecialchars(explode(',', $ip)[0]);          // first IP if behind proxy
$userAgent  = htmlspecialchars($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
$device     = htmlspecialchars($body['device']     ?? 'unknown');
$os         = htmlspecialchars($body['os']         ?? 'unknown');
$browser    = htmlspecialchars($body['browser']    ?? 'unknown');
$screenSize = htmlspecialchars($body['screenSize'] ?? 'unknown');
$language   = htmlspecialchars($body['language']   ?? 'unknown');
$referrer   = htmlspecialchars($body['referrer']   ?? 'direct');
$timezone   = htmlspecialchars($body['timezone']   ?? 'unknown');
$localTime  = htmlspecialchars($body['localTime']  ?? 'unknown');

// ── Build log line ────────────────────────────────────────────
$logLine = implode(' | ', [
    "[$datetime]",
    "IP: $ip",
    "Local time: $localTime ($timezone)",
    "Device: $device",
    "OS: $os",
    "Browser: $browser",
    "Screen: $screenSize",
    "Language: $language",
    "Referrer: $referrer",
    "UA: $userAgent",
]) . PHP_EOL;

// ── Save to log file ──────────────────────────────────────────
file_put_contents(LOG_FILE, $logLine, FILE_APPEND | LOCK_EX);

// ── Send email notification ───────────────────────────────────
$subject = '💌 Someone opened your love letter!';

$message = "Someone just opened your love letter! Here are the details:\n\n"
    . "Date & Time (server): $datetime\n"
    . "Date & Time (visitor): $localTime ($timezone)\n"
    . "IP Address:  $ip\n"
    . "Device:      $device\n"
    . "OS:          $os\n"
    . "Browser:     $browser\n"
    . "Screen Size: $screenSize\n"
    . "Language:    $language\n"
    . "Referrer:    $referrer\n"
    . "User Agent:  $userAgent\n";

$headers = "From: noreply@" . ($_SERVER['HTTP_HOST'] ?? 'loveletter.local') . "\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n";

mail(NOTIFY_EMAIL, $subject, $message, $headers);

echo json_encode(['status' => 'logged']);
