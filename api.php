<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * API pública Economiza Alequizão
 * -------------------------------------------------------------
 * Proxy/cache para a API "Economiza Alagoas" da SEFAZ/AL com:
 *   - cache em MySQL (banco: economiza)
 *   - histórico de evolução de preços por estabelecimento
 *
 * Endpoint base SEFAZ: http://api.sefaz.al.gov.br/sfz-economiza-alagoas-api/api/public/
 *
 * USO:
 *   POST /economiza/api.php?metodo=produto
 *   POST /economiza/api.php?metodo=combustivel
 *   Content-Type: application/json
 *
 * Veja o manual em: Manual_API_Economiza_Alequizao.pdf
 */

require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, AppToken');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['message' => 'Utilize o método POST. Consulte o manual da API.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try { db_init(); } catch (Exception $e) { /* segue sem persistência se o banco falhar */ }

$cfg      = env_config();
$appToken = $cfg['API_KEY'];

// Permite o cliente enviar o próprio token da SEFAZ (header AppToken)
$headers = function_exists('getallheaders') ? getallheaders() : [];
foreach ($headers as $k => $v) {
    if (strcasecmp($k, 'AppToken') === 0 && trim($v) !== '') $appToken = trim($v);
}

$metodo = strtolower($_GET['metodo'] ?? 'produto');

// Proteção contra abuso: corpo até 16 KB e no máximo 60 consultas por minuto por IP
$ipCliente = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
    http_response_code(413);
    echo json_encode(['message' => 'Corpo da requisição grande demais (máx. 16 KB).'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (rate_limit_hit('api:' . $ipCliente, 60, 60)) {
    http_response_code(429);
    header('Retry-After: 60');
    echo json_encode(['message' => 'Muitas consultas em pouco tempo. Aguarde um minuto e tente de novo.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$input  = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = [];

// Limites exigidos pela SEFAZ
function clamp_int($v, $min, $max, $def) {
    $v = (int)($v === null ? $def : $v);
    if ($v < $min) return $min;
    if ($v > $max) return $max;
    return $v;
}
$qDias    = clamp_int($input['dias'] ?? 5, 1, 10, 5);
$qPagina  = clamp_int($input['pagina'] ?? 1, 1, 9999, 1);
$qRegs    = clamp_int($input['registrosPorPagina'] ?? 100, 50, 500, 100); // SEFAZ aceita até 5000, mas cada item gera consultas no banco

/* -------- Monta o corpo no formato esperado pela SEFAZ -------- */
function montar_estabelecimento($in) {
    // Formato nativo já fornecido
    if (isset($in['estabelecimento']) && is_array($in['estabelecimento'])) {
        return $in['estabelecimento'];
    }
    // Formato amigável (plano)
    if (!empty($in['cnpj'])) {
        return ['individual' => ['cnpj' => (string)$in['cnpj']]];
    }
    if (!empty($in['codigoIBGE'])) {
        return ['municipio' => ['codigoIBGE' => (string)$in['codigoIBGE']]];
    }
    $lat = $in['latitude']  ?? -9.6498;   // Maceió (padrão)
    $lon = $in['longitude'] ?? -35.7089;
    $raio = isset($in['raio']) ? (int)$in['raio'] : 15;
    if ($raio < 1) $raio = 1; if ($raio > 15) $raio = 15;
    return ['geolocalizacao' => [
        'latitude'  => (float)$lat,
        'longitude' => (float)$lon,
        'raio'      => $raio,
    ]];
}

if ($metodo === 'combustivel') {
    $sefazPath = 'combustivel/pesquisa';

    if (isset($input['produto'])) {
        $produto = $input['produto'];
    } else {
        $produto = ['tipoCombustivel' => (int)($input['tipoCombustivel'] ?? 1)];
    }
    $body = [
        'produto'         => $produto,
        'estabelecimento' => montar_estabelecimento($input),
        'dias'            => $qDias,
        'pagina'          => $qPagina,
        'registrosPorPagina' => $qRegs,
    ];
    $termoLog = 'combustivel:' . ($produto['tipoCombustivel'] ?? '?');
} else {
    $metodo = 'produto';
    $sefazPath = 'produto/pesquisa';

    if (isset($input['produto'])) {
        $produto = $input['produto'];
    } else {
        $produto = [];
        if (!empty($input['gtin']))      $produto['gtin'] = (string)$input['gtin'];
        elseif (!empty($input['descricao'])) {
            $produto['descricao'] = (string)$input['descricao'];
            if (!empty($input['ncm'])) $produto['ncm'] = (string)$input['ncm'];
            if (!empty($input['gpc'])) $produto['gpc'] = (string)$input['gpc'];
        }
    }

    if (empty($produto['gtin']) && empty($produto['descricao'])) {
        http_response_code(400);
        echo json_encode(['message' => 'Informe "descricao" (texto) ou "gtin" (código de barras) do produto.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $body = [
        'produto'         => $produto,
        'estabelecimento' => montar_estabelecimento($input),
        'dias'            => $qDias,
        'pagina'          => $qPagina,
        'registrosPorPagina' => $qRegs,
    ];
    $termoLog = 'produto:' . ($produto['gtin'] ?? $produto['descricao'] ?? '?');
}

/* ------ Consulta + enriquecimento (lógica em sefaz.php) ------ */
require_once __DIR__ . '/sefaz.php';

[$status, $result, $data, $cacheTag] = sefaz_consultar($metodo, $body, $appToken, true);

if ($cacheTag === 'ERR' || $status >= 400) {
    // 502/504 NUNCA saem daqui: o Cloudflare troca a resposta da origem pela página HTML dele
    // e o app quebra ao ler JSON ("Unexpected token '<'"). Usamos 503 + JSON + Retry-After.
    $http = ($status >= 400 && $status !== 502 && $status !== 504) ? $status : 503;
    if ($http === 503) {
        header('Retry-After: 10');
        $result = json_encode(['message' => 'A SEFAZ não respondeu agora. Tente de novo em alguns segundos.',
                               'detalhe' => json_decode($result, true)['detalhe'] ?? null,
                               'sefaz_status' => $status], JSON_UNESCAPED_UNICODE);
    }
    http_response_code($http);
    echo $result;
    exit;
}

if (is_array($data) && !empty($data['conteudo'])) {
    $termoCurto = function_exists('mb_substr') ? mb_substr($termoLog, 0, 150) : substr($termoLog, 0, 150);
    consulta_log($termoCurto, $metodo, count($data['conteudo']));
}

header('X-Cache: ' . $cacheTag);
echo $result;
