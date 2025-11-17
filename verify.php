<?php

declare(strict_types=1);

session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Metode tidak diizinkan.']);
    exit;
}

$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';
if ($sessionToken === '' || $csrfHeader === '' || !hash_equals($sessionToken, $csrfHeader)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid.']);
    exit;
}

$rawPayload = file_get_contents('php://input') ?: '';
$payload = json_decode($rawPayload, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Payload tidak valid.']);
    exit;
}

$school = trim((string)($payload['school'] ?? ''));
$pendamping = trim((string)($payload['pendamping'] ?? ''));
$inputCode = trim((string)($payload['code'] ?? ''));

if ($school === '' || $pendamping === '' || !preg_match('/^\d{4}$/', $inputCode)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Data verifikasi tidak lengkap atau kode tidak valid.']);
    exit;
}

define('BEBRAS_INTERNAL', true);
$config = require __DIR__ . '/config/app.php';
$verificationStore = require __DIR__ . '/config/verification_store.php';
$catalog = loadSchoolCatalog(__DIR__ . '/data_sekolah.json');

if (!isset($catalog[$school])) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Sekolah tidak ditemukan.']);
    exit;
}

if (!in_array($pendamping, $catalog[$school]['pendamping'], true)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Pendamping tidak ditemukan pada sekolah tersebut.']);
    exit;
}

if (!isset($verificationStore[$school][$pendamping])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Kode verifikasi salah.']);
    exit;
}

$rateLimitKey = $school . '|' . $pendamping;
$rateLimitConfig = $config['rate_limit'];
$attemptState = $_SESSION['rate_limit'][$rateLimitKey] ?? ['count' => 0, 'locked_until' => 0];

if ($attemptState['locked_until'] > time()) {
    $remaining = $attemptState['locked_until'] - time();
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => "Terlalu banyak percobaan. Coba lagi dalam {$remaining} detik."]);
    exit;
}

$validCodes = $verificationStore[$school][$pendamping]['codes'] ?? [];
$isValid = in_array($inputCode, $validCodes, true);

if (!$isValid) {
    $attemptState['count']++;
    if ($attemptState['count'] >= $rateLimitConfig['max_attempts']) {
        $attemptState['locked_until'] = time() + $rateLimitConfig['lockout_seconds'];
        $attemptState['count'] = 0;
    }
    $_SESSION['rate_limit'][$rateLimitKey] = $attemptState;

    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Kode verifikasi salah.']);
    exit;
}

// Reset rate-limit state on success
$_SESSION['rate_limit'][$rateLimitKey] = ['count' => 0, 'locked_until' => 0];

$tokenTtl = (int)($config['download_token_ttl'] ?? 120);
$downloadToken = bin2hex(random_bytes(32));
$_SESSION['download_tokens'][$downloadToken] = [
    'file' => $catalog[$school]['pdf_file'],
    'expires_at' => time() + $tokenTtl,
    'school' => $school,
    'pendamping' => $pendamping,
];

echo json_encode([
    'success' => true,
    'token' => $downloadToken,
    'expires_in' => $tokenTtl,
]);

function loadSchoolCatalog(string $jsonPath): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    $contents = file_get_contents($jsonPath);
    if ($contents === false) {
        throw new RuntimeException('Tidak dapat membaca data sekolah.');
    }

    $decoded = json_decode($contents, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Data sekolah tidak valid.');
    }

    $catalog = [];
    foreach ($decoded as $entry) {
        $schoolName = $entry['sekolah'];
        if (!isset($catalog[$schoolName])) {
            $catalog[$schoolName] = [
                'pdf_file' => $entry['pdf_file'],
                'pendamping' => [],
            ];
        }

        foreach ($entry['pendamping'] as $pend) {
            if (!in_array($pend, $catalog[$schoolName]['pendamping'], true)) {
                $catalog[$schoolName]['pendamping'][] = $pend;
            }
        }
    }

    return $cache = $catalog;
}

