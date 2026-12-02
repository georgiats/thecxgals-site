<?php
// The CX Gals contact form handler.
// 1. Put the inbox that should receive enquiries below.
// 2. FROM_EMAIL should be an address on the site's own domain (e.g. noreply@thecxgals.com),
//    otherwise many mail servers will mark the message as spam.

const TO_EMAIL   = 'hello@thecxgals.com';
const FROM_EMAIL = 'noreply@thecxgals.com';

// The page sends the form in the background and expects a short JSON answer.
// Without JavaScript the browser posts normally and is sent back to the page.
function respond($ok) {
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
        header('Content-Type: application/json');
        echo json_encode(['ok' => (bool) $ok]);
    } else {
        header('Location: index.html?sent=' . ($ok ? '1' : '0') . '#call');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.html');
    exit;
}

// Spam trap: bots fill the hidden "website" field, people don't
if (!empty($_POST['website'])) {
    respond(true);
}

// Spam check 2: only accept sends made from the page itself (its script adds this header)
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
    respond(true);
}

// Spam check 3: people need more than 3 seconds to fill the form, bots don't
if ((int) ($_POST['t'] ?? 0) < 3000) {
    respond(true);
}

$email   = trim($_POST['email'] ?? '');
$message = trim($_POST['message'] ?? '');

// Spam check 4: enquiries don't need links, spam almost always has them
if (preg_match('~https?://|www\.|\[url|<a\s~i', $message)) {
    respond(true);
}

// Spam check 5: at most 3 sends per hour from the same connection
$ipKey    = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rateFile = sys_get_temp_dir() . '/cxgals_form_' . $ipKey;
$now      = time();
$recent   = [];
if (is_file($rateFile)) {
    $saved  = json_decode((string) @file_get_contents($rateFile), true);
    $recent = array_values(array_filter(is_array($saved) ? $saved : [], function ($t) use ($now) {
        return is_int($t) && $t > $now - 3600;
    }));
}
if (count($recent) >= 3) {
    respond(false);
}
$recent[] = $now;
@file_put_contents($rateFile, json_encode($recent), LOCK_EX);

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false);
}

$message = mb_substr($message, 0, 5000);

$subject = 'New CX Gals enquiry from ' . $email;
$body    = "Email: $email\n\nWhat is breaking:\n" . ($message !== '' ? $message : '(left empty)') . "\n";
$headers = [
    'From: The CX Gals website <' . FROM_EMAIL . '>',
    'Reply-To: ' . $email,
    'Content-Type: text/plain; charset=UTF-8',
];

$ok = mail(TO_EMAIL, $subject, $body, implode("\r\n", $headers));

respond($ok);
