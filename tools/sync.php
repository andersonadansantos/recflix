<?php
/**
 * Worker de sincronizacao.
 * Uso: php tools/sync.php --run=ID   |  php tools/sync.php --list=ID  |  php tools/sync.php --all
 */
if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

if (!defined('RECFLIX_STORAGE')) {
    define('RECFLIX_STORAGE', RECFLIX_ROOT . '/storage');
}

set_time_limit(0);
ignore_user_abort(true);
@ini_set('memory_limit', '1024M');

$opts = getopt('', ['run::', 'list::', 'all', 'due']);
$done = 0;

try {
    if (!empty($opts['run'])) {
        $runId = (int) $opts['run'];
        $run = Db::one('SELECT * FROM sync_runs WHERE id = ?', [$runId]);
        if (!$run) {
            throw new RuntimeException("Execucao $runId nao encontrada.");
        }
        if ($run['status'] === 'success' || $run['status'] === 'error') {
            exit(0);
        }
        try {
            $r = SyncService::runById($runId);
            echo "[run $runId] " . $r['message'] . "\n";
            $done++;
        } catch (Throwable $e) {
            Db::update('sync_runs', [
                'status' => 'error',
                'finished_at' => date('Y-m-d H:i:s'),
                'message' => mb_substr($e->getMessage(), 0, 2000),
            ], 'id = ?', [$runId]);
            Auth::log(null, 'error', 'Worker de sincronizacao falhou: ' . $e->getMessage());
            echo "[run $runId] ERRO: " . $e->getMessage() . "\n";
            exit(1);
        }
    }

    if (!empty($opts['list'])) {
        $r = Importer::run((int) $opts['list'], 'manual');
        echo $r['message'] . "\n";
        $done++;
    }

    if (isset($opts['due'])) {
        $due = Db::all(
            "SELECT id FROM m3u_lists WHERE enabled = 1 AND (last_sync_at IS NULL OR last_sync_at < DATE_SUB(NOW(), INTERVAL interval_hours HOUR))"
        );
        foreach ($due as $row) {
            try {
                SyncService::start((int) $row['id'], 'automatic');
                echo "Lista {$row['id']} agendada.\n";
            } catch (Throwable $e) {
                echo "Lista {$row['id']} erro: " . $e->getMessage() . "\n";
            }
        }
    }

    if (isset($opts['all'])) {
        $lists = Db::all('SELECT id FROM m3u_lists WHERE enabled = 1');
        foreach ($lists as $row) {
            try {
                $r = Importer::run((int) $row['id'], 'automatic');
                echo "Lista {$row['id']}: {$r['message']}\n";
                $done++;
            } catch (Throwable $e) {
                echo "Lista {$row['id']} erro: " . $e->getMessage() . "\n";
            }
        }
    }

    if ($done === 0 && empty($opts['due'])) {
        echo "Nada a fazer. Use --run=ID, --list=ID, --all ou --due.\n";
    }
} catch (Throwable $e) {
    Auth::log(null, 'error', 'Worker: ' . $e->getMessage());
    echo "ERRO: " . $e->getMessage() . "\n";
    exit(1);
}
