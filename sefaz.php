<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Camada de acesso à API "Economiza Alagoas" da SEFAZ/AL.
 * Faz a chamada, registra histórico/estabelecimento e devolve o resultado.
 * Usado por api.php (front-end) e coletar.php (cron).
 */
require_once __DIR__ . '/db.php';

/**
 * Consulta a SEFAZ e enriquece os dados.
 * @return array [int $status, string $rawJson, ?array $data, string $cacheTag]
 */
function sefaz_consultar($metodo, $body, $appToken, $usarCache = true) {
    $metodo    = ($metodo === 'combustivel') ? 'combustivel' : 'produto';
    $sefazPath = $metodo . '/pesquisa';
    $cacheTTL  = 15 * 60;
    $cacheKey  = $metodo . '_' . md5(json_encode($body));

    if ($usarCache) {
        $cached = cache_get($cacheKey, $cacheTTL);
        if ($cached !== null) return [200, $cached, json_decode($cached, true), 'HIT'];
    }

    $apiUrl = 'http://api.sefaz.al.gov.br/sfz-economiza-alagoas-api/api/public/' . $sefazPath;
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'AppToken: ' . $appToken],
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 20,   // antes 60 s: segurava o usuário e o PHP-FPM
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);
    $result  = curl_exec($ch);
    $status  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    // Uma 2ª tentativa rápida: a SEFAZ costuma falhar por soluço de conexão, não por indisponibilidade longa
    if (($result === false || $status === 0 || $status >= 500) && empty($GLOBALS['sefaz_sem_retry'])) {
        usleep(400000);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        $result2 = curl_exec($ch);
        $status2 = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($result2 !== false && $status2 > 0 && $status2 < 500) { $result = $result2; $status = $status2; $curlErr = ''; }
    }
    curl_close($ch);

    if ($result === false || $status === 0) {
        $stale = cache_get_stale($cacheKey);
        if ($stale !== null) return [200, $stale, json_decode($stale, true), 'STALE'];
        return [502, json_encode(['message' => 'Falha de conexão com a SEFAZ.', 'detalhe' => $curlErr], JSON_UNESCAPED_UNICODE), null, 'ERR'];
    }
    if ($status >= 400) {
        $stale = cache_get_stale($cacheKey);
        if ($stale !== null) return [200, $stale, json_decode($stale, true), 'STALE'];
        return [$status, $result, null, 'ERR'];
    }

    // Tipo de combustível (para casamento exato no monitoramento)
    $tipoComb = ($metodo === 'combustivel' && isset($body['produto']['tipoCombustivel']))
        ? (int)$body['produto']['tipoCombustivel'] : null;

    $data = json_decode($result, true);
    if (is_array($data) && !empty($data['conteudo']) && is_array($data['conteudo'])) {
        foreach ($data['conteudo'] as &$item) {
            $prod  = $item['produto'] ?? [];
            $est   = $item['estabelecimento'] ?? [];
            $venda = $prod['venda'] ?? [];

            $cnpj   = (string)($est['cnpj'] ?? '');
            $codigo = (string)($prod['codigo'] ?? '');
            $gtin   = (string)($prod['gtin'] ?? '');
            $desc   = (string)($prod['descricao'] ?? '');
            $valor  = isset($venda['valorVenda']) ? (float)$venda['valorVenda'] : null;
            $dataV  = $venda['dataVenda'] ?? null;
            // A SEFAZ manda a data em UTC (sufixo Z); gravamos em horário de Maceió (fuso do PHP)
            $dataSql = $dataV ? date('Y-m-d H:i:s', strtotime($dataV)) : null;

            if ($cnpj !== '' && $codigo !== '' && $valor !== null) {
                historico_registrar($cnpj, $codigo, $gtin, $desc, $valor, $dataSql, $tipoComb);
                estabelecimento_registrar($cnpj, $est);
                $item['historico'] = historico_listar($cnpj, $codigo);
                $item['vendasNoLocal'] = historico_contar($cnpj, $codigo);
            } else {
                $item['historico'] = [];
                $item['vendasNoLocal'] = 0;
            }
        }
        unset($item);
        $result = json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    if ($usarCache) cache_set($cacheKey, $result);
    return [$status, $result, $data, 'MISS'];
}
