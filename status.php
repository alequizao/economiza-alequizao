<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Status da API Economiza Alagoas (SEFAZ/AL).
 * Faz uma consulta mínima de verdade (1 km, 1 dia) e guarda o resultado
 * por 2 minutos em arquivo, para não martelar a SEFAZ a cada visita.
 *
 * Cron: a cada 2 min, sudo -u www php .../status.php (testa sempre pela CLI)
 * GET /economizaalagoas/status.php → {"status":"online|lento|fora", ...}
 */
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');

$arq = __DIR__ . '/cache_status/sefaz.json';
$ttl = 300;                       // site lê o salvo; o cron (CLI) testa a cada 2 min
$cli = (PHP_SAPI === 'cli');
$ant = is_file($arq) ? json_decode((string)@file_get_contents($arq), true) : null;

if (!$cli && is_array($ant) && (time() - (int)$ant['verificado_ts']) < $ttl) {
    echo json_encode($ant, JSON_UNESCAPED_UNICODE);
    exit;
}

$fp = fopen($arq . '.lock', 'c');
if ($fp && !flock($fp, LOCK_EX | LOCK_NB) && is_array($ant)) {
    echo json_encode($ant, JSON_UNESCAPED_UNICODE); // outra visita já está testando
    exit;
}

$cfg  = env_config();
$body = [
    'produto'            => ['tipoCombustivel' => 1],
    'estabelecimento'    => ['geolocalizacao' => ['latitude' => -9.6498, 'longitude' => -35.7089, 'raio' => 1]],
    'dias'               => 1,
    'pagina'             => 1,
    'registrosPorPagina' => 50,
];
$ch = curl_init('http://api.sefaz.al.gov.br/sfz-economiza-alagoas-api/api/public/combustivel/pesquisa');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'AppToken: ' . $cfg['API_KEY']],
    CURLOPT_POSTFIELDS     => json_encode($body),
    CURLOPT_TIMEOUT        => 45,
    CURLOPT_CONNECTTIMEOUT => 8,
]);
$t0   = microtime(true);
$res  = curl_exec($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$ms   = (int)round((microtime(true) - $t0) * 1000);
curl_close($ch);

$json = is_string($res) ? json_decode($res, true) : null;
$ok   = $http === 200 && is_array($json);

if (!$ok)            { $st = 'fora';  $msg = $http ? "SEFAZ respondeu com erro (HTTP {$http})" : 'SEFAZ não respondeu'; }
elseif ($ms > 6000)   { $st = 'lento'; $msg = 'SEFAZ funcionando, mas lenta'; }
else                 { $st = 'online'; $msg = 'SEFAZ funcionando'; }

$out = [
    'status'        => $st,
    'mensagem'      => $msg,
    'http'          => $http,
    'tempo_ms'      => $ms,
    'verificado_em' => date('c'),
    'verificado_ts' => time(),
    'ultimo_ok_em'  => $ok ? date('c') : ($ant['ultimo_ok_em'] ?? null),
];
@file_put_contents($arq, json_encode($out, JSON_UNESCAPED_UNICODE));
if ($fp) { flock($fp, LOCK_UN); fclose($fp); }
echo json_encode($out, JSON_UNESCAPED_UNICODE);
