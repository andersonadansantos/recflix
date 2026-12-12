<?php
define('RECFLIX_ROOT', dirname(__DIR__));
require RECFLIX_ROOT . '/app/M3U.php';
require RECFLIX_ROOT . '/app/Importer.php';
$cfg = require RECFLIX_ROOT . '/config/config.php';
$db = $cfg['db'];
$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$ref = new ReflectionClass('Importer');
$m = $ref->getMethod('isAdultContent');
$m->setAccessible(true);

$upd = $pdo->prepare("UPDATE contents SET is_adult = 1, status = 'hidden' WHERE id = ?");
$marked = 0;
$rows = $pdo->query("SELECT id, name, group_title FROM contents WHERE is_adult = 0")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    $text = $r['name'] . ' ' . ($r['group_title'] ?? '');
    if ($m->invoke(null, $text)) {
        $upd->execute([$r['id']]);
        $marked++;
    }
}
echo "Conteudos adicionais marcados/ocultados: {$marked}\n";

// Episodios
if (true) {
    $updEp = $pdo->prepare("UPDATE episodes SET status = 'hidden' WHERE id = ?");
    $markedEp = 0;
    $rowsEp = $pdo->query("SELECT id, name FROM episodes WHERE status <> 'hidden'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsEp as $r) {
        if ($m->invoke(null, $r['name'])) {
            $updEp->execute([$r['id']]);
            $markedEp++;
        }
    }
    echo "Episodios adicionais ocultados: {$markedEp}\n";
}
echo "Cleanup concluido.\n";
