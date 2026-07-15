<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Run ANN multiclass inference on the uploaded audio file.
 *
 * Strategy:
 *   1. If FASTAPI_URL is set in .env → forward audio via cURL to FastAPI /predict
 *   2. Otherwise → call predict_heartbeat.py via proc_open (subprocess)
 *
 * Both paths return the same JSON structure.
 */
function run_prediction(string $audioPath, string $originalName, int $sizeBytes): array
{
    $fastapiUrl = env_value('FASTAPI_URL');
    if ($fastapiUrl !== null && $fastapiUrl !== '') {
        return _predict_via_fastapi(rtrim($fastapiUrl, '/') . '/predict', $audioPath, $originalName);
    }
    return _predict_via_subprocess($audioPath, $originalName, $sizeBytes);
}


// ─── FastAPI transport ────────────────────────────────────────────────────────
function _predict_via_fastapi(string $endpoint, string $audioPath, string $originalName): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('cURL extension is required to call the FastAPI server. Install php-curl or set FASTAPI_URL empty to use subprocess mode.');
    }

    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) ?: 'wav';
    $mimeMap = [
        'wav'  => 'audio/wav',
        'mp3'  => 'audio/mpeg',
        'flac' => 'audio/flac',
        'ogg'  => 'audio/ogg',
        'm4a'  => 'audio/mp4',
        'webm' => 'audio/webm',
    ];
    $mime = $mimeMap[$ext] ?? 'audio/wav';

    // Build multipart body manually so we can pass a file path without CURLFile needing a real upload
    $fileData = file_get_contents($audioPath);
    if ($fileData === false) {
        throw new RuntimeException('Could not read audio file for FastAPI request.');
    }

    $boundary = bin2hex(random_bytes(16));
    $body     = "--{$boundary}\r\n"
              . "Content-Disposition: form-data; name=\"audio\"; filename=\"{$originalName}\"\r\n"
              . "Content-Type: {$mime}\r\n\r\n"
              . $fileData . "\r\n"
              . "--{$boundary}--\r\n";

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => ["Content-Type: multipart/form-data; boundary={$boundary}"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_CONNECTTIMEOUT => 6,
    ]);

    $raw     = curl_exec($ch);
    $status  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr !== '') {
        throw new RuntimeException("FastAPI connection failed: {$curlErr}. Check that FASTAPI_URL is reachable.");
    }

    if ($status !== 200) {
        $decoded = json_decode($raw, true);
        $msg     = $decoded['detail'] ?? $decoded['error'] ?? "FastAPI returned HTTP {$status}.";
        throw new RuntimeException($msg);
    }

    $prediction = json_decode($raw, true);
    if (!is_array($prediction)) {
        throw new RuntimeException('FastAPI returned invalid JSON: ' . substr((string)$raw, 0, 200));
    }

    return $prediction;
}


// ─── Subprocess transport ─────────────────────────────────────────────────────
function _predict_via_subprocess(string $audioPath, string $originalName, int $sizeBytes): array
{
    $script    = base_path('scripts/predict_heartbeat.py');
    $annModel  = env_value('ANN_MODEL_PATH',  base_path('models/ann/final_ann_multiclass.keras'))
              ?? base_path('models/ann/final_ann_multiclass.keras');
    $annBundle = env_value('ANN_BUNDLE_PATH', base_path('models/ann/ann_multiclass_bundle.pkl'))
              ?? base_path('models/ann/ann_multiclass_bundle.pkl');

    $args = [
        python_command(),
        $script,
        $audioPath,
        '--filename',   $originalName,
        '--size-bytes', (string)$sizeBytes,
        '--ann-model',  $annModel,
        '--ann-bundle', $annBundle,
    ];

    $command        = implode(' ', array_map('escapeshellarg', $args));
    $descriptorSpec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $process = proc_open($command, $descriptorSpec, $pipes, base_path());
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start Python inference process.');
    }

    fclose($pipes[0]);
    $stdout   = stream_get_contents($pipes[1]) ?: '';
    $stderr   = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    if ($exitCode !== 0) {
        $msg = trim($stderr);
        throw new RuntimeException($msg !== '' ? $msg : 'Python inference process exited with code ' . $exitCode . '.');
    }

    $prediction = json_decode($stdout, true);
    if (!is_array($prediction)) {
        throw new RuntimeException('Python inference returned invalid JSON: ' . substr($stdout, 0, 200));
    }

    return $prediction;
}
