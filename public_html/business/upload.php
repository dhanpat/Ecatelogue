<?php
// Receives ONE product photo at a time and answers in JSON.
// The photo waits in uploads/tmp until the product form is saved.
require __DIR__ . '/../includes/auth.php';
header('Content-Type: application/json');

function answer(int $code, array $body): void { http_response_code($code); echo json_encode($body); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') answer(405, ['error' => 'POST only.']);
if (!current_vendor()) answer(401, ['error' => 'You have been logged out. Log in again in another tab, then press retry.']);
if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) answer(413, ['error' => 'This photo is too large for the server.']);
if (!csrf_ok()) answer(419, ['error' => 'This page has expired. Save your text somewhere, reload and try again.']);
if (empty($_FILES['photo'])) answer(400, ['error' => 'No photo received. Please try again.']);

try {
    if (random_int(1, 20) === 1) sweep_tmp_photos();
    if (count($_SESSION['tmp_photos'] ?? []) > 60) $_SESSION['tmp_photos'] = array_slice($_SESSION['tmp_photos'], -30, null, true);
    $url = store_image($_FILES['photo'], 'tmp');
    $_SESSION['tmp_photos'][$url] = time();
    answer(200, ['url' => $url, 'thumb' => thumb($url)]);
} catch (RuntimeException $e) {
    answer(422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('photo upload: ' . $e->getMessage());
    answer(500, ['error' => 'Something went wrong on our side. Please try this photo again.']);
}
