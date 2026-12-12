<?php
/**
 * Instalador do banco de dados RECFLIX.
 * Uso: php bin/install.php [email-admin] [senha-admin]
 */

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}

define('RECFLIX_ROOT', dirname(__DIR__));
require_once RECFLIX_ROOT . '/config/config.php';
$cfg = require RECFLIX_ROOT . '/config/config.php';

$host = $cfg['db']['host'];
$port = $cfg['db']['port'];
$name = $cfg['db']['name'];
$user = $cfg['db']['user'];
$pass = $cfg['db']['pass'];

echo "RECFLIX - instalacao do banco\n";

try {
    $root = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $root->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Banco '$name' disponivel.\n";
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "Erro de conexao: " . $e->getMessage() . "\n");
    exit(1);
}

$schema = [
"CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('superadmin','admin','user') NOT NULL DEFAULT 'user',
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL,
  avatar VARCHAR(40) NOT NULL DEFAULT 'red',
  is_kids TINYINT(1) NOT NULL DEFAULT 0,
  max_age VARCHAR(10) NULL,
  autoplay TINYINT(1) NOT NULL DEFAULT 1,
  preferred_quality VARCHAR(20) NOT NULL DEFAULT 'auto',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_token (token_hash),
  CONSTRAINT fk_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NULL,
  ip VARCHAR(45) NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY idx_email_time (email, created_at),
  KEY idx_ip_time (ip, created_at)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) PRIMARY KEY,
  v TEXT NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS m3u_lists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  url VARCHAR(2000) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  priority INT NOT NULL DEFAULT 100,
  interval_hours INT NOT NULL DEFAULT 12,
  last_sync_at DATETIME NULL,
  last_status VARCHAR(30) NULL,
  last_error TEXT NULL,
  contents_count INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('movie','series','live') NOT NULL,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(150) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  is_custom TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_type_slug (type, slug)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS contents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  type ENUM('movie','series','live') NOT NULL,
  name VARCHAR(255) NOT NULL,
  sort_name VARCHAR(255) NOT NULL,
  normalized VARCHAR(255) NOT NULL,
  description TEXT NULL,
  year SMALLINT NULL,
  genre VARCHAR(100) NULL,
  age_rating VARCHAR(10) NULL,
  poster VARCHAR(1500) NULL,
  backdrop VARCHAR(1500) NULL,
  stream_url VARCHAR(2000) NULL,
  tvg_id VARCHAR(190) NULL,
  group_title VARCHAR(190) NULL,
  category_id INT UNSIGNED NULL,
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  manual_locked TINYINT(1) NOT NULL DEFAULT 0,
  season_count INT NOT NULL DEFAULT 0,
  episode_count INT NOT NULL DEFAULT 0,
  views_count INT UNSIGNED NOT NULL DEFAULT 0,
  dedupe_key CHAR(32) NOT NULL,
  source_list_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_type_status (type, status),
  KEY idx_dedupe (dedupe_key),
  KEY idx_norm (normalized(191)),
  KEY idx_category (category_id),
  KEY idx_sort (type, sort_name),
  KEY idx_views (type, views_count),
  KEY idx_source (source_list_id),
  CONSTRAINT fk_contents_source FOREIGN KEY (source_list_id) REFERENCES m3u_lists(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS episodes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  series_id INT UNSIGNED NOT NULL,
  season SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  episode SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  name VARCHAR(255) NOT NULL,
  description TEXT NULL,
  still VARCHAR(1500) NULL,
  stream_url VARCHAR(2000) NULL,
  duration INT NULL,
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  manual_locked TINYINT(1) NOT NULL DEFAULT 0,
  dedupe_key CHAR(32) NOT NULL,
  source_list_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_series_se (series_id, season, episode),
  KEY idx_series (series_id),
  KEY idx_dedupe_ep (dedupe_key),
  CONSTRAINT fk_ep_series FOREIGN KEY (series_id) REFERENCES contents(id) ON DELETE CASCADE,
  CONSTRAINT fk_ep_source FOREIGN KEY (source_list_id) REFERENCES m3u_lists(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS content_sources (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  content_id INT UNSIGNED NOT NULL,
  episode_id INT UNSIGNED NULL,
  list_id INT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL,
  stream_url VARCHAR(2000) NOT NULL,
  tvg_id VARCHAR(190) NULL,
  group_title VARCHAR(190) NULL,
  dedupe_key CHAR(32) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_src (list_id, dedupe_key),
  KEY idx_list_active (list_id, is_active),
  KEY idx_content (content_id),
  KEY idx_episode (episode_id),
  CONSTRAINT fk_src_content FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE,
  CONSTRAINT fk_src_list FOREIGN KEY (list_id) REFERENCES m3u_lists(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS sync_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  list_id INT UNSIGNED NULL,
  mode ENUM('manual','automatic','paste') NOT NULL DEFAULT 'manual',
  status ENUM('queued','running','success','error') NOT NULL DEFAULT 'queued',
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  found INT NOT NULL DEFAULT 0,
  added INT NOT NULL DEFAULT 0,
  updated INT NOT NULL DEFAULT 0,
  errors INT NOT NULL DEFAULT 0,
  message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_list (list_id),
  CONSTRAINT fk_runs_list FOREIGN KEY (list_id) REFERENCES m3u_lists(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS error_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  list_id INT UNSIGNED NULL,
  level ENUM('info','warning','error') NOT NULL DEFAULT 'error',
  message VARCHAR(1000) NOT NULL,
  context TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_list_time (list_id, created_at)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  description VARCHAR(500) NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  period_days INT NOT NULL DEFAULT 0,
  benefits TEXT NULL,
  show_ads TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 50,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_plan_code (code)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  status ENUM('pending','active','expired','canceled') NOT NULL DEFAULT 'pending',
  started_at DATETIME NULL,
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  KEY idx_plan (plan_id),
  KEY idx_status (status),
  CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS content_views (
  content_id INT UNSIGNED NOT NULL,
  profile_id INT UNSIGNED NOT NULL,
  view_date DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (content_id, profile_id, view_date),
  KEY idx_date (view_date),
  CONSTRAINT fk_view_content FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE,
  CONSTRAINT fk_view_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS favorites (
  profile_id INT UNSIGNED NOT NULL,
  content_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (profile_id, content_id),
  KEY idx_content (content_id),
  CONSTRAINT fk_fav_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_fav_content FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS history (
  profile_id INT UNSIGNED NOT NULL,
  content_id INT UNSIGNED NOT NULL,
  episode_id INT UNSIGNED NULL,
  position INT NOT NULL DEFAULT 0,
  duration INT NOT NULL DEFAULT 0,
  completed TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (profile_id, content_id),
  KEY idx_profile_time (profile_id, updated_at),
  CONSTRAINT fk_hist_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_content FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE
) ENGINE=InnoDB",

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

foreach ($schema as $sql) {
    $pdo->exec($sql);
    $tbl = preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m) ? $m[1] : '?';
    echo "Tabela $tbl OK.\n";
}

// Configuracoes iniciais (nao sobrescreve valores existentes)
$defaults = [
    'site_name' => 'RECFLIX',
    'kids_max_age' => 'L',
    'auto_sync_enabled' => '1',
    'default_interval_hours' => '12',
];
$defaults += [
    'ads_enabled' => '1',
    'admob_app_id' => '',
    'admob_client_id' => '',
    'admob_banner_id' => '',
    'admob_interstitial_id' => '',
    'ad_video_url' => '',
    'ad_image_url' => '',
    'ad_click_url' => '',
    'ad_skip_seconds' => '5',
    'tmdb_token' => '',
    'tmdb_enabled' => '1',
    'tmdb_auto_sync' => '0',
    'tmdb_language' => 'pt-BR',
    'tmdb_cache_days' => '30',
    'tmdb_auto_interval_minutes' => '15',
    'tvmaze_enabled' => '1',
];
$ins = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?,?)');
foreach ($defaults as $k => $v) {
    $ins->execute([$k, $v]);
}
echo "Configuracoes iniciais OK.\n";

$planSeed = $pdo->prepare('INSERT IGNORE INTO plans (code, name, description, price, period_days, benefits, show_ads, is_active, sort) VALUES (?,?,?,?,?,?,?,?,?)');
$plans = [
    ['free', 'Gratuito', 'Acesso ao catalogo com anuncios antes da reproducao.', 0, 0, "Acesso a filmes, series e canais ao vivo\nAnuncio antes da reproducao\n1 perfil", 1, 1, 10],
    ['monthly', 'Mensal', 'Assinatura mensal sem anuncios.', 29.90, 30, "Catalogo completo sem anuncios\nReproducao em qualquer dispositivo\nSuporte por e-mail\nPerfis ilimitados", 0, 1, 20],
    ['semiannual', 'Semestral', 'Assinatura de seis meses sem anuncios.', 149.90, 180, "Catalogo completo sem anuncios\nEconomia em relacao ao mensal\nReproducao em qualquer dispositivo\nPerfis ilimitados", 0, 1, 30],
    ['annual', 'Anual', 'Assinatura anual sem anuncios.', 249.90, 365, "Catalogo completo sem anuncios\nMelhor preco por mes\nReproducao em qualquer dispositivo\nPerfis ilimitados", 0, 1, 40],
];
foreach ($plans as $p) {
    $planSeed->execute($p);
}
echo "Planos iniciais OK.\n";

// Superadministrador
$email = strtolower(trim($argv[1] ?? 'admin@recflix.local'));
$password = $argv[2] ?? 'Recflix@2026';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "E-mail invalido.\n");
    exit(1);
}
$exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$exists->execute([$email]);
if ($exists->fetch()) {
    echo "Usuario $email ja existe (senha nao alterada).\n";
} else {
    $st = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, status) VALUES ('Administrador', ?, ?, 'superadmin', 'active')");
    $st->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
    $uid = (int) $pdo->lastInsertId();
    $st = $pdo->prepare("INSERT INTO profiles (user_id, name, avatar) VALUES (?, 'Principal', 'red')");
    $st->execute([$uid]);
    echo "Superadministrador criado: $email / $password\n";
    echo "Troque a senha apos o primeiro acesso.\n";
}

foreach ([RECFLIX_ROOT . '/storage', RECFLIX_ROOT . '/storage/logs', RECFLIX_ROOT . '/storage/locks'] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

echo "Instalacao concluida.\n";
