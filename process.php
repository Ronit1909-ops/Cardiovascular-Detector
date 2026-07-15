<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/inference.php';
require_once __DIR__ . '/includes/gemini.php';

header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed.']);
        exit;
    }

    if (!isset($_FILES['audio']) || !is_uploaded_file($_FILES['audio']['tmp_name'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Please upload an audio file.']);
        exit;
    }

    $file = $_FILES['audio'];
    if ((int)$file['size'] > MAX_UPLOAD_BYTES) {
        http_response_code(400);
        echo json_encode(['error' => 'Audio file is too large. Please upload a file under 25 MB.']);
        exit;
    }

    $extension = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    $allowed = ['wav', 'mp3', 'flac', 'ogg', 'webm', 'm4a'];
    if (!in_array($extension, $allowed, true)) {
        http_response_code(400);
        echo json_encode(['error' => 'Only WAV, MP3, FLAC, OGG, WEBM, or M4A files are supported.']);
        exit;
    }

    $uploadDir = base_path('uploads');
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

    $target = $uploadDir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(12)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not store uploaded file.');
    }

    try {
        $prediction = run_prediction($target, (string)$file['name'], (int)$file['size']);
        $insight = gemini_insights($prediction);
        echo json_encode(['prediction' => $prediction, 'insight' => $insight], JSON_UNESCAPED_SLASHES);
    } finally {
        if (is_file($target)) {
            unlink($target);
        }
    }
} catch (Throwable $error) {
    http_response_code(500);
    echo json_encode(['error' => $error->getMessage()]);
}

