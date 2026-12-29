<?php
/** One ZIP holding the database, images and digital files. The encryption key and database password are left out on purpose. */
const BACKUP_SKIP_ROWS = ['rate_limits', 'auth_tokens'];
function sql_dump(string $file): void {
    $out = gzopen($file, 'wb6'); gzwrite($out, "-- WOP backup " . APP_VERSION . ' ' . now() . "\nSET FOREIGN_KEY_CHECKS=0;\n");
    db()->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ'); db()->beginTransaction();
    try {
        foreach (col("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name") as $t) {
            gzwrite($out, "DROP TABLE IF EXISTS `$t`;\n" . str_replace("\n", ' ', row("SHOW CREATE TABLE `$t`")['Create Table']) . ";\n");
            if (in_array($t, BACKUP_SKIP_ROWS, true)) continue;
            $keys = col("SELECT column_name FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name=? AND constraint_name='PRIMARY' ORDER BY ordinal_position", [$t]); $off = 0;
            do {
                $rs = q("SELECT * FROM `$t` ORDER BY " . implode(',', array_map(fn($k) => "`$k`", $keys)) . " LIMIT 500 OFFSET $off")->fetchAll(); $off += 500; $buf = [];
                foreach ($rs as $r) $buf[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? $v : str_replace(["\n", "\r"], ['\n', '\r'], db()->quote((string)$v))), $r)) . ')';
                foreach (array_chunk($buf, 50) as $c) gzwrite($out, "INSERT INTO `$t` (`" . implode('`,`', array_keys($rs[0])) . '`) VALUES ' . implode(',', $c) . ";\n");
            } while (count($rs) === 500);
        }
    } finally { db()->rollBack(); db()->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED'); gzclose($out); }
}
function backup_make(): string {
    if (!class_exists('ZipArchive')) throw new UserError('This hosting account needs the PHP zip extension for backups. Use the cPanel Backup tool instead.');
    @set_time_limit(280);
    $dir = storage_path('backups'); if (!is_dir($dir)) mkdir($dir, 0700, true);
    $bytes = 0; $files = [];
    foreach (['uploads' => ROOT . '/uploads', 'digital' => storage_path('digital')] as $pre => $d) if (is_dir($d)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile() && $f->getFilename() !== '.htaccess') { $files[$pre . '/' . substr($f->getPathname(), strlen($d) + 1)] = $f->getPathname(); $bytes += $f->getSize(); }
    if (@disk_free_space($dir) && disk_free_space($dir) < $bytes * 1.2 + 50e6) throw new UserError('There is not enough free disk space for a backup.');
    $name = 'backup-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)); $sql = "$dir/$name.sql.gz"; sql_dump($sql);
    $z = new ZipArchive; if ($z->open("$dir/$name.part", ZipArchive::CREATE) !== true) throw new RuntimeException('Cannot write the backup');
    $z->addFile($sql, 'database.sql.gz'); $z->addFromString('about.json', j(['version' => APP_VERSION, 'made' => now(), 'base_url' => config('base_url'), 'files' => count($files)]));
    foreach ($files as $k => $f) { $z->addFile($f, $k); $z->setCompressionName($k, ZipArchive::CM_STORE); }
    if (!$z->close()) throw new RuntimeException('The backup could not be completed.');
    unlink($sql); rename("$dir/$name.part", "$dir/$name.zip"); audit('backup', 'backup', '', $name);
    return "$name.zip";
}
function backup_files(): array { $f = glob(storage_path('backups/backup-*.zip')) ?: []; rsort($f); return $f; }
/** Loads a backup into the connected, empty database. Used by the installer only. */
function backup_restore(string $zip): void {
    @set_time_limit(280);
    $z = new ZipArchive; if ($z->open($zip) !== true || $z->locateName('database.sql.gz') === false) throw new UserError('That file is not a backup from this website.');
    $tmp = storage_path('tmp'); if (!is_dir($tmp)) mkdir($tmp, 0700, true);
    $z->extractTo($tmp, 'database.sql.gz'); $in = gzopen("$tmp/database.sql.gz", 'rb'); $stmt = '';
    while (($line = gzgets($in)) !== false) { if (str_starts_with($line, '--')) continue; $stmt .= $line; if (str_ends_with($line, ";\n")) { db()->exec(rtrim($stmt, ";\n")); $stmt = ''; } }
    gzclose($in); unlink("$tmp/database.sql.gz"); db()->exec('SET FOREIGN_KEY_CHECKS=1');
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = $z->getNameIndex($i);
        if (!preg_match('~^(uploads/\d{4}/[a-f0-9]+-(\d+|share)\.(webp|png|jpg)|digital/[a-f0-9]+\.bin)$~', $n)) continue;
        $to = str_starts_with($n, 'uploads/') ? ROOT . "/$n" : storage_path($n);
        if (!is_dir(dirname($to))) mkdir(dirname($to), 0755, true);
        copy("zip://$zip#$n", $to);
    }
    $z->close();
}
