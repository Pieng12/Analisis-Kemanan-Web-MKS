<?php

declare(strict_types=1);

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('Metode tidak diizinkan.');
}

$token = $_GET['token'] ?? '';
if (!is_string($token) || $token === '') {
    http_response_code(400);
    exit('Token unduhan tidak ditemukan.');
}

$tokenData = $_SESSION['download_tokens'][$token] ?? null;
if ($tokenData === null || ($tokenData['expires_at'] ?? 0) < time()) {
    http_response_code(410);
    exit('Token unduhan kedaluwarsa atau tidak valid.');
}

// Token hanya dapat digunakan sekali
unset($_SESSION['download_tokens'][$token]);

$pdfFile = basename((string)$tokenData['file']);
$pdfPath = __DIR__ . DIRECTORY_SEPARATOR . 'pdf_files' . DIRECTORY_SEPARATOR . $pdfFile;
if (!is_file($pdfPath)) {
    http_response_code(404);
    exit('File tidak ditemukan pada server.');
}

header('Content-Description: File Transfer');
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . rawurlencode($pdfFile) . '"');
header('Content-Length: ' . filesize($pdfPath));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($pdfPath);
exit;

