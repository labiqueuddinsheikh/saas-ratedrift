<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

load_env(dirname(__DIR__) . '/.env');

if (!function_exists('db_config')) {
    /**
     * Resolve MySQL/MariaDB connection configuration from environment.
     *
     * @return array{host:string,port:int,name:string,user:string,pass:string,charset:string,socket:string}
     */
    function db_config(): array
    {
        $name = (string) env_get('DB_NAME', env_get('DB_DATABASE', 'ratedrift'));
        $user = (string) env_get('DB_USER', env_get('DB_USERNAME', 'root'));
        $pass = (string) env_get('DB_PASS', env_get('DB_PASSWORD', ''));

        return [
            'host' => (string) env_get('DB_HOST', '127.0.0.1'),
            'port' => (int) env_get('DB_PORT', 3306),
            'name' => $name,
            'user' => $user,
            'pass' => $pass,
            'charset' => (string) env_get('DB_CHARSET', 'utf8mb4'),
            'socket' => (string) env_get('DB_SOCKET', ''),
        ];
    }
}

if (!function_exists('db_pdo_options')) {
    /**
     * Shared hardened PDO options.
     *
     * @return array<int, mixed>
     */
    function db_pdo_options(string $charset = 'utf8mb4'): array
    {
        $safeCharset = preg_replace('/[^a-zA-Z0-9_]/', '', $charset) ?: 'utf8mb4';
        $collation = $safeCharset === 'utf8mb4' ? 'utf8mb4_unicode_ci' : $safeCharset . '_unicode_ci';

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ];

        if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
            $options[PDO::MYSQL_ATTR_INIT_COMMAND] = sprintf(
                "SET NAMES %s COLLATE %s, time_zone = '+00:00'",
                $safeCharset,
                $collation
            );
        }

        return $options;
    }
}

if (!function_exists('db')) {
    /**
     * Singleton PDO MySQL connection helper.
     */
    function db(bool $reconnect = false): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO && !$reconnect) {
            return $pdo;
        }

        $cfg = db_config();
        if ($cfg['socket'] !== '') {
            $dsn = sprintf(
                'mysql:unix_socket=%s;dbname=%s;charset=%s',
                $cfg['socket'],
                $cfg['name'],
                $cfg['charset']
            );
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $cfg['host'],
                $cfg['port'],
                $cfg['name'],
                $cfg['charset']
            );
        }

        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], db_pdo_options($cfg['charset']));

        return $pdo;
    }
}

if (!function_exists('db_health_check')) {
    /**
     * Probe database connectivity, latency, version, and table count.
     *
     * @return array{ok:bool,latency_ms:float,database:?string,version:?string,table_count:int,error:?string}
     */
    function db_health_check(): array
    {
        $start = microtime(true);

        try {
            $pdo = db();
            $meta = $pdo->query('SELECT 1 AS ok, VERSION() AS version, DATABASE() AS database_name')->fetch();
            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            $latencyMs = round((microtime(true) - $start) * 1000, 2);

            return [
                'ok' => is_array($meta) && (int) ($meta['ok'] ?? 0) === 1,
                'latency_ms' => $latencyMs,
                'database' => is_array($meta) ? (string) ($meta['database_name'] ?? '') : null,
                'version' => is_array($meta) ? (string) ($meta['version'] ?? '') : null,
                'table_count' => count($tables),
                'error' => null,
            ];
        } catch (Throwable $e) {
            $latencyMs = round((microtime(true) - $start) * 1000, 2);
            $isDebug = env_bool('APP_DEBUG', false);

            return [
                'ok' => false,
                'latency_ms' => $latencyMs,
                'database' => null,
                'version' => null,
                'table_count' => 0,
                'error' => $isDebug ? $e->getMessage() : 'Database connection unavailable',
            ];
        }
    }
}

if (!function_exists('split_sql_statements')) {
    /**
     * Safely split a SQL file into individual statements while respecting
     * quotes, backticks, escapes, single-line comments, and block comments.
     *
     * @return list<string>
     */
    function split_sql_statements(string $sql): array
    {
        if (str_starts_with($sql, "\xEF\xBB\xBF")) {
            $sql = substr($sql, 3);
        }

        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($char === "\n" || $char === "\r") {
                    $inLineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }

            if ($inBlockComment) {
                if ($char === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if ($inSingle) {
                $buffer .= $char;
                if ($char === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                    continue;
                }
                if ($char === "'") {
                    if ($next === "'") {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $inSingle = false;
                    }
                }
                continue;
            }

            if ($inDouble) {
                $buffer .= $char;
                if ($char === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                    continue;
                }
                if ($char === '"') {
                    if ($next === '"') {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $inDouble = false;
                    }
                }
                continue;
            }

            if ($inBacktick) {
                $buffer .= $char;
                if ($char === '`') {
                    if ($next === '`') {
                        $buffer .= $next;
                        $i++;
                    } else {
                        $inBacktick = false;
                    }
                }
                continue;
            }

            // Detect comment starts outside strings/identifiers.
            if ($char === '-' && $next === '-') {
                $after = ($i + 2 < $length) ? $sql[$i + 2] : '';
                if ($after === '' || ctype_space($after)) {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
            }

            if ($char === '#') {
                $inLineComment = true;
                continue;
            }

            if ($char === '/' && $next === '*') {
                // Keep MySQL executable conditional comments (/*! ... */).
                $after = ($i + 2 < $length) ? $sql[$i + 2] : '';
                if ($after !== '!') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            }

            if ($char === "'") {
                $inSingle = true;
                $buffer .= $char;
                continue;
            }

            if ($char === '"') {
                $inDouble = true;
                $buffer .= $char;
                continue;
            }

            if ($char === '`') {
                $inBacktick = true;
                $buffer .= $char;
                continue;
            }

            if ($char === ';') {
                $statement = trim($buffer);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $char;
        }

        $trailing = trim($buffer);
        if ($trailing !== '') {
            $statements[] = $trailing;
        }

        return $statements;
    }
}

if (!function_exists('run_schema_file')) {
    /**
     * Execute an idempotent SQL schema file statement-by-statement against PDO.
     *
     * @return int Number of SQL statements executed.
     */
    function run_schema_file(PDO $pdo, string $sqlPath): int
    {
        if (!is_file($sqlPath) || !is_readable($sqlPath)) {
            throw new RuntimeException('Schema file not found or unreadable: ' . $sqlPath);
        }

        $sql = file_get_contents($sqlPath);
        if ($sql === false) {
            throw new RuntimeException('Failed to read schema file: ' . $sqlPath);
        }

        $statements = split_sql_statements($sql);
        $executed = 0;

        foreach ($statements as $statement) {
            $pdo->exec($statement);
            $executed++;
        }

        return $executed;
    }
}
