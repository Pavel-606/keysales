<?php
// ==============================
// Telegram form handler for KeySales.by
// 1) Replace TELEGRAM_BOT_TOKEN
// 2) Replace TELEGRAM_CHAT_ID
// 3) Upload files to PHP hosting
// ==============================

declare(strict_types=1);

const TELEGRAM_BOT_TOKEN = 'PASTE_YOUR_BOT_TOKEN_HERE';
const TELEGRAM_CHAT_ID   = 'PASTE_YOUR_CHAT_ID_HERE';
const SITE_NAME          = 'KeySales.by';
const DEFAULT_REDIRECT   = 'thank-you.html';

function isAjaxRequest(): bool {
    return (
        (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
        (isset($_SERVER['HTTP_ACCEPT']) && str_contains((string)$_SERVER['HTTP_ACCEPT'], 'application/json'))
    );
}

function respondJson(bool $ok, string $message, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function redirectTo(string $location): void {
    header('Location: ' . $location);
    exit;
}

function clean(string $value): string {
    $value = trim($value);
    $value = strip_tags($value);
    return preg_replace('/\s+/u', ' ', $value) ?? '';
}

function buildRedirectUrl(bool $ok, string $message): string {
    $ref = $_SERVER['HTTP_REFERER'] ?? DEFAULT_REDIRECT;
    $separator = str_contains($ref, '?') ? '&' : '?';
    return $ref . $separator . 'status=' . ($ok ? 'success' : 'error') . '&message=' . urlencode($message);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isAjaxRequest()) {
        respondJson(false, 'Метод не поддерживается.', 405);
    }
    redirectTo('index.html');
}

if (!empty($_POST['company'])) {
    if (isAjaxRequest()) {
        respondJson(true, 'Заявка принята.');
    }
    redirectTo(DEFAULT_REDIRECT);
}

$name      = clean((string)($_POST['name'] ?? ''));
$phone     = clean((string)($_POST['phone'] ?? ''));
$message   = clean((string)($_POST['message'] ?? ''));
$formName  = clean((string)($_POST['form_name'] ?? 'Заявка с сайта'));
$page      = clean((string)($_POST['page'] ?? 'Не указана'));
$userAgent = clean((string)($_SERVER['HTTP_USER_AGENT'] ?? 'Не определён'));
$ip        = clean((string)($_SERVER['REMOTE_ADDR'] ?? 'Не определён'));

if ($name === '' || $phone === '') {
    $error = 'Заполните имя и телефон.';
    if (isAjaxRequest()) {
        respondJson(false, $error, 422);
    }
    redirectTo(buildRedirectUrl(false, $error));
}

if (TELEGRAM_BOT_TOKEN === 'PASTE_YOUR_BOT_TOKEN_HERE' || TELEGRAM_CHAT_ID === 'PASTE_YOUR_CHAT_ID_HERE') {
    $error = 'Не заполнены TELEGRAM_BOT_TOKEN и TELEGRAM_CHAT_ID в send.php';
    if (isAjaxRequest()) {
        respondJson(false, $error, 500);
    }
    redirectTo(buildRedirectUrl(false, $error));
}

$text = "📩 <b>Новая заявка с сайта</b>%0A%0A"
    . "<b>Сайт:</b> " . rawurlencode(SITE_NAME) . "%0A"
    . "<b>Форма:</b> " . rawurlencode($formName) . "%0A"
    . "<b>Страница:</b> " . rawurlencode($page) . "%0A%0A"
    . "<b>Имя:</b> " . rawurlencode($name) . "%0A"
    . "<b>Телефон:</b> " . rawurlencode($phone) . "%0A"
    . "<b>Сообщение:</b> " . rawurlencode($message !== '' ? $message : '—') . "%0A%0A"
    . "<b>IP:</b> " . rawurlencode($ip) . "%0A"
    . "<b>User-Agent:</b> " . rawurlencode($userAgent);

$url = 'https://api.telegram.org/bot' . TELEGRAM_BOT_TOKEN . '/sendMessage?chat_id=' . TELEGRAM_CHAT_ID . '&parse_mode=HTML&text=' . $text;

$result = false;

if (function_exists('curl_init')) {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);
    $result = ($response !== false && $httpCode >= 200 && $httpCode < 300);
} else {
    $response = @file_get_contents($url);
    $httpCode = ($response !== false) ? 200 : 500;
    $curlErr  = '';
    $result = ($response !== false);
}

if ($result) {
    $success = 'Спасибо! Заявка отправлена.';
    if (isAjaxRequest()) {
        respondJson(true, $success);
    }
    redirectTo(DEFAULT_REDIRECT);
}

$error = 'Не удалось отправить заявку. Проверьте настройки Telegram в send.php.';
if (!empty($curlErr)) {
    $error .= ' Ошибка: ' . $curlErr;
}

if (isAjaxRequest()) {
    respondJson(false, $error, 500);
}

redirectTo(buildRedirectUrl(false, $error));
