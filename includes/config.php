<?php
declare(strict_types=1);

const APP_NAME = 'CardioSonic';
const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;

function load_dotenv_file(): void
{
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($key !== '' && getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

load_dotenv_file();

function env_value(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    return $value;
}

function base_path(string $path = ''): string
{
    $root = dirname(__DIR__);
    return $path === '' ? $root : $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
}

function python_command(): string
{
    return env_value('PYTHON_COMMAND', 'python') ?? 'python';
}

function gemini_api_key(): ?string
{
    return env_value('GEMINI_API_KEY');
}

function model_mode(): string
{
    return env_value('HEART_MODEL_MODE', 'auto') ?? 'auto';
}
