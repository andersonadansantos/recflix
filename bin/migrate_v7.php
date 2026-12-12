<?php
define('RECFLIX_ROOT', dirname(__DIR__));
$cfg = require RECFLIX_ROOT . '/config/config.php';
$db = $cfg['db'];
$pdo = new PDO(
    "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4",
    $db['user'],
    $db['pass'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

function hasColumn(PDO $pdo, string $table, string $column): bool {
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$column]);
    return (bool) $st->fetch();
}

if (!hasColumn($pdo, 'contents', 'is_adult')) {
    $pdo->exec("ALTER TABLE contents ADD COLUMN is_adult TINYINT(1) NOT NULL DEFAULT 0");
    echo "Coluna contents.is_adult criada.\n";
}

// Marca conteudos com [XXX] ou [Adulto] no titulo.
$upd = $pdo->prepare("UPDATE contents SET is_adult = 1, status = 'hidden' WHERE id = ?");
$marked = 0;
$rows = $pdo->query("SELECT id, name FROM contents WHERE (LOWER(name) LIKE '%[xxx]%' OR LOWER(name) LIKE '%[adulto]%') AND (is_adult = 0 OR status <> 'hidden')")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $upd->execute([$r['id']]);
    $marked++;
}
echo "Conteudos com tags marcados/ocultados: {$marked}\n";

// Episodios: oculta os que tem tags (marca via status hidden se coluna existir).
if (hasColumn($pdo, 'episodes', 'status')) {
    $updEp = $pdo->prepare("UPDATE episodes SET status = 'hidden' WHERE id = ?");
    $markedEp = 0;
    $rowsEp = $pdo->query("SELECT id, name FROM episodes WHERE (LOWER(name) LIKE '%[xxx]%' OR LOWER(name) LIKE '%[adulto]%') AND status <> 'hidden'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsEp as $r) {
        $updEp->execute([$r['id']]);
        $markedEp++;
    }
    echo "Episodios com tags ocultados: {$markedEp}\n";
}

echo "Migracao v7 concluida.\n";
