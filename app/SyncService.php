<?php
/**
 * Orquestra sincronizacoes: em segundo plano, manual e agendada.
 */
class SyncService
{
    /**
     * Encerra execucoes orfas: workers que morreram (fatal, reinicio do Apache,
     * processo morto) deixavam o registro em "running" e bloqueavam novas
     * sincronizacoes daquela lista para sempre.
     */
    public static function recoverStale(): void
    {
        $minutes = max(5, (int) Config::get('sync.stale_minutes', 60));
        $queuedMinutes = max(10, (int) Config::get('sync.stale_queued_minutes', 120));

        try {
            Db::q(
                "UPDATE sync_runs
                    SET status = 'error',
                        finished_at = NOW(),
                        message = CONCAT(
                            'Execucao interrompida: sem sinal de vida ha mais de ', ?, ' minutos.',
                            CASE WHEN message IS NULL OR message = '' THEN '' ELSE CONCAT(' Ultimo registro: ', message) END
                        )
                  WHERE status = 'running'
                    AND COALESCE(heartbeat_at, started_at, created_at) < DATE_SUB(NOW(), INTERVAL ? MINUTE)",
                [$minutes, $minutes]
            );
        } catch (Throwable $e) {
            // Instalacao antiga sem a coluna heartbeat_at: usa apenas started_at.
            try {
                Db::q(
                    "UPDATE sync_runs
                        SET status = 'error', finished_at = NOW(),
                            message = 'Execucao interrompida: sem sinal de vida ha mais de " . $minutes . " minutos.'
                      WHERE status = 'running'
                        AND COALESCE(started_at, created_at) < DATE_SUB(NOW(), INTERVAL ? MINUTE)",
                    [$minutes]
                );
            } catch (Throwable $ignored) {
                return;
            }
        }

        try {
            Db::q(
                "UPDATE sync_runs
                    SET status = 'error', finished_at = NOW(),
                        message = 'Execucao expirou na fila antes de iniciar.'
                  WHERE status = 'queued'
                    AND created_at < DATE_SUB(NOW(), INTERVAL ? MINUTE)",
                [$queuedMinutes]
            );
        } catch (Throwable $ignored) {
            // Nunca interrompe o agendador.
        }
    }

    /** Cria a execucao e dispara em segundo plano. */
    public static function start(int $listId, string $mode = 'manual'): array
    {
        self::recoverStale();
        $list = Db::one('SELECT * FROM m3u_lists WHERE id = ?', [$listId]);
        if (!$list) {
            throw new RuntimeException('Lista nao encontrada.');
        }
        // Listas em standby tambem podem ser sincronizadas manualmente para importar seus titulos unicos.
        // Apenas a sincronizacao automatica respeita o estado ativo.
        $running = Db::one("SELECT id FROM sync_runs WHERE list_id = ? AND status IN ('queued','running') LIMIT 1", [$listId]);
        if ($running) {
            return ['run_id' => (int) $running['id'], 'dispatched' => false, 'message' => 'Sincronizacao ja em andamento.'];
        }
        $runId = Db::insert('sync_runs', [
            'list_id' => $listId,
            'mode' => $mode === 'automatic' ? 'automatic' : 'manual',
            'status' => 'queued',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $ok = self::dispatch($runId);
        return [
            'run_id' => $runId,
            'dispatched' => $ok,
            'message' => $ok ? 'Sincronizacao iniciada em segundo plano.' : 'Sincronizacao agendada. O processamento vai rodar na proxima chamada do agendador.',
        ];
    }

    /** Executa uma sincronizacao ja criada (chamado pelo worker CLI). */
    public static function runById(int $runId): array
    {
        $run = Db::one('SELECT * FROM sync_runs WHERE id = ?', [$runId]);
        if (!$run) {
            throw new RuntimeException('Execucao nao encontrada.');
        }
        if ($run['status'] === 'running') {
            throw new RuntimeException('Execucao ja em andamento.');
        }
        if (!$run['list_id']) {
            throw new RuntimeException('Execucao sem lista.');
        }
        return Importer::run((int) $run['list_id'], $run['mode'] === 'automatic' ? 'automatic' : 'manual', null, $runId);
    }

    /** Caminho do executavel PHP (nao usa PHP_BINARY, que sob Apache aponta para o httpd). */
    public static function phpBinary(): string
    {
        $configured = Config::get('sync.php_binary');
        if ($configured && is_file($configured)) {
            return $configured;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $candidate = rtrim(PHP_BINDIR, '\\/') . DIRECTORY_SEPARATOR . 'php.exe';
            if (is_file($candidate)) {
                return $candidate;
            }
            $candidate = 'C:\\xampp\\php\\php.exe';
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return PHP_BINARY ?: 'php';
    }

    /** Dispara o worker em segundo plano, sem bloquear a requisicao web. */
    public static function dispatch(int $runId): bool
    {
        $php = self::phpBinary();
        $script = RECFLIX_ROOT . '/tools/sync.php';
        if (PHP_OS_FAMILY === 'Windows') {
            if (!function_exists('exec')) {
                return false;
            }
            // Start-Process cria um processo independente (start /B prende o pipe no Apache).
            $ps = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -Command "Start-Process -FilePath \'' . $php
                . '\' -ArgumentList \'' . $script . '\',\'--run=' . $runId . '\' -WindowStyle Hidden"';
            $out = [];
            $code = 1;
            @exec($ps . ' > NUL 2>&1', $out, $code);
            return $code === 0;
        }
        if (!function_exists('exec')) {
            return false;
        }
        $cmd = escapeshellarg($php) . ' ' . escapeshellarg($script) . ' --run=' . $runId . ' > /dev/null 2>&1 &';
        @exec($cmd);
        return true;
    }

    /**
     * Agendador simples: dispara listas ativas que ja passaram do intervalo.
     * Chamado no maximo a cada 5 minutos pelas requisicoes da API.
     */
    public static function tick(): void
    {
        $lockFile = RECFLIX_STORAGE . '/locks/scheduler.lock';
        $lock = @fopen($lockFile, 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            $last = (int) Db::val('SELECT v FROM settings WHERE k = ?', ['last_scheduler_tick']);
            if (time() - $last < 300) {
                return;
            }
            Db::q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', ['last_scheduler_tick', (string) time()]);

            // Manutencao periodica (a cada 5 min), nunca a cada requisicao:
            // UPDATEs em sync_runs podem esperar por transacoes do importador.
            try {
                Plans::expireDue();
            } catch (Throwable $e) {
                // Nunca interrompe o agendador.
            }
            self::recoverStale();
            // Enriquecimento TMDB roda com trava e intervalo proprios.
            try {
                Tmdb::autoTick();
            } catch (Throwable $e) {
                // Nunca interrompe o agendador.
            }

            $enabled = (string) Db::val('SELECT v FROM settings WHERE k = ?', ['auto_sync_enabled']);
            if ($enabled !== '1') {
                return;
            }

            // Uma sincronizacao automatica por vez: importacoes concorrentes
            // saturam o MySQL e derrubam a resposta do catalogo.
            $due = Db::all(
                "SELECT l.id FROM m3u_lists l
                 WHERE l.enabled = 1 AND l.interval_hours > 0
                   AND (l.last_sync_at IS NULL OR l.last_sync_at < DATE_SUB(NOW(), INTERVAL l.interval_hours HOUR))
                   AND NOT EXISTS (SELECT 1 FROM sync_runs r WHERE r.list_id = l.id AND r.status IN ('queued','running'))
                   AND NOT EXISTS (SELECT 1 FROM sync_runs r2 WHERE r2.status IN ('queued','running'))
                 ORDER BY l.last_sync_at IS NULL DESC, l.last_sync_at ASC LIMIT 1"
            );
            foreach ($due as $row) {
                self::start((int) $row['id'], 'automatic');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
