<?php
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

function hasColumn(PDO $pdo, string $table, string $column): bool {
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$column]);
    return (bool) $st->fetch();
}

function hasTable(PDO $pdo, string $table): bool {
    $st = $pdo->prepare("SHOW TABLES LIKE ?");
    $st->execute([$table]);
    return (bool) $st->fetch();
}

// ---- users: privacy acceptance columns ----
foreach (['privacy_accepted_at' => "ALTER TABLE users ADD COLUMN privacy_accepted_at DATETIME NULL",
          'privacy_version' => "ALTER TABLE users ADD COLUMN privacy_version VARCHAR(40) NULL"] as $col => $sql) {
    if (!hasColumn($pdo, 'users', $col)) {
        $pdo->exec($sql);
        echo "Coluna users.$col criada.\n";
    } else {
        echo "Coluna users.$col ja existe.\n";
    }
}

// ---- subscriptions: gateway columns ----
foreach ([
    'gateway' => "ALTER TABLE subscriptions ADD COLUMN gateway VARCHAR(20) NOT NULL DEFAULT 'site'",
    'gateway_subscription_id' => "ALTER TABLE subscriptions ADD COLUMN gateway_subscription_id VARCHAR(190) NULL",
    'auto_renew' => "ALTER TABLE subscriptions ADD COLUMN auto_renew TINYINT(1) NULL",
] as $col => $sql) {
    if (!hasColumn($pdo, 'subscriptions', $col)) {
        $pdo->exec($sql);
        echo "Coluna subscriptions.$col criada.\n";
    } else {
        echo "Coluna subscriptions.$col ja existe.\n";
    }
}

// ---- payments: gateway column ----
if (!hasColumn($pdo, 'payments', 'gateway')) {
    $pdo->exec("ALTER TABLE payments ADD COLUMN gateway VARCHAR(20) NOT NULL DEFAULT 'mercadopago'");
    echo "Coluna payments.gateway criada.\n";
} else {
    echo "Coluna payments.gateway ja existe.\n";
}

// ---- relax FKs for payments/subscriptions to retain records on user deletion ----
try {
    $pdo->exec("ALTER TABLE payments DROP FOREIGN KEY fk_pay_user");
} catch (Throwable $e) { /* ignore */ }
try {
    $pdo->exec("ALTER TABLE payments MODIFY user_id INT UNSIGNED NULL");
} catch (Throwable $e) { /* ignore */ }
try {
    $pdo->exec("ALTER TABLE payments ADD CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL");
} catch (Throwable $e) { /* ignore */ }

try {
    $pdo->exec("ALTER TABLE subscriptions DROP FOREIGN KEY fk_sub_user");
} catch (Throwable $e) { /* ignore */ }
try {
    $pdo->exec("ALTER TABLE subscriptions MODIFY user_id INT UNSIGNED NULL");
} catch (Throwable $e) { /* ignore */ }
try {
    $pdo->exec("ALTER TABLE subscriptions ADD CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL");
} catch (Throwable $e) { /* ignore */ }

// ---- privacy_acceptances ----
$pdo->exec("CREATE TABLE IF NOT EXISTS privacy_acceptances (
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
) ENGINE=InnoDB");
echo "Tabela privacy_acceptances OK.\n";

// ---- account_deletion_requests ----
$pdo->exec("CREATE TABLE IF NOT EXISTS account_deletion_requests (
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
) ENGINE=InnoDB");
echo "Tabela account_deletion_requests OK.\n";

// ---- google_play_products ----
$pdo->exec("CREATE TABLE IF NOT EXISTS google_play_products (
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
) ENGINE=InnoDB");
echo "Tabela google_play_products OK.\n";

// ---- google_play_purchases ----
$pdo->exec("CREATE TABLE IF NOT EXISTS google_play_purchases (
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
) ENGINE=InnoDB");
echo "Tabela google_play_purchases OK.\n";

// ---- google_play_notifications ----
$pdo->exec("CREATE TABLE IF NOT EXISTS google_play_notifications (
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
) ENGINE=InnoDB");
echo "Tabela google_play_notifications OK.\n";

// ---- settings defaults ----
$defaults = [
    'privacy_company_name' => '',
    'privacy_app_name' => 'RECFLIX',
    'privacy_contact_email' => '',
    'privacy_privacy_email' => '',
    'privacy_address' => '',
    'privacy_published_at' => '',
    'privacy_updated_at' => '',
    'privacy_version' => '1.0',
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
echo "Configuracoes de privacidade e Google Play OK.\n";
echo "Migracao v4 concluida.\n";
