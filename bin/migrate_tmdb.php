<?php
/**
 * Migracao idempotente: tabelas de cache do TMDB e configuracoes iniciais.
 * Uso: php bin/migrate_tmdb.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$sql = [
    "CREATE TABLE IF NOT EXISTS tmdb_meta (
      content_id INT UNSIGNED PRIMARY KEY,
      tmdb_id INT UNSIGNED NOT NULL,
      media_type ENUM('movie','tv') NOT NULL,
      title VARCHAR(255) NULL,
      original_title VARCHAR(255) NULL,
      overview TEXT NULL,
      release_date VARCHAR(20) NULL,
      year SMALLINT NULL,
      runtime INT NULL,
      genres VARCHAR(255) NULL,
      vote_average DECIMAL(3,1) NULL,
      vote_count INT NULL,
      original_language VARCHAR(10) NULL,
      origin_country VARCHAR(120) NULL,
      status VARCHAR(60) NULL,
      age_rating VARCHAR(10) NULL,
      poster_path VARCHAR(255) NULL,
      backdrop_path VARCHAR(255) NULL,
      confidence DECIMAL(4,3) NOT NULL DEFAULT 0,
      manual TINYINT(1) NOT NULL DEFAULT 0,
      tvmaze_id INT UNSIGNED NULL,
      tvmaze_url VARCHAR(255) NULL,
      payload LONGTEXT NULL,
      matched_at DATETIME NULL,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      KEY idx_tmdb_item (tmdb_id, media_type),
      KEY idx_tvmaze_item (tvmaze_id),
      CONSTRAINT fk_tmdb_content FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS tmdb_errors (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      content_id INT UNSIGNED NULL,
      message VARCHAR(500) NOT NULL,
      created_at DATETIME NOT NULL,
      KEY idx_content (content_id),
      KEY idx_time (created_at)
    ) ENGINE=InnoDB",
];

foreach ($sql as $statement) {
    Db::q($statement);
}

$defaults = [
    'tmdb_token' => '',
    'tmdb_enabled' => '1',
    'tmdb_auto_sync' => '0',
    'tmdb_language' => 'pt-BR',
    'tmdb_cache_days' => '30',
    'tmdb_auto_interval_minutes' => '15',
    'tvmaze_enabled' => '1',
];
foreach ($defaults as $key => $value) {
    Db::q('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)', [$key, $value]);
}

echo "TMDB: tabelas e configuracoes prontas.\n";
