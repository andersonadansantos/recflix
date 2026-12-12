<?php
/**
 * Migracao idempotente: colunas de vinculo com o TVmaze em tmdb_meta.
 * Uso: php bin/migrate_tvmaze.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$columns = array_column(Db::all('SHOW COLUMNS FROM tmdb_meta'), 'Field');
if (!in_array('tvmaze_id', $columns, true)) {
    Db::q('ALTER TABLE tmdb_meta ADD COLUMN tvmaze_id INT UNSIGNED NULL AFTER manual');
}
if (!in_array('tvmaze_url', $columns, true)) {
    Db::q('ALTER TABLE tmdb_meta ADD COLUMN tvmaze_url VARCHAR(255) NULL AFTER tvmaze_id');
}
$indexes = array_column(Db::all('SHOW INDEX FROM tmdb_meta'), 'Key_name');
if (!in_array('idx_tvmaze_item', $indexes, true)) {
    Db::q('ALTER TABLE tmdb_meta ADD KEY idx_tvmaze_item (tvmaze_id)');
}

Db::q('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)', ['tvmaze_enabled', '1']);

echo "TVmaze: colunas e configuracao prontas.\n";
