<?php
declare(strict_types=1);

/*
 * Complete Care Clinic — contact enquiry handler
 * cPanel-compatible PHP (no framework or Composer dependencies).
 */

const RECIPIENT_EMAIL = 'romona.joseph.79@gmail.com';
const SITE_NAME = 'Complete Care Clinic';
const MIN_SUBMIT_SECONDS = 3;
const MAX_SUBMIT_AGE_SECONDS = 7200;
const MAX_REQUESTS_PER_15_MIN = 4;

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_samesite', 'Lax');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
    ini_set('session.cookie_secure', '1');
}
session_start();

$isJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
    || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';

function respondJson(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function textLength(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    return strlen($value);
}

function renderPage(int $status, string $title, string $message, bool $success = false, array $details = []): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    ?>
<!DOCTYPE html>
<html lang="en-ZA">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?php echo $safeTitle; ?> | Complete Care Clinic</title>
  <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png">
  <link rel="stylesheet" href="/assets/css/styles.css">
</head>
<body>
  <main class="error-page">
    <div class="container container--narrow">
      <div class="error-inner">
        <a class="brand confirm-brand" href="/" aria-label="Complete Care Clinic — home">
          <img src="/assets/img/logo.png" alt="Complete Care Clinic logo" width="393" height="314">
        </a>
        <h1><?php echo $safeTitle; ?></h1>
        <p><?php echo $safeMessage; ?></p>
        <?php if ($details): ?>
          <div class="form-status is-visible is-error">
            <ul class="confirm-errors">
              <?php foreach ($details as $detail): ?>
                <li><?php echo htmlspecialchars((string) $detail, ENT_QUOTES, 'UTF-8'); ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
        <p><a class="btn btn--primary" href="/contact-us/">Return to the contact page</a></p>
        <p class="confirm-contact">Or email <a href="mailto:<?php echo RECIPIENT_EMAIL; ?>"><?php echo RECIPIENT_EMAIL; ?></a> · Telephone <a href="tel:+27726882552">072 688 2552</a></p>
      </div>
    </div>
  </main>
</body>
</html>
    <?php
    exit;
}

function fail(int $status, string $message, array $errors = []): void
{
    global $isJson;
    if ($isJson) {
        respondJson($status, [
            'ok' => false,
            'message' => $message,
            'errors' => (object) $errors,
        ]);
    }
    renderPage($status, 'Enquiry not sent', $message, false, array_values($errors));
}

function cleanLine(string $value, int $max): string
{
    $value = str_replace(["\r", "\n", "\0"], ' ', $value);
    $value = strip_tags($value);
    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function cleanMessage(string $value, int $max): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = str_replace("\0", '', $value);
    $value = strip_tags($value);
    $value = trim($value);
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $max, 'UTF-8');
    }
    return substr($value, 0, $max);
}

function clientIp(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function rateLimitExceeded(): bool
{
    $now = time();
    $key = hash('sha256', clientIp() . '|complete-care-clinic');
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ccc_rl_' . substr($key, 0, 24) . '.json';
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return false;
    }

    $allowed = true;
    if (flock($handle, LOCK_EX)) {
        $contents = stream_get_contents($handle);
        $times = json_decode($contents ?: '[]', true);
        if (!is_array($times)) {
            $times = [];
        }
        $times = array_values(array_filter($times, static function ($timestamp) use ($now) {
            return is_int($timestamp) && $timestamp > ($now - 900);
        }));

        if (count($times) >= MAX_REQUESTS_PER_15_MIN) {
            $allowed = false;
        } else {
            $times[] = $now;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($times));
            fflush($handle);
        }
        flock($handle, LOCK_UN);
    }

    fclose($handle);
    return !$allowed;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    header('Location: /contact-us/', true, 303);
    exit;
}

$honeypot = trim((string) ($_POST['website'] ?? ''));
if ($honeypot !== '') {
    if ($isJson) {
        respondJson(200, [
            'ok' => true,
            'message' => 'Thank you. Your enquiry has been sent.',
        ]);
    }
    renderPage(200, 'Enquiry received', 'Thank you. Your enquiry has been received.', true);
}

$startedAtRaw = trim((string) ($_POST['started_at'] ?? ''));
if ($startedAtRaw !== '') {
    $startedAt = (int) $startedAtRaw;
    $age = time() - (int) floor($startedAt / 1000);
    if ($startedAt <= 0 || $age < MIN_SUBMIT_SECONDS || $age > MAX_SUBMIT_AGE_SECONDS) {
        fail(422, 'Sorry, your submission could not be verified. Please try again.');
    }
}

if (!empty($_SESSION['last_submit']) && (time() - (int) $_SESSION['last_submit']) < 30) {
    fail(429, 'Please wait a moment before sending another enquiry.');
}

if (rateLimitExceeded()) {
    fail(429, 'Too many enquiries have been sent from this connection. Please try again later or email us directly.');
}

$name = cleanLine((string) ($_POST['name'] ?? ''), 80);
$company = cleanLine((string) ($_POST['company'] ?? ''), 120);
$email = cleanLine((string) ($_POST['email'] ?? ''), 180);
$phone = cleanLine((string) ($_POST['phone'] ?? ''), 30);
$service = cleanLine((string) ($_POST['service'] ?? ''), 80);
$message = cleanMessage((string) ($_POST['message'] ?? ''), 3000);
$consent = (string) ($_POST['consent'] ?? '');
$pageUrl = cleanLine((string) ($_POST['page_url'] ?? ''), 300);

$allowedServices = [
    'General enquiry',
    'Medical surveillance programmes',
    'Fitness to Work medicals',
    'Workplace clinic management',
    'Employee wellness and primary health care',
    'Occupational health compliance and reporting',
    'Injury on Duty support',
    'Community wellness outreach',
];

$errors = [];

if (textLength($name) < 2) {
    $errors['name'] = 'Please enter your full name.';
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || textLength($email) > 180) {
    $errors['email'] = 'Please enter a valid email address.';
}

if ($phone !== '' && !preg_match('/^[0-9+().\-\s]{7,30}$/', $phone)) {
    $errors['phone'] = 'Please enter a valid telephone number.';
}

if (!in_array($service, $allowedServices, true)) {
    $errors['service'] = 'Please select a service.';
}

if (textLength($message) < 10) {
    $errors['message'] = 'Please provide a few details about your enquiry.';
}

if ($consent !== '1') {
    $errors['consent'] = 'Please confirm your consent.';
}

if ($errors) {
    fail(422, 'Please check the highlighted fields and try again.', $errors);
}

$host = strtolower($_SERVER['HTTP_HOST'] ?? 'localhost');
$host = explode(':', $host)[0];
if (!preg_match('/^[a-z0-9.-]+$/', $host)) {
    $host = 'localhost';
}
$fromAddress = 'no-reply@' . $host;
$fromName = SITE_NAME . ' Website';

$subject = 'Website enquiry: ' . $service . ' — ' . $name;
$subject = str_replace(["\r", "\n"], ' ', $subject);
if (function_exists('mb_encode_mimeheader')) {
    $subject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
}

$bodyLines = [
    'New website enquiry',
    '',
    'Name: ' . $name,
    'Company: ' . ($company !== '' ? $company : 'Not provided'),
    'Email: ' . $email,
    'Telephone: ' . ($phone !== '' ? $phone : 'Not provided'),
    'Service: ' . $service,
    '',
    'Message:',
    $message,
    '',
    'Submitted: ' . date('Y-m-d H:i:s T'),
];

if ($pageUrl !== '') {
    $bodyLines[] = 'Page: ' . $pageUrl;
}

$body = implode("\n", $bodyLines);

$headers = [
    'From: ' . $fromName . ' <' . $fromAddress . '>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    'X-Mailer: PHP/' . phpversion(),
    'X-Auto-Response-Suppress: All',
];

$sent = false;
if (function_exists('mail')) {
    $sent = @mail(
        RECIPIENT_EMAIL,
        $subject,
        $body,
        implode("\r\n", $headers),
        '-f' . $fromAddress
    );
}

if (!$sent) {
    fail(500, 'Sorry, your enquiry could not be sent right now. Please email romona.joseph.79@gmail.com or call 072 688 2552.');
}

$_SESSION['last_submit'] = time();

if ($isJson) {
    respondJson(200, [
        'ok' => true,
        'message' => 'Thank you. Your enquiry has been sent and we will respond as soon as possible.',
    ]);
}

renderPage(200, 'Enquiry sent', 'Thank you. Your enquiry has been sent and we will respond as soon as possible.', true);
