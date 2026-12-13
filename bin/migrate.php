<?php
/**
 * Executa todas as migracoes na ordem correta.
 * Uso: php bin/migrate.php
 *
 * Cada migracao roda em um processo separado porque os arquivos
 * declaram funcoes auxiliares com o mesmo nome.
 */

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}

$php = PHP_BINARY ?: 'php';
$files = [
    'migrate_v2.php',
    'migrate_v3.php',
    // v8 consolida o schema novo (payments, audit_log, privacidade, Google Play)
    // e por isso roda antes das migracoes que dependem dessas tabelas.
    'migrate_v8.php',
    'migrate_v4.php',
    'migrate_v5.php',
    'migrate_v6.php',
    'migrate_v7.php',
    'migrate_tmdb.php',
    'migrate_tvmaze.php',
    'migrate_v9.php',
];

echo "RECFLIX - executando migracoes\n\n";

foreach ($files as $file) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Arquivo ausente: $file\n");
        exit(1);
    }
    echo "==> $file\n";
    $command = escapeshellarg($php) . ' ' . escapeshellarg($path);
    passthru($command, $code);
    if ($code !== 0) {
        fwrite(STDERR, "\nFalhou em $file (codigo $code). Corrija o erro e rode novamente.\n");
        exit($code ?: 1);
    }
    echo "\n";
}

echo "Todas as migracoes foram aplicadas.\n";
