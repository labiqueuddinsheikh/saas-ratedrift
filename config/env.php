<?php

declare(strict_types=1);

/**
 * Zero-dependency .env loader for RateDrift.
 *
 * Loads key=value pairs from a .env file into getenv(), $_ENV, and $_SERVER
 * without overriding variables that are already defined in the real environment.
 */
if (!function_exists('load_env')) {
    function load_env(?string $path = null, bool $force = false): void
    {
        static $loadedPaths = [];

        $envPath = $path ?? dirname(__DIR__) . '/.env';
        $realPath = is_file($envPath) ? realpath($envPath) : false;

        if ($realPath === false || !is_readable($realPath)) {
            return;
        }

        if (!$force && isset($loadedPaths[$realPath])) {
            return;
        }

        $lines = file($realPath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $index => $line) {
            // Strip UTF-8 BOM on the first line if present.
            if ($index === 0 && str_starts_with($line, "\xEF\xBB\xBF")) {
                $line = substr($line, 3);
            }

            $trimmed = trim($line);
            if ($trimmed === '' || $trimmed[0] === '#' || $trimmed[0] === ';') {
                continue;
            }

            if (str_starts_with($trimmed, 'export ')) {
                $trimmed = ltrim(substr($trimmed, 7));
            }

            $separatorPos = strpos($trimmed, '=');
            if ($separatorPos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $separatorPos));
            if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }

            // Never override existing real OS / server environment variables.
            if (getenv($key) !== false || array_key_exists($key, $_ENV) || array_key_exists($key, $_SERVER)) {
                continue;
            }

            $rawValue = ltrim(substr($trimmed, $separatorPos + 1));
            $value = parse_env_value($rawValue);

            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        $loadedPaths[$realPath] = true;
    }
}

if (!function_exists('parse_env_value')) {
    function parse_env_value(string $rawValue): string
    {
        if ($rawValue === '') {
            return '';
        }

        $quote = $rawValue[0];
        if ($quote === '"' || $quote === "'") {
            $length = strlen($rawValue);
            $result = '';
            $escaped = false;

            for ($i = 1; $i < $length; $i++) {
                $char = $rawValue[$i];

                if ($quote === '"' && $escaped) {
                    $result .= match ($char) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        '\\' => '\\',
                        '"' => '"',
                        default => '\\' . $char,
                    };
                    $escaped = false;
                    continue;
                }

                if ($quote === '"' && $char === '\\') {
                    $escaped = true;
                    continue;
                }

                if ($char === $quote) {
                    return $result;
                }

                $result .= $char;
            }

            return trim($rawValue, $quote);
        }

        // Unquoted value: strip inline comment when preceded by whitespace.
        $length = strlen($rawValue);
        for ($i = 0; $i < $length; $i++) {
            if ($rawValue[$i] === '#' && $i > 0 && ctype_space($rawValue[$i - 1])) {
                return rtrim(substr($rawValue, 0, $i));
            }
        }

        return rtrim($rawValue);
    }
}

if (!function_exists('env_get')) {
    function env_get(string $key, mixed $default = null): mixed
    {
        $value = getenv($key);
        if ($value !== false) {
            return $value;
        }

        if (array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }

        return $default;
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $key, bool $default = false): bool
    {
        $value = env_get($key);
        if ($value === null) {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        $parsed = filter_var((string) $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        return $parsed ?? $default;
    }
}
