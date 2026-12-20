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
  privacy_accepted_at DATETIME NULL,
  privacy_version VARCHAR(40) NULL,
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

"CREATE TABLE IF NOT EXISTS push_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  profile_id INT UNSIGNED NULL,
  token VARCHAR(512) NOT NULL,
  platform VARCHAR(20) NOT NULL DEFAULT 'android',
  app_version VARCHAR(40) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  last_seen_at DATETIME NULL,
  UNIQUE KEY uq_token (token(191)),
  KEY idx_user (user_id),
  KEY idx_profile (profile_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

"CREATE TABLE IF NOT EXISTS push_send_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_key VARCHAR(255) NOT NULL,
  user_id INT UNSIGNED NULL,
  token VARCHAR(512) NOT NULL,
  content_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  sent_at DATETIME NOT NULL,
  KEY idx_day_user (day, user_key),
  KEY idx_user_day (user_key, day),
  KEY idx_token (token(191)),
  KEY idx_content (content_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

"CREATE TABLE IF NOT EXISTS m3u_lists (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  url VARCHAR(2000) NOT NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  priority INT NOT NULL DEFAULT 100,
  is_server TINYINT(1) NOT NULL DEFAULT 0,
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
  release_date VARCHAR(20) NULL,
  genre VARCHAR(100) NULL,
  age_rating VARCHAR(10) NULL,
  poster VARCHAR(1500) NULL,
  backdrop VARCHAR(1500) NULL,
  stream_url VARCHAR(2000) NULL,
  tvg_id VARCHAR(190) NULL,
  group_title VARCHAR(190) NULL,
  platform VARCHAR(60) NULL,
  category_id INT UNSIGNED NULL,
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  manual_locked TINYINT(1) NOT NULL DEFAULT 0,
  season_count INT NOT NULL DEFAULT 0,
  episode_count INT NOT NULL DEFAULT 0,
  views_count INT UNSIGNED NOT NULL DEFAULT 0,
  is_adult TINYINT(1) NOT NULL DEFAULT 0,
  tmdb_id INT UNSIGNED NULL,
  content_kind VARCHAR(20) NULL,
  original_name VARCHAR(255) NULL,
  original_language VARCHAR(10) NULL,
  vote_average DECIMAL(3,1) NULL,
  source_provider VARCHAR(40) NULL,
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
  KEY idx_active_group (is_active, content_id, group_title),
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
  heartbeat_at DATETIME NULL,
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

"CREATE TABLE IF NOT EXISTS error_reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(120) NOT NULL,
  user_email VARCHAR(190) NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  KEY idx_created (created_at),
  CONSTRAINT fk_er_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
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
  user_id INT UNSIGNED NULL,
  plan_id INT UNSIGNED NOT NULL,
  status ENUM('pending','active','expired','canceled') NOT NULL DEFAULT 'pending',
  gateway VARCHAR(20) NOT NULL DEFAULT 'site',
  gateway_subscription_id VARCHAR(190) NULL,
  auto_renew TINYINT(1) NULL,
  started_at DATETIME NULL,
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  KEY idx_plan (plan_id),
  KEY idx_status (status),
  CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_sub_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  plan_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  mp_payment_id VARCHAR(64) NULL,
  external_reference VARCHAR(120) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'pending',
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency VARCHAR(8) NOT NULL DEFAULT 'BRL',
  payment_method VARCHAR(40) NULL,
  gateway VARCHAR(20) NOT NULL DEFAULT 'mercadopago',
  environment VARCHAR(10) NOT NULL DEFAULT 'test',
  raw_payload LONGTEXT NULL,
  processed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mp_payment (mp_payment_id),
  KEY idx_user (user_id),
  KEY idx_plan (plan_id),
  KEY idx_status (status),
  KEY idx_external (external_reference),
  KEY fk_pay_sub (subscription_id),
  CONSTRAINT fk_pay_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_pay_sub FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE SET NULL,
  CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  admin_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity VARCHAR(40) NULL,
  entity_id INT UNSIGNED NULL,
  details TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_entity (entity, entity_id),
  KEY idx_admin (admin_id)
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS privacy_acceptances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  policy_version VARCHAR(40) NOT NULL,
  accepted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  source VARCHAR(40) NOT NULL DEFAULT 'register',
  KEY idx_user (user_id),
  KEY idx_version (policy_version),
  CONSTRAINT fk_pa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS account_deletion_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  email VARCHAR(190) NULL,
  status ENUM('received','processing','completed','partial_retention','failed') NOT NULL DEFAULT 'received',
  reason TEXT NULL,
  request_source VARCHAR(40) NOT NULL DEFAULT 'account',
  token_hash CHAR(64) NULL,
  expires_at DATETIME NULL,
  retention_notes TEXT NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_user (user_id),
  KEY idx_status (status),
  KEY idx_token (token_hash),
  CONSTRAINT fk_adr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS google_play_products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NULL,
  product_id VARCHAR(190) NOT NULL,
  base_plan_id VARCHAR(190) NULL,
  offer_id VARCHAR(190) NULL,
  billing_period VARCHAR(40) NULL,
  reference_price DECIMAL(10,2) NULL,
  description VARCHAR(500) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 50,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_product (product_id, base_plan_id),
  KEY idx_plan (plan_id),
  CONSTRAINT fk_gpp_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS google_play_purchases (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  subscription_id INT UNSIGNED NULL,
  purchase_token VARCHAR(512) NOT NULL,
  product_id VARCHAR(190) NOT NULL,
  base_plan_id VARCHAR(190) NULL,
  google_order_id VARCHAR(190) NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'pending',
  purchase_state INT NULL,
  auto_renewing TINYINT(1) NULL,
  start_time DATETIME NULL,
  expiry_time DATETIME NULL,
  next_renewal_time DATETIME NULL,
  canceled_at DATETIME NULL,
  raw_payload LONGTEXT NULL,
  validated_at DATETIME NULL,
  validation_status VARCHAR(40) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_token (purchase_token(191)),
  KEY idx_user (user_id),
  KEY idx_product (product_id),
  CONSTRAINT fk_gppur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_gppur_sub FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE SET NULL
) ENGINE=InnoDB",

"CREATE TABLE IF NOT EXISTS google_play_notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id VARCHAR(190) NOT NULL,
  notification_type INT NULL,
  purchase_token VARCHAR(512) NULL,
  subscription_id VARCHAR(190) NULL,
  payload LONGTEXT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'received',
  error TEXT NULL,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  UNIQUE KEY uq_msg (message_id)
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
    'ads_provider' => 'hilltopads',
    'adsense_client_id' => '',
    'adsense_auto_code' => '',
    'adsense_banner_code' => '',
    'adsense_footer_code' => '',
    'adsense_in_article_code' => '',
    'adsterra_banner_code' => '',
    'adsterra_footer_code' => '',
    'hilltopads_banner_code' => '',
    'hilltopads_footer_code' => '',
    'hilltopads_mobile_banner_code' => '',
    'adsterra_popunder_code' => '',
    'adsterra_social_bar_code' => '',
    'adsterra_native_code' => '',
    'adsterra_smart_link_url' => '',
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
    'google_login_enabled' => '0',
    'google_client_id' => '',
    'facebook_login_enabled' => '1',
    'facebook_app_id' => '',
    'facebook_app_secret' => '',
    'privacy_version' => '1.0',
    'privacy_app_name' => 'RECFLIX',
    'privacy_company_name' => '',
    'privacy_contact_email' => '',
    'privacy_privacy_email' => '',
    'gp_billing_enabled' => '0',
    'gp_package_name' => '',
    'gp_project_id' => '',
    'gp_service_account_json' => '',
    'gp_rtdn_topic' => '',
    'gp_status' => 'not_configured',
    'fcm_project_id' => 'recflix-52265',
    'fcm_service_account_json' => '',
    'fcm_enabled' => '0',
];
$ins = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?,?)');
foreach ($defaults as $k => $v) {
    $ins->execute([$k, $v]);
}
echo "Configuracoes iniciais OK.\n";

$planSeed = $pdo->prepare('INSERT IGNORE INTO plans (code, name, description, price, period_days, benefits, show_ads, is_active, sort) VALUES (?,?,?,?,?,?,?,?,?)');
$plans = [
    ['free', 'Gratis', 'Acesso ao catalogo com anuncios antes da reproducao.', 0, 0, "Acesso a filmes, series e canais ao vivo\nCom anuncio\n1 perfil", 1, 1, 10],
    ['monthly', 'Mensal', 'Assinatura mensal sem anuncios.', 15.00, 30, "Catalogo completo sem anuncios\nReproducao em qualquer dispositivo\n2 perfis", 0, 1, 20],
    ['semiannual', 'Semestral', 'Assinatura de seis meses sem anuncios.', 75.00, 180, "Catalogo completo sem anuncios\nEconomia em relacao ao mensal\nReproducao em qualquer dispositivo\n5 Perfis", 0, 1, 30],
    ['annual', 'Anual', 'Assinatura anual sem anuncios.', 150.00, 365, "Catalogo completo sem anuncios\nMelhor preco por mes\nReproducao em qualquer dispositivo\n10 Perfis", 0, 1, 40],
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
