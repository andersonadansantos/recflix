<?php
/**
 * Migracao: planos, assinaturas, contagem de visualizacoes e configuracao de anuncios.
 * Seguro para executar mais de uma vez.
 * Uso: php bin/migrate_v2.php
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

$pdo->exec("CREATE TABLE IF NOT EXISTS plans (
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
) ENGINE=InnoDB");
echo "Tabela plans OK.\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS subscriptions (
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
) ENGINE=InnoDB");
echo "Tabela subscriptions OK.\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS content_views (
  content_id INT UNSIGNED NOT NULL,
  profile_id INT UNSIGNED NOT NULL,
  view_date DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (content_id, profile_id, view_date),
  KEY idx_date (view_date),
  CONSTRAINT fk_view_content FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE,
  CONSTRAINT fk_view_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB");
echo "Tabela content_views OK.\n";

$col = $pdo->query("SHOW COLUMNS FROM contents LIKE 'views_count'")->fetch();
if (!$col) {
    $pdo->exec("ALTER TABLE contents ADD COLUMN views_count INT UNSIGNED NOT NULL DEFAULT 0");
    $pdo->exec("ALTER TABLE contents ADD KEY idx_views (type, views_count)");
    echo "Coluna contents.views_count criada.\n";
} else {
    echo "Coluna contents.views_count ja existe.\n";
}

$seedInsert = $pdo->prepare("INSERT IGNORE INTO plans (code, name, description, price, period_days, benefits, show_ads, is_active, sort) VALUES (?,?,?,?,?,?,?,?,?)");
$seed = [
    [
        'free', 'Gratis',
        'Acesso ao catalogo com anuncios antes da reproducao.',
        0, 0,
        "Acesso a filmes, series e canais ao vivo\nCom anuncio\n1 perfil",
        1, 1, 10,
    ],
    [
        'monthly', 'Mensal',
        'Assinatura mensal sem anuncios.',
        15.00, 30,
        "Catalogo completo sem anuncios\nReproducao em qualquer dispositivo\n2 perfis",
        0, 1, 20,
    ],
    [
        'semiannual', 'Semestral',
        'Assinatura de seis meses sem anuncios.',
        75.00, 180,
        "Catalogo completo sem anuncios\nEconomia em relacao ao mensal\nReproducao em qualquer dispositivo\n5 Perfis",
        0, 1, 30,
    ],
    [
        'annual', 'Anual',
        'Assinatura anual sem anuncios.',
        150.00, 365,
        "Catalogo completo sem anuncios\nMelhor preco por mes\nReproducao em qualquer dispositivo\n10 Perfis",
        0, 1, 40,
    ],
];
foreach ($seed as $row) {
    $seedInsert->execute($row);
}
echo "Planos iniciais OK.\n";

$settings = [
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
];
$ins = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?,?)');
foreach ($settings as $k => $v) {
    $ins->execute([$k, $v]);
}
echo "Configuracoes de anuncios OK.\n";
echo "Migracao concluida.\n";
