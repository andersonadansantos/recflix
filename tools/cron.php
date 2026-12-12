<?php
/**
 * Agendador para o Windows Task Scheduler (ou cron).
 * Dispara as sincronizacoes vencidas e retorna.
 * Exemplo Windows (a cada hora):
 *   schtasks /Create /TN "RECFLIX Sync" /TR "\"C:\xampp\php\php.exe\" \"C:\xampp\htdocs\recflix\tools\cron.php\"" /SC HOURLY
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

try {
    $queued = Db::all("SELECT id FROM sync_runs WHERE status = 'queued' ORDER BY id ASC LIMIT 5");
    foreach ($queued as $row) {
        echo "Processando execucao {$row['id']}...\n";
        try {
            $r = SyncService::runById((int) $row['id']);
            echo "  " . $r['message'] . "\n";
        } catch (Throwable $e) {
            echo "  Erro: " . $e->getMessage() . "\n";
        }
    }

    $due = Db::all(
        "SELECT id FROM m3u_lists l
         WHERE l.enabled = 1 AND l.interval_hours > 0
           AND (l.last_sync_at IS NULL OR l.last_sync_at < DATE_SUB(NOW(), INTERVAL l.interval_hours HOUR))
           AND NOT EXISTS (SELECT 1 FROM sync_runs r WHERE r.list_id = l.id AND r.status IN ('queued','running'))
         LIMIT 3"
    );
    foreach ($due as $row) {
        $r = SyncService::start((int) $row['id'], 'automatic');
        echo "Lista {$row['id']}: {$r['message']}\n";
    }

    // Limpa historico antigo de execucoes (mantem as 300 mais recentes).
    Db::q('DELETE FROM sync_runs WHERE id < (SELECT min_id FROM (SELECT id AS min_id FROM sync_runs ORDER BY id DESC LIMIT 1 OFFSET 300) t)');
    echo "Agendador finalizado.\n";
} catch (Throwable $e) {
    Auth::log(null, 'error', 'Agendador: ' . $e->getMessage());
    echo "Erro: " . $e->getMessage() . "\n";
    exit(1);
}
