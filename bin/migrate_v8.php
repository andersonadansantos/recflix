<?php
/**
 * Migracao v8 - consolida o schema das features novas e normaliza dados.
 * Segura para executar mais de uma vez.
 * Uso: php bin/migrate_v8.php
 */

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}

define('RECFLIX_ROOT', dirname(__DIR__));
$cfg = require RECFLIX_ROOT . '/config/config.php';
$db = $cfg['db'];

try {
    $pdo = new PDO(
        "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
        $db['user'],
        $db['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    fwrite(STDERR, "Erro de conexao: " . $e->getMessage() . "\n");
    exit(1);
}

function v8_hasTable(PDO $pdo, string $table): bool
{
    $st = $pdo->prepare('SHOW TABLES LIKE ?');
    $st->execute([$table]);
    return (bool) $st->fetch();
}

function v8_hasColumn(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$column]);
    return (bool) $st->fetch();
}

function v8_hasIndex(PDO $pdo, string $table, string $index): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
    $st->execute([$table, $index]);
    return (int) $st->fetchColumn() > 0;
}

function v8_addColumn(PDO $pdo, string $table, string $column, string $ddl): void
{
    if (v8_hasColumn($pdo, $table, $column)) {
        echo "Coluna $table.$column ja existe.\n";
        return;
    }
    $pdo->exec("ALTER TABLE `$table` ADD COLUMN $ddl");
    echo "Coluna $table.$column criada.\n";
}

// ---------------- Colunas ----------------
if (v8_hasTable($pdo, 'users')) {
    v8_addColumn($pdo, 'users', 'privacy_accepted_at', 'privacy_accepted_at DATETIME NULL');
    v8_addColumn($pdo, 'users', 'privacy_version', 'privacy_version VARCHAR(40) NULL');
}
if (v8_hasTable($pdo, 'm3u_lists')) {
    v8_addColumn($pdo, 'm3u_lists', 'is_server', 'is_server TINYINT(1) NOT NULL DEFAULT 0');
}
if (v8_hasTable($pdo, 'sync_runs')) {
    v8_addColumn($pdo, 'sync_runs', 'heartbeat_at', 'heartbeat_at DATETIME NULL');
}
if (v8_hasTable($pdo, 'contents')) {
    v8_addColumn($pdo, 'contents', 'is_adult', 'is_adult TINYINT(1) NOT NULL DEFAULT 0');
    v8_addColumn($pdo, 'contents', 'release_date', 'release_date VARCHAR(20) NULL');
    v8_addColumn($pdo, 'contents', 'platform', 'platform VARCHAR(60) NULL');
    if (!v8_hasIndex($pdo, 'contents', 'idx_adult_type')) {
        $pdo->exec('ALTER TABLE contents ADD KEY idx_adult_type (is_adult, type, status)');
        echo "Indice contents.idx_adult_type criado.\n";
    }
}
if (v8_hasTable($pdo, 'subscriptions')) {
    v8_addColumn($pdo, 'subscriptions', 'gateway', "gateway VARCHAR(20) NOT NULL DEFAULT 'site'");
    v8_addColumn($pdo, 'subscriptions', 'gateway_subscription_id', 'gateway_subscription_id VARCHAR(190) NULL');
    v8_addColumn($pdo, 'subscriptions', 'auto_renew', 'auto_renew TINYINT(1) NULL');
}

// ---------------- Tabelas ----------------
$tables = [
'CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  plan_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  mp_payment_id VARCHAR(64) NULL,
  external_reference VARCHAR(120) NULL,
  status VARCHAR(30) NOT NULL DEFAULT \'pending\',
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency VARCHAR(8) NOT NULL DEFAULT \'BRL\',
  payment_method VARCHAR(40) NULL,
  gateway VARCHAR(20) NOT NULL DEFAULT \'mercadopago\',
  environment VARCHAR(10) NOT NULL DEFAULT \'test\',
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
) ENGINE=InnoDB',

'CREATE TABLE IF NOT EXISTS audit_log (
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
) ENGINE=InnoDB',

'CREATE TABLE IF NOT EXISTS privacy_acceptances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  policy_version VARCHAR(40) NOT NULL,
  accepted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  source VARCHAR(40) NOT NULL DEFAULT \'register\',
  KEY idx_user (user_id),
  KEY idx_version (policy_version),
  CONSTRAINT fk_pa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB',

'CREATE TABLE IF NOT EXISTS account_deletion_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  email VARCHAR(190) NULL,
  status ENUM(\'received\',\'processing\',\'completed\',\'partial_retention\',\'failed\') NOT NULL DEFAULT \'received\',
  reason TEXT NULL,
  request_source VARCHAR(40) NOT NULL DEFAULT \'account\',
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
) ENGINE=InnoDB',

'CREATE TABLE IF NOT EXISTS google_play_products (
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
) ENGINE=InnoDB',

'CREATE TABLE IF NOT EXISTS google_play_purchases (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  subscription_id INT UNSIGNED NULL,
  purchase_token VARCHAR(512) NOT NULL,
  product_id VARCHAR(190) NOT NULL,
  base_plan_id VARCHAR(190) NULL,
  google_order_id VARCHAR(190) NULL,
  status VARCHAR(40) NOT NULL DEFAULT \'pending\',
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
) ENGINE=InnoDB',

'CREATE TABLE IF NOT EXISTS google_play_notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  message_id VARCHAR(190) NOT NULL,
  notification_type INT NULL,
  purchase_token VARCHAR(512) NULL,
  subscription_id VARCHAR(190) NULL,
  payload LONGTEXT NULL,
  status VARCHAR(40) NOT NULL DEFAULT \'received\',
  error TEXT NULL,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  UNIQUE KEY uq_msg (message_id)
) ENGINE=InnoDB',
];

foreach ($tables as $sql) {
    $pdo->exec($sql);
    $name = preg_match('/CREATE TABLE IF NOT EXISTS (\w+)/', $sql, $m) ? $m[1] : '?';
    echo "Tabela $name OK.\n";
}

// ---------------- FKs que precisam permitir exclusao de usuario ----------------
foreach ([
    ['payments', 'fk_pay_user', "ALTER TABLE payments DROP FOREIGN KEY fk_pay_user", "ALTER TABLE payments MODIFY user_id INT UNSIGNED NULL", "ALTER TABLE payments ADD CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL"],
    ['subscriptions', 'fk_sub_user', "ALTER TABLE subscriptions DROP FOREIGN KEY fk_sub_user", "ALTER TABLE subscriptions MODIFY user_id INT UNSIGNED NULL", "ALTER TABLE subscriptions ADD CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL"],
] as [$table, $fk, $drop, $modify, $add]) {
    if (!v8_hasTable($pdo, $table)) {
        continue;
    }
    try {
        $pdo->exec($drop);
    } catch (Throwable $e) {
        // FK pode nao existir com esse nome.
    }
    try {
        $pdo->exec($modify);
    } catch (Throwable $e) {
        // ignore
    }
    try {
        $pdo->exec($add);
    } catch (Throwable $e) {
        // ignore
    }
}

// ---------------- Configuracoes padrao ----------------
$defaults = [
    'privacy_version' => '1.0',
    'privacy_app_name' => 'RECFLIX',
    'privacy_company_name' => '',
    'privacy_contact_email' => '',
    'privacy_privacy_email' => '',
    'privacy_address' => '',
    'privacy_published_at' => '',
    'privacy_updated_at' => '',
    'google_login_enabled' => '0',
    'google_client_id' => '',
    'facebook_login_enabled' => '1',
    'facebook_app_id' => '',
    'facebook_app_secret' => '',
    'gp_billing_enabled' => '0',
    'gp_app_name' => 'RECFLIX',
    'gp_package_name' => '',
    'gp_project_id' => '',
    'gp_service_account_json' => '',
    'gp_rtdn_topic' => '',
    'gp_last_communication' => '',
    'gp_last_test_result' => '',
    'gp_last_error' => '',
    'gp_status' => 'not_configured',
];
$ins = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?,?)');
foreach ($defaults as $k => $v) {
    $ins->execute([$k, $v]);
}
echo "Configuracoes padrao OK.\n";

// ---------------- Normalizacao de conteudo adulto ----------------
$ascii = static function (string $text): string {
    $text = mb_strtolower($text, 'UTF-8');
    if (function_exists('transliterator_transliterate')) {
        $converted = transliterator_transliterate('Any-Latin; Latin-ASCII;', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    } else {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($converted) && $converted !== '') {
            $text = $converted;
        }
    }
    $text = strtolower($text);
    return (string) preg_replace('/[^a-z0-9]+/', ' ', $text);
};

if (v8_hasTable($pdo, 'contents') && v8_hasColumn($pdo, 'contents', 'is_adult')) {
    $terms = [
        'porn', 'porno', 'pornograf', 'xxx', 'adult', 'sexo', 'erot', 'nude', 'nsfw',
        'xvideos', 'pornhub', 'xhamster', 'redtube', 'onlyfans', 'hentai', 'fetiche',
        'camgirl', 'webcam', '18 plus', 'maiores de 18', 'conteudo adulto', 'adulto',
    ];
    $rows = $pdo->query("SELECT id, name, group_title FROM contents WHERE is_adult = 0")->fetchAll(PDO::FETCH_ASSOC);
    $upd = $pdo->prepare("UPDATE contents SET is_adult = 1, status = 'hidden' WHERE id = ?");
    $marked = 0;
    foreach ($rows as $row) {
        $hay = $ascii((string) $row['name'] . ' ' . (string) ($row['group_title'] ?? ''));
        foreach ($terms as $term) {
            $needle = $ascii($term);
            if ($needle !== '' && str_contains($hay, $needle)) {
                $upd->execute([(int) $row['id']]);
                $marked++;
                break;
            }
        }
    }
    echo "Conteudos adultos marcados pelo nome/grupo: {$marked}\n";

    // Marca tambem o que o TMDB sinalizou explicitamente como adulto.
    if (v8_hasTable($pdo, 'tmdb_meta')) {
        try {
            $stmt = $pdo->exec("UPDATE contents c
                JOIN tmdb_meta m ON m.content_id = c.id
                SET c.is_adult = 1, c.status = 'hidden'
                WHERE c.is_adult = 0
                  AND JSON_VALID(m.payload)
                  AND JSON_UNQUOTE(JSON_EXTRACT(m.payload, '$.adult')) IN ('1', 'true')");
            echo "Conteudos marcados pelo TMDB: " . (int) $stmt . "\n";
        } catch (Throwable $e) {
            echo "Aviso: nao foi possivel aplicar o filtro adulto do TMDB: " . $e->getMessage() . "\n";
        }
    }

    // Esconde episodios de series adultas.
    if (v8_hasTable($pdo, 'episodes')) {
        $stmt = $pdo->exec("UPDATE episodes e JOIN contents c ON c.id = e.series_id SET e.status = 'hidden' WHERE c.is_adult = 1 AND e.status <> 'hidden'");
        echo "Episodios ocultados: " . (int) $stmt . "\n";
    }
}

echo "Migracao v8 concluida.\n";
