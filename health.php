<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';

header('Content-Type: application/json');

$command = escapeshellarg(python_command()) . ' ' . escapeshellarg(base_path('scripts/check_environment.py'));
$output = [];
$code = 0;
exec($command, $output, $code);

$json = json_decode(implode("\n", $output), true);
if (!is_array($json)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not read Python environment report.']);
    exit;
}

http_response_code($code === 0 ? 200 : 500);
echo json_encode($json, JSON_PRETTY_PRINT);
