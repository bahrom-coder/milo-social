<?php
declare(strict_types=1);

/**
 * Schema Sync (MySQL 5.7+ / 8.0+ / MariaDB 10.3+)
 * Mavjud ma'lumotlar bazasini schema.sql bilan sinxronlashtiradi:
 * - yetishmayotgan jadvallarni CREATE TABLE IF NOT EXISTS orqali qo'shadi
 * - mavjud jadvallardagi yetishmayotgan ustunlarni INFORMATION_SCHEMA tekshiruvi bilan qo'shadi
 * - kengaygan ENUM ro'yxatlarini xavfsiz yangilaydi
 */

function parseEnumLiterals(string $enumTypeDef): array
{
    if (!preg_match('/^enum\s*\((.*)\)/i', trim($enumTypeDef), $m)) {
        return [];
    }
    if (!preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $m[1], $vals)) {
        return [];
    }
    return array_map(static fn (string $v): string => str_replace(["\\'", "\\\\"], ["'", "\\"], $v), $vals[1]);
}

function ensureSchemaSynced(PDO $pdo, ?string $schemaPath = null): array
{
    $path = $schemaPath ?? (__DIR__ . '/schema.sql');
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException('Schema fayli topilmadi: ' . $path);
    }

    $rawSql = (string) file_get_contents($path);
    $lines  = preg_split('/\r\n|\r|\n/', $rawSql) ?: [];
    $cleanLines = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $cleanLines[] = $line;
    }
    $cleanSql = implode("\n", $cleanLines);

    $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName === '') {
        throw new RuntimeException('Faol ma\'lumotlar bazasi tanlanmagan');
    }

    $report = [
        'database'       => $dbName,
        'created_tables' => [],
        'added_columns'  => [],
        'updated_enums'  => [],
    ];

    $tablesStmt = $pdo->prepare(
        'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = :db'
    );
    $tablesStmt->execute([':db' => $dbName]);
    $existingTables = array_flip(array_map('strtolower', $tablesStmt->fetchAll(PDO::FETCH_COLUMN)));

    $colsStmt = $pdo->prepare(
        'SELECT COLUMN_NAME, COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl'
    );

    if (!preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`([a-zA-Z0-9_]+)`\s*\((.*?)\)\s*ENGINE\s*=[^;]*;/is', $cleanSql, $matches, PREG_SET_ORDER)) {
        return $report;
    }

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($matches as $m) {
            $createStmt = $m[0];
            $table      = $m[1];
            $body       = $m[2];
            $tableKey   = strtolower($table);

            if (!isset($existingTables[$tableKey])) {
                $pdo->exec($createStmt);
                $existingTables[$tableKey] = true;
                $report['created_tables'][] = $table;
                continue;
            }

            $colsStmt->execute([':db' => $dbName, ':tbl' => $table]);
            $existingCols = [];
            foreach ($colsStmt->fetchAll() as $colRow) {
                $existingCols[strtolower((string) $colRow['COLUMN_NAME'])] = (string) $colRow['COLUMN_TYPE'];
            }

            $bodyLines = preg_split('/\r\n|\r|\n/', $body) ?: [];
            foreach ($bodyLines as $bLine) {
                $trimmed = rtrim(trim($bLine), ',');
                if ($trimmed === '' || $trimmed[0] !== '`') {
                    continue;
                }
                if (!preg_match('/^`([a-zA-Z0-9_]+)`\s+(.+)$/', $trimmed, $cm)) {
                    continue;
                }
                $colName = $cm[1];
                $colDef  = $cm[2];
                $colKey  = strtolower($colName);

                if (!isset($existingCols[$colKey])) {
                    try {
                        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$colName}` {$colDef}");
                        $existingCols[$colKey] = $colDef;
                        $report['added_columns'][] = "{$table}.{$colName}";
                    } catch (PDOException $addEx) {
                        error_log("Schema sync ADD COLUMN failed ({$table}.{$colName}): " . $addEx->getMessage());
                    }
                    continue;
                }

                if (preg_match('/^ENUM\s*\(/i', $colDef)) {
                    $oldVals = parseEnumLiterals($existingCols[$colKey]);
                    $newVals = parseEnumLiterals($colDef);
                    if ($oldVals !== [] && $newVals !== [] && array_diff($oldVals, $newVals) === [] && count(array_diff($newVals, $oldVals)) > 0) {
                        try {
                            $pdo->exec("ALTER TABLE `{$table}` MODIFY COLUMN `{$colName}` {$colDef}");
                            $report['updated_enums'][] = "{$table}.{$colName}";
                        } catch (PDOException $modEx) {
                            error_log("Schema sync MODIFY ENUM failed ({$table}.{$colName}): " . $modEx->getMessage());
                        }
                    }
                }
            }
        }

        if (preg_match_all('/INSERT\s+IGNORE\s+INTO\s+`site_settings`[^;]+;/is', $cleanSql, $seedMatches)) {
            foreach ($seedMatches[0] as $seedSql) {
                try {
                    $pdo->exec($seedSql);
                } catch (PDOException $seedEx) {
                    error_log('Schema sync seed warning: ' . $seedEx->getMessage());
                }
            }
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    return $report;
}
