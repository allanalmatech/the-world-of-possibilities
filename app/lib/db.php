<?php
/** PDO access and migrations. Every value is bound; identifiers only ever come from code. */

function db(?PDO $set = null): PDO {
    static $pdo;
    if ($set) return $pdo = $set;
    if (!$pdo) { $c = config('db'); $pdo = db_connect($c['host'], $c['name'], $c['user'], $c['pass'], (int)($c['port'] ?? 3306)); }
    return $pdo;
}
function db_connect(string $host, string $name, string $user, string $pass, int $port = 3306): PDO {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STRINGIFY_FETCHES => false]);
    $pdo->exec("SET time_zone = '+00:00', SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION', SESSION innodb_lock_wait_timeout = 10");
    $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci'); $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function val(string $sql, array $p = []) { $r = q($sql, $p)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }
function col(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(PDO::FETCH_COLUMN); }
function pairs(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(PDO::FETCH_KEY_PAIR); }
function insert(string $table, array $d): int {
    q("INSERT INTO $table (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')', array_values($d));
    return (int)db()->lastInsertId();
}
function update(string $table, array $d, string $where, array $p): int {
    return q("UPDATE $table SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . " WHERE $where", [...array_values($d), ...$p])->rowCount();
}
function marks(array $a): string { return $a ? implode(',', array_fill(0, count($a), '?')) : 'NULL'; }
/** Nested calls join the outer transaction. Deadlocks are retried from the outermost call. */
function tx(callable $fn) {
    if (db()->inTransaction()) return $fn();
    for ($try = 1; ; $try++) {
        db()->beginTransaction();
        try { $r = $fn(); db()->commit(); return $r; }
        catch (Throwable $x) {
            if (db()->inTransaction()) db()->rollBack();
            if ($x instanceof PDOException && in_array($x->errorInfo[1] ?? 0, [1213, 1205, 1020], true) && $try < 4) { usleep(random_int(20000, 90000) * $try); continue; }
            throw $x;
        }
    }
}
function is_duplicate(PDOException $x): bool { return ($x->errorInfo[1] ?? 0) === 1062; }
function paginate(string $sql, array $p, int $page, int $per): array {
    $total = (int)val("SELECT COUNT(*) FROM ($sql) c", $p);
    $pages = max(1, (int)ceil($total / $per)); $page = max(1, min($page, $pages));
    return ['rows' => rows($sql . ' LIMIT ' . $per . ' OFFSET ' . ($page - 1) * $per, $p), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

/* Migrations: each file in app/migrations runs once, in name order. MySQL commits DDL as it goes, so progress is recorded
   per statement; a run that stops half way continues from the statement that failed. */
function migration_files(): array { $f = glob(APP . '/migrations/*.sql'); sort($f); return $f; }
function pending_migrations(): array {
    q('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(100) PRIMARY KEY, done_statements INT NOT NULL DEFAULT 0, finished_at DATETIME NULL)');
    $done = col('SELECT name FROM schema_migrations WHERE finished_at IS NOT NULL');
    return array_values(array_filter(migration_files(), fn($f) => !in_array(basename($f), $done, true)));
}
function run_migrations(): array {
    if (!val("SELECT GET_LOCK('wop_migrate', 5)")) throw new UserError('Another update is running. Try again in a minute.');
    $ran = [];
    try {
        foreach (pending_migrations() as $f) {
            $name = basename($f);
            q('INSERT IGNORE INTO schema_migrations (name) VALUES (?)', [$name]);
            $done = (int)val('SELECT done_statements FROM schema_migrations WHERE name=?', [$name]);
            $sql = preg_replace('~^--.*$~m', '', file_get_contents($f));
            foreach (array_values(array_filter(array_map('trim', explode(";\n", $sql . "\n")))) as $i => $stmt) {
                if ($i < $done) continue;
                $stmt = rtrim($stmt, ';');
                if (str_starts_with($stmt, 'CREATE TABLE')) $stmt .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
                db()->exec($stmt);
                q('UPDATE schema_migrations SET done_statements=? WHERE name=?', [$i + 1, $name]);
            }
            q('UPDATE schema_migrations SET finished_at=? WHERE name=?', [now(), $name]);
            $ran[] = $name;
        }
    } finally { q("SELECT RELEASE_LOCK('wop_migrate')"); }
    return $ran;
}
