<?php
/**
 * Findster — diagnóstico do alojamento cPanel para escolher o motor OCR.
 *
 * COMO USAR (recomendado: Terminal do cPanel):
 *     php cpanel-check.php
 * Sem terminal: carregue este ficheiro para public_html, defina a CHAVE abaixo,
 * abra  https://O-SEU-DOMINIO/cpanel-check.php?key=A_SUA_CHAVE  e APAGUE o ficheiro logo a seguir
 * (mostra informação do servidor que não deve ficar pública).
 */
const CHAVE = 'MUDE-ESTA-CHAVE';

$cli = PHP_SAPI === 'cli';
if (! $cli) {
    header('Content-Type: text/plain; charset=utf-8');
    if (CHAVE === 'MUDE-ESTA-CHAVE' || ! hash_equals(CHAVE, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit("Defina CHAVE no ficheiro e use ?key=...\n");
    }
}

function line(string $label, $value): void
{
    echo str_pad($label, 34).' '.(is_bool($value) ? ($value ? 'SIM' : 'NÃO') : $value).PHP_EOL;
}

$disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
$can = fn (string $fn) => function_exists($fn) && ! in_array($fn, $disabled, true);

echo "=== PHP ===\n";
line('Versão', PHP_VERSION);
line('SAPI', PHP_SAPI);
line('memory_limit', ini_get('memory_limit'));
line('max_execution_time (s)', ini_get('max_execution_time'));
line('upload_max_filesize', ini_get('upload_max_filesize'));
line('post_max_size', ini_get('post_max_size'));
line('open_basedir', ini_get('open_basedir') ?: '(sem restrição)');

echo "\n=== Extensões necessárias/úteis ===\n";
foreach (['fileinfo', 'mbstring', 'openssl', 'curl', 'gd', 'imagick', 'exif', 'pdo_mysql', 'zip', 'intl'] as $ext) {
    line($ext, extension_loaded($ext));
}
if (extension_loaded('gd')) {
    $gd = gd_info();
    line('GD: JPEG / PNG / WebP', ($gd['JPEG Support'] ?? false ? 'jpeg ' : '').($gd['PNG Support'] ?? false ? 'png ' : '').($gd['WebP Support'] ?? false ? 'webp' : ''));
}

echo "\n=== Execução de programas externos ===\n";
foreach (['exec', 'shell_exec', 'proc_open', 'popen', 'passthru', 'system'] as $fn) {
    line($fn.'()', $can($fn));
}

$run = function (string $cmd) use ($can): string {
    if ($can('shell_exec')) {
        return trim((string) shell_exec($cmd.' 2>&1'));
    }
    if ($can('exec')) {
        exec($cmd.' 2>&1', $out);

        return trim(implode("\n", $out));
    }

    return '(não é possível executar comandos)';
};

echo "\n=== Programas disponíveis ===\n";
foreach (['tesseract --version', 'python3 --version', 'python --version', 'pip3 --version', 'node --version', 'convert -version', 'gs --version', 'git --version'] as $cmd) {
    $out = $run($cmd);
    line(explode(' ', $cmd)[0], $out === '' ? 'não encontrado' : strtok($out, "\n"));
}
echo "\nIdiomas do Tesseract (se existir):\n".$run('tesseract --list-langs')."\n";

echo "\n=== Recursos ===\n";
$home = getenv('HOME') ?: __DIR__;
line('Espaço livre (disco)', round(@disk_free_space($home) / 1048576).' MB');
if (is_readable('/proc/meminfo')) {
    preg_match('/MemTotal:\s+(\d+)/', file_get_contents('/proc/meminfo'), $m);
    line('RAM do servidor (partilhada)', isset($m[1]) ? round($m[1] / 1024).' MB' : '?');
}
line('Limites do processo (ulimit)', preg_replace('/\s+/', ' ', $run('ulimit -v -u -t')));
line('CPU núcleos (nproc)', $run('nproc'));

echo "\n=== Saída para a Internet (necessária p/ Google Vision) ===\n";
$ctx = stream_context_create(['http' => ['timeout' => 6]]);
$ok = @file_get_contents('https://vision.googleapis.com/', false, $ctx);
line('HTTPS para googleapis.com', $ok !== false || (isset($http_response_header) && str_contains($http_response_header[0] ?? '', 'HTTP')));

echo "\nCron jobs: confirme manualmente no cPanel > Tarefas Cron (intervalo mínimo permitido).\n";
echo "Node.js: confirme em cPanel > Setup Node.js App (versões disponíveis).\n";
