<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

if (!function_exists('run_migrations')) {
    /**
     * Execute RateDrift schema migration idempotently.
     * Safe to call from CLI or from public/install.php.
     *
     * @return array{ok:bool,database:string,statements_executed:int,table_count:int,tables:list<string>}
     */
    function run_migrations(?PDO $pdo = null, ?string $schemaPath = null): array
    {
        $connection = $pdo ?? db();
        $targetSchema = $schemaPath ?? (__DIR__ . '/schema.sql');

        $executed = run_schema_file($connection, $targetSchema);
        $databaseName = (string) $connection->query('SELECT DATABASE()')->fetchColumn();
        $tables = $connection->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        sort($tables);

        return [
            'ok' => true,
            'database' => $databaseName,
            'statements_executed' => $executed,
            'table_count' => count($tables),
            'tables' => array_values(array_map('strval', $tables)),
        ];
    }
}

// Run only when invoked directly from CLI (never on include/require).
$scriptFilename = $_SERVER['SCRIPT_FILENAME'] ?? '';
$isDirectCli = PHP_SAPI === 'cli'
    && $scriptFilename !== ''
    && realpath($scriptFilename) === realpath(__FILE__);

if ($isDirectCli) {
    try {
        $result = run_migrations();
        echo sprintf(
            "[OK] Migrated database '%s' (%d statements executed, %d tables present).\n",
            $result['database'],
            $result['statements_executed'],
            $result['table_count']
        );
        foreach ($result['tables'] as $table) {
            echo "  - {$table}\n";
        }
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, '[ERROR] Migration failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
}
