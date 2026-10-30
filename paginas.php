<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Páginas indexáveis (SEO/GEO) - Economiza Alequizão
 * Renderizadas no servidor com dados reais do banco, para buscadores e assistentes de IA.
 *
 * Rotas (via .htaccess → index.php → este arquivo):
 *   /combustiveis                → painel dos 6 combustíveis em Alagoas (menor, médio, postos)
 *   /combustiveis/{slug}         → ranking de postos de um combustível
 *   /lojas                       → municípios com estabelecimentos
 *   /lojas/{municipio}           → estabelecimentos do município
 *   /loja/{cnpj}                 → loja: produtos, preços e vendas das últimas 48 h
 *   /produto/{gtin}              → produto: menor preço, onde comprar, histórico
 *   /combustiveis.json           → resumo em JSON (para agentes/IA)
 *   /sitemap.xml                 → sitemap dinâmico
 */

define('SEO_BASE_URL', 'https://alequizao.com' . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/economizaalagoas/index.php'), '/\\'));
const SEO_CACHE_TTL = 600; // 10 minutos

const COMBUSTIVEIS = [
    1 => ['slug' => 'gasolina-comum',     'nome' => 'Gasolina Comum',      'curto' => 'Gasolina'],
    2 => ['slug' => 'gasolina-aditivada', 'nome' => 'Gasolina Aditivada',  'curto' => 'Aditivada'],
    3 => ['slug' => 'etanol',             'nome' => 'Etanol (Álcool)',     'curto' => 'Etanol'],
    4 => ['slug' => 'diesel-comum',       'nome' => 'Diesel Comum',        'curto' => 'Diesel'],
    5 => ['slug' => 'diesel-s10',         'nome' => 'Diesel Aditivado (S10)', 'curto' => 'Diesel S10'],
    6 => ['slug' => 'gnv',                'nome' => 'GNV',                 'curto' => 'GNV'],
];

/* ============================ utilidades ============================ */

function seo_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function seo_brl($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }
function seo_titulo_caso($s) {
    $s = mb_strtolower(trim((string)$s), 'UTF-8');
    $s = mb_convert_case($s, MB_CASE_TITLE, 'UTF-8');
    static $acentos = ['Maceio' => 'Maceió', 'Sao ' => 'São ', 'Uniao' => 'União', 'Teotonio' => 'Teotônio', 'Olivenca' => 'Olivença', 'Palmeira Dos Indios' => 'Palmeira dos Índios', 'Jacare' => 'Jacaré', 'Jaragua' => 'Jaraguá', 'Jatiuca' => 'Jatiúca', 'Poco' => 'Poço', 'Mangabeiras' => 'Mangabeiras', 'Farol' => 'Farol', 'Ponta Verde' => 'Ponta Verde', 'Gruta De Lourdes' => 'Gruta de Lourdes', 'Pajucara' => 'Pajuçara', 'Benedito Bentes' => 'Benedito Bentes', 'Cidade Universitaria' => 'Cidade Universitária', 'Santa Lucia' => 'Santa Lúcia', 'Sao Jorge' => 'São Jorge', 'Serraria' => 'Serraria', 'Antares' => 'Antares', 'Cruz Das Almas' => 'Cruz das Almas', 'Jardim Petropolis' => 'Jardim Petrópolis', 'Ouro Preto' => 'Ouro Preto', 'Pitanguinha' => 'Pitanguinha', 'Pinheiro' => 'Pinheiro', 'Levada' => 'Levada', 'Bebedouro' => 'Bebedouro', 'Clima Bom' => 'Clima Bom', 'Santos Dumont' => 'Santos Dumont', 'Trapiche Da Barra' => 'Trapiche da Barra', 'Vergel Do Lago' => 'Vergel do Lago', 'Garca Torta' => 'Garça Torta', 'Guaxuma' => 'Guaxuma', 'Ipioca' => 'Ipioca', 'Riacho Doce' => 'Riacho Doce', 'Pescaria' => 'Pescaria', 'Rio Novo' => 'Rio Novo', 'Chã' => 'Chã', 'Cha Da Jaqueira' => 'Chã da Jaqueira', 'Cha De Bebedouro' => 'Chã de Bebedouro', 'Fernao Velho' => 'Fernão Velho', 'Canaa' => 'Canaã', 'Petropolis' => 'Petrópolis', 'Prado' => 'Prado', 'Feitosa' => 'Feitosa', 'Barro Duro' => 'Barro Duro', 'Jacintinho' => 'Jacintinho', 'Tabuleiro Do Martins' => 'Tabuleiro do Martins', 'Avenida' => 'Avenida', 'Rodovia' => 'Rodovia'];
    foreach ($acentos as $a => $b) $s = str_replace($a, $b, $s);
    foreach ([' De ' => ' de ', ' Da ' => ' da ', ' Do ' => ' do ', ' Das ' => ' das ', ' Dos ' => ' dos ', ' E ' => ' e ', ' Ltda' => ' LTDA', ' Me' => ' ME', ' Epp' => ' EPP', ' S/a' => ' S/A', ' Sa' => ' SA'] as $a => $b) $s = str_replace($a, $b, $s);
    return $s;
}
function seo_slug($s) {
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$s);
    $s = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $s));
    return trim($s, '-');
}
function seo_cnpj_fmt($c) {
    $c = preg_replace('/\D/', '', (string)$c);
    return strlen($c) === 14 ? preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $c) : $c;
}
function seo_data_br($s, $hora = true) {
    if (!$s) return '';
    $t = strtotime($s);
    return $t ? date($hora ? 'd/m/Y \à\s H:i' : 'd/m/Y', $t) : $s;
}
function seo_iso($s) { $t = $s ? strtotime($s) : false; return $t ? date('c', $t) : null; }
function seo_tempo_rel($s) {
    $t = strtotime($s); if (!$t) return '';
    $d = max(0, time() - $t);
    if ($d < 3600) return 'há ' . intdiv($d, 60) . ' min';
    if ($d < 86400) return 'há ' . intdiv($d, 3600) . ' h';
    $dias = intdiv($d, 86400);
    return 'há ' . $dias . ' dia' . ($dias > 1 ? 's' : '');
}
function seo_fuel_by_slug($slug) { foreach (COMBUSTIVEIS as $id => $c) if ($c['slug'] === $slug) return $id; return null; }

/** Executa $fn e guarda o resultado (JSON) na tabela cache por SEO_CACHE_TTL. */
function seo_cached($chave, callable $fn) {
    $k = 'seo:' . $chave;
    $c = cache_get($k, SEO_CACHE_TTL);
    if ($c !== null) { $d = json_decode($c, true); if ($d !== null) return $d; }
    $d = $fn();
    cache_set($k, json_encode($d, JSON_UNESCAPED_UNICODE));
    return $d;
}

/* ============================ consultas ============================ */

/** Último preço de cada posto para um combustível nos últimos N dias, do mais barato ao mais caro. */
function seo_fuel_ranking($tipo, $dias = 7, $limit = 100) {
    return seo_cached("fuel:$tipo:$dias:$limit", function () use ($tipo, $dias, $limit) {
        $st = db()->prepare("
            SELECT h.cnpj, h.valor, h.data_venda, e.nome, e.logradouro, e.numero, e.bairro, e.municipio, e.latitude, e.longitude
            FROM historico_precos h
            JOIN (SELECT cnpj, MAX(data_venda) ult FROM historico_precos
                  WHERE tipo_combustivel = ? AND data_venda > NOW() - INTERVAL ? DAY GROUP BY cnpj) u
              ON u.cnpj = h.cnpj AND u.ult = h.data_venda
            LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
            WHERE h.tipo_combustivel = ?
            GROUP BY h.cnpj
            ORDER BY h.valor ASC, h.data_venda DESC
            LIMIT " . (int)$limit);
        $st->execute([$tipo, $dias, $tipo]);
        return $st->fetchAll();
    });
}

/** Resumo dos 6 combustíveis (7 dias): menor, médio, maior, nº de postos, nº de vendas, última venda. */
function seo_fuel_resumo($dias = 7) {
    return seo_cached("fuelresumo:$dias", function () use ($dias) {
        $st = db()->prepare("
            SELECT tipo_combustivel tipo, COUNT(*) vendas, COUNT(DISTINCT cnpj) postos,
                   MIN(valor) menor, ROUND(AVG(valor), 3) medio, MAX(valor) maior, MAX(data_venda) ultima
            FROM historico_precos
            WHERE tipo_combustivel IS NOT NULL AND data_venda > NOW() - INTERVAL ? DAY
            GROUP BY tipo_combustivel");
        $st->execute([$dias]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[(int)$r['tipo']] = $r;
        // menor/médio/maior pelo ÚLTIMO preço de cada posto (coerente com o ranking) + posto mais barato
        foreach ($out as $tipo => &$r) {
            $rk = seo_fuel_ranking($tipo, $dias, 500);
            $vals = array_map(fn($x) => (float)$x['valor'], $rk);
            if ($vals) { $r['menor'] = min($vals); $r['maior'] = max($vals); $r['medio'] = round(array_sum($vals) / count($vals), 3); $r['postos'] = count($vals); }
            $r['mais_barato'] = $rk[0] ?? null;
        }
        unset($r);
        return $out;
    });
}

/** Preço médio por dia (últimos N dias) de um combustível. */
function seo_fuel_por_dia($tipo, $dias = 14) {
    return seo_cached("fueldia:$tipo:$dias", function () use ($tipo, $dias) {
        $st = db()->prepare("SELECT DATE(data_venda) dia, ROUND(AVG(valor),3) medio, MIN(valor) menor, COUNT(*) n
                             FROM historico_precos WHERE tipo_combustivel = ? AND data_venda > NOW() - INTERVAL ? DAY
                             GROUP BY DATE(data_venda) ORDER BY dia");
        $st->execute([$tipo, $dias]);
        return $st->fetchAll();
    });
}

function seo_municipios() {
    return seo_cached('municipios', function () {
        $st = db()->query("SELECT e.municipio, COUNT(*) lojas
                           FROM estabelecimentos e WHERE e.municipio IS NOT NULL AND e.municipio <> ''
                           GROUP BY e.municipio ORDER BY lojas DESC, e.municipio");
        return $st->fetchAll();
    });
}

function seo_lojas_municipio($municipio) {
    return seo_cached('lojas:' . seo_slug($municipio), function () use ($municipio) {
        $st = db()->prepare("SELECT e.cnpj, e.nome, e.logradouro, e.numero, e.bairro, e.municipio,
                                    (SELECT COUNT(*) FROM historico_precos h WHERE h.cnpj = e.cnpj) vendas,
                                    (SELECT MAX(data_venda) FROM historico_precos h WHERE h.cnpj = e.cnpj) ultima
                             FROM estabelecimentos e WHERE e.municipio = ? ORDER BY vendas DESC, e.nome");
        $st->execute([$municipio]);
        return $st->fetchAll();
    });
}

function seo_municipio_por_slug($slug) {
    foreach (seo_municipios() as $m) if (seo_slug($m['municipio']) === $slug) return $m['municipio'];
    return null;
}

/** Produto por GTIN: dados, lojas com último preço (do mais barato), histórico 30 dias. */
function seo_produto($gtin) {
    return seo_cached("prod:$gtin", function () use ($gtin) {
        $st = db()->prepare("
            SELECT h.cnpj, h.valor, h.data_venda, h.descricao, e.nome, e.bairro, e.municipio, e.logradouro, e.numero
            FROM historico_precos h
            JOIN (SELECT cnpj, MAX(data_venda) ult FROM historico_precos WHERE gtin = ? GROUP BY cnpj) u
              ON u.cnpj = h.cnpj AND u.ult = h.data_venda
            LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
            WHERE h.gtin = ?
            GROUP BY h.cnpj ORDER BY h.valor ASC LIMIT 100");
        $st->execute([$gtin, $gtin]);
        $lojas = $st->fetchAll();
        if (!$lojas) return null;
        $st = db()->prepare("SELECT SUBSTRING_INDEX(GROUP_CONCAT(descricao ORDER BY id DESC SEPARATOR '\n'), '\n', 1) descricao,
                                    COUNT(*) vendas, MIN(valor) menor, MAX(valor) maior, ROUND(AVG(valor),2) medio,
                                    MIN(data_venda) primeira, MAX(data_venda) ultima
                             FROM historico_precos WHERE gtin = ?");
        $st->execute([$gtin]);
        $info = $st->fetch();
        $st = db()->prepare("SELECT DATE(data_venda) dia, MIN(valor) menor, ROUND(AVG(valor),2) medio, COUNT(*) n
                             FROM historico_precos WHERE gtin = ? AND data_venda > NOW() - INTERVAL 30 DAY
                             GROUP BY DATE(data_venda) ORDER BY dia");
        $st->execute([$gtin]);
        return ['info' => $info, 'lojas' => $lojas, 'historico' => $st->fetchAll()];
    });
}

/** Produtos com GTIN válido e venda nos últimos 90 dias (para o sitemap e a lista). */
function seo_produtos_lista($limit = 3000) {
    return seo_cached("prodlista:$limit", function () use ($limit) {
        $st = db()->query("SELECT gtin, SUBSTRING_INDEX(GROUP_CONCAT(descricao ORDER BY id DESC SEPARATOR '\n'), '\n', 1) descricao,
                                  COUNT(*) vendas, MIN(valor) menor, MAX(data_venda) ultima
                           FROM historico_precos
                           WHERE gtin IS NOT NULL AND gtin <> '' AND gtin <> '0' AND LENGTH(gtin) >= 8
                             AND tipo_combustivel IS NULL AND data_venda > NOW() - INTERVAL 90 DAY
                           GROUP BY gtin ORDER BY vendas DESC LIMIT " . (int)$limit);
        return $st->fetchAll();
    });
}

/* ============================ layout ============================ */

function seo_layout(array $o, string $corpo) {
    $v = ECONOMIZA_VERSAO;
    $titulo = $o['titulo'];
    $desc = $o['descricao'];
    $url = $o['url'];
    $ld = $o['jsonld'] ?? [];
    $crumbs = $o['crumbs'] ?? [];
    $noindex = !empty($o['noindex']);
    $atualizado = $o['atualizado'] ?? null;

    $bc = ['@type' => 'BreadcrumbList', 'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Economiza Alequizão', 'item' => SEO_BASE_URL . '/'],
    ]];
    $pos = 2;
    foreach ($crumbs as $c) $bc['itemListElement'][] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $c[0], 'item' => $c[1]];
    $ld[] = $bc;
    $graph = ['@context' => 'https://schema.org', '@graph' => $ld];

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=600, stale-while-revalidate=1800');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $atualizado ? strtotime($atualizado) : time()) . ' GMT');
    ?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?php echo seo_h($titulo); ?></title>
    <meta name="description" content="<?php echo seo_h($desc); ?>">
    <meta name="robots" content="<?php echo $noindex ? 'noindex,follow' : 'index,follow,max-snippet:-1,max-image-preview:large'; ?>">
    <link rel="canonical" href="<?php echo seo_h($url); ?>">
    <meta name="theme-color" content="#0a7d4a">
    <meta name="geo.region" content="BR-AL"><meta name="geo.placename" content="Maceió, Alagoas">
    <meta property="og:site_name" content="Economiza Alequizão">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:title" content="<?php echo seo_h($titulo); ?>">
    <meta property="og:description" content="<?php echo seo_h($desc); ?>">
    <meta property="og:url" content="<?php echo seo_h($url); ?>">
    <meta property="og:image" content="<?php echo SEO_BASE_URL; ?>/icons/icon-512.png">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?php echo seo_h($titulo); ?>">
    <meta name="twitter:description" content="<?php echo seo_h($desc); ?>">
    <?php if ($atualizado): ?><meta property="article:modified_time" content="<?php echo seo_iso($atualizado); ?>"><?php endif; ?>
    <link rel="manifest" href="<?php echo SEO_BASE_URL; ?>/manifest.json">
    <link rel="icon" href="<?php echo SEO_BASE_URL; ?>/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="<?php echo SEO_BASE_URL; ?>/icons/apple-touch-icon.png">
    <link rel="preload" href="<?php echo SEO_BASE_URL; ?>/assets/fonts/PlusJakartaSans.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo SEO_BASE_URL; ?>/vendor/tailwind.css?v=<?php echo $v; ?>">
    <link rel="stylesheet" href="<?php echo SEO_BASE_URL; ?>/vendor/phosphor/phosphor.css?v=<?php echo $v; ?>">
    <link rel="stylesheet" href="<?php echo SEO_BASE_URL; ?>/assets/fonts.css?v=<?php echo $v; ?>">
    <link rel="stylesheet" href="<?php echo SEO_BASE_URL; ?>/assets/app.css?v=<?php echo $v; ?>">
    <style>
        .seo-tab{overflow-x:auto;scrollbar-width:none}.seo-tab::-webkit-scrollbar{display:none}
        .seo-table td,.seo-table th{padding:.55rem .6rem}.seo-table tbody tr:nth-child(odd){background:#f8faf7}
        .seo-rank{font-variant-numeric:tabular-nums}
        .seo-prose p{margin:.5rem 0}
        .seo-spark{display:flex;align-items:flex-end;gap:2px;height:48px}
        .seo-spark span{flex:1;background:var(--brand);border-radius:2px 2px 0 0;min-height:3px;opacity:.85}
    </style>
    <script type="application/ld+json"><?php echo json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
</head>
<body class="antialiased">
    <header class="app-head sticky top-0 z-40">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-center py-3">
                <a href="<?php echo SEO_BASE_URL; ?>/" class="flex items-center gap-2.5" aria-label="Economiza Alequizão">
                    <span class="logo-mark"><i class="ph-bold ph-barcode"></i></span>
                    <span class="logo-txt">Economiza<small>Alequizão<span class="hidden sm:inline"> · Alagoas</span></small></span>
                </a>
                <nav class="flex items-center gap-2 text-sm font-semibold" aria-label="Seções">
                    <a href="<?php echo SEO_BASE_URL; ?>/combustiveis" class="head-link hidden sm:inline-flex items-center"><i class="ph-bold ph-gas-pump mr-1"></i>Combustíveis</a>
                    <a href="<?php echo SEO_BASE_URL; ?>/lojas" class="head-link hidden sm:inline-flex items-center"><i class="ph-bold ph-storefront mr-1"></i>Lojas</a>
                    <a href="<?php echo SEO_BASE_URL; ?>/" class="head-btn flex items-center gap-2"><i class="ph-bold ph-magnifying-glass"></i> Pesquisar</a>
                </nav>
            </div>
        </div>
    </header>

    <main class="container mx-auto px-4 py-6 max-w-5xl">
        <?php if ($crumbs): ?>
        <nav aria-label="Você está em" class="text-xs text-gray-500 mb-4 seo-tab whitespace-nowrap">
            <a href="<?php echo SEO_BASE_URL; ?>/" class="hover:underline">Início</a>
            <?php foreach ($crumbs as $i => $c): ?>
                <span class="mx-1">›</span>
                <?php if ($i === array_key_last($crumbs)): ?><span class="text-gray-700 font-medium"><?php echo seo_h($c[0]); ?></span>
                <?php else: ?><a href="<?php echo seo_h($c[1]); ?>" class="hover:underline"><?php echo seo_h($c[0]); ?></a><?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>
        <?php echo $corpo; ?>

        <section class="mt-10 bg-white rounded-2xl shadow-md p-5 text-sm text-gray-600 seo-prose">
            <h2 class="text-base font-bold text-gray-800 mb-1"><i class="ph-bold ph-info text-green-600 mr-1"></i>De onde vêm estes preços?</h2>
            <p>Os preços são os valores reais de venda registrados em notas fiscais eletrônicas (NF-e e NFC-e) emitidas em Alagoas, obtidos da API pública do programa <strong>Economiza Alagoas</strong> da SEFAZ/AL e organizados pelo Economiza Alequizão. Todos os horários estão no fuso de Maceió (UTC−3).</p>
            <p>Os valores podem mudar a qualquer momento e refletem a última venda registrada, não necessariamente o preço de prateleira atual. <a href="<?php echo SEO_BASE_URL; ?>/" class="text-green-700 font-semibold hover:underline">Pesquise no aplicativo</a> para ver preços ao vivo perto de você, ou use a <a href="<?php echo SEO_BASE_URL; ?>/api.html" class="text-green-700 font-semibold hover:underline">API pública</a>.</p>
            <?php if ($atualizado): ?><p class="text-xs text-gray-400">Última venda registrada nesta página: <time datetime="<?php echo seo_iso($atualizado); ?>"><?php echo seo_data_br($atualizado); ?></time> (horário de Maceió).</p><?php endif; ?>
        </section>
    </main>

    <footer class="mt-8 py-8 text-center text-xs text-gray-500">
        <div class="container mx-auto px-4">
            <p class="flex flex-wrap justify-center gap-x-4 gap-y-1 mb-2">
                <a href="<?php echo SEO_BASE_URL; ?>/combustiveis" class="hover:underline">Combustíveis</a>
                <a href="<?php echo SEO_BASE_URL; ?>/lojas" class="hover:underline">Lojas</a>
                <a href="<?php echo SEO_BASE_URL; ?>/api.html" class="hover:underline">API</a>
                <a href="<?php echo SEO_BASE_URL; ?>/llms.txt" class="hover:underline">Para IAs (llms.txt)</a>
            </p>
            <p>&copy; <?php echo date('Y'); ?> Economiza Alequizão · Dados: SEFAZ/AL — Projeto Economiza Alagoas · Desenvolvido por <a href="https://instagram.com/alequizao" target="_blank" rel="noopener" class="text-green-700 font-semibold hover:underline">Alequizão</a></p>
        </div>
    </footer>
</body>
</html><?php
}

function seo_spark(array $serie, $campo = 'medio') {
    if (count($serie) < 2) return '';
    $vals = array_map(fn($r) => (float)$r[$campo], $serie);
    $min = min($vals); $max = max($vals); $amp = max($max - $min, 0.0001);
    $h = '<div class="seo-spark" role="img" aria-label="Evolução do preço médio por dia">';
    foreach ($serie as $r) {
        $pct = 15 + 85 * (((float)$r[$campo]) - $min) / $amp;
        $h .= '<span style="height:' . round($pct) . '%" title="' . seo_h(seo_data_br($r['dia'], false) . ': ' . seo_brl($r[$campo])) . '"></span>';
    }
    return $h . '</div>';
}

function seo_404($msg = 'Página não encontrada') {
    http_response_code(404);
    seo_layout([
        'titulo' => $msg . ' | Economiza Alequizão', 'descricao' => $msg, 'url' => SEO_BASE_URL . '/', 'noindex' => true,
    ], '<div class="bg-white rounded-2xl shadow-md p-8 text-center"><i class="ph-bold ph-magnifying-glass text-4xl text-gray-300"></i><h1 class="text-xl font-bold mt-3">' . seo_h($msg) . '</h1><p class="text-gray-500 mt-2">Ainda não temos registros para isso. <a href="' . SEO_BASE_URL . '/" class="text-green-700 font-semibold hover:underline">Pesquise no aplicativo</a>.</p></div>');
    exit;
}

/* ============================ páginas ============================ */

function seo_pagina_combustiveis() {
    $res = seo_fuel_resumo(7);
    $ult = null; foreach ($res as $r) if (!$ult || $r['ultima'] > $ult) $ult = $r['ultima'];
    $hoje = date('d/m/Y');
    $g = $res[1] ?? null;

    $titulo = "Preço da gasolina, etanol, diesel e GNV em Alagoas hoje ($hoje) | Economiza Alequizão";
    $desc = $g
        ? "Gasolina comum a partir de " . seo_brl($g['menor']) . " em Alagoas (média " . seo_brl($g['medio']) . " em " . $g['postos'] . " postos, últimos 7 dias). Veja o posto mais barato de cada combustível com dados oficiais da SEFAZ/AL."
        : "Preços de combustíveis em Alagoas com dados oficiais da SEFAZ/AL.";

    $faq = []; $itens = []; $pos = 1;
    $html = '<h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 leading-tight">Preço dos combustíveis em <span class="text-green-700">Alagoas</span> hoje</h1>';
    $html .= '<p class="text-gray-600 mt-2">Menor preço, média e posto mais barato de cada combustível nos últimos 7 dias, a partir das notas fiscais reais da SEFAZ/AL. Atualizado ' . seo_h(seo_tempo_rel($ult)) . '.</p>';
    $html .= '<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mt-6">';
    foreach (COMBUSTIVEIS as $id => $c) {
        $r = $res[$id] ?? null;
        $u = SEO_BASE_URL . '/combustiveis/' . $c['slug'];
        $html .= '<a href="' . $u . '" class="prod-card bg-white rounded-xl overflow-hidden flex flex-col hover:shadow-lg transition">';
        $html .= '<div class="card-head text-white px-4 py-3 flex items-center justify-between"><h2 class="text-sm font-bold uppercase">' . seo_h($c['nome']) . '</h2><i class="ph-bold ph-gas-pump text-lg"></i></div>';
        if ($r) {
            $mb = $r['mais_barato'];
            $html .= '<div class="px-4 py-4 flex-grow"><p class="text-[11px] text-gray-500 uppercase tracking-wide">Menor preço · 7 dias</p><p class="text-3xl font-extrabold text-green-600 leading-none mt-1">' . seo_brl($r['menor']) . '<span class="text-sm font-semibold text-gray-400"> /L</span></p>';
            $html .= '<p class="text-xs text-gray-500 mt-2">Média <strong>' . seo_brl($r['medio']) . '</strong> · até ' . seo_brl($r['maior']) . ' · ' . (int)$r['postos'] . ' postos · ' . (int)$r['vendas'] . ' vendas</p>';
            if ($mb) $html .= '<p class="text-xs text-gray-700 mt-2 font-medium"><i class="ph-fill ph-trophy text-yellow-500 mr-1"></i>' . seo_h(seo_titulo_caso($mb['nome'] ?: 'Posto')) . ' <span class="text-gray-400">· ' . seo_h(seo_titulo_caso($mb['bairro'] ?: $mb['municipio'])) . '</span></p>';
            $html .= '</div>';
            $faq[] = ['@type' => 'Question', 'name' => "Qual o preço da {$c['nome']} em Alagoas hoje?",
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => "Nos últimos 7 dias a {$c['nome']} foi vendida em Alagoas a partir de " . seo_brl($r['menor']) . " por litro, com preço médio de " . seo_brl($r['medio']) . " em " . (int)$r['postos'] . " postos" . ($mb ? ". O menor preço foi registrado em " . seo_titulo_caso($mb['nome']) . " (" . seo_titulo_caso($mb['municipio']) . ")" : '') . ". Fonte: notas fiscais da SEFAZ/AL via Economiza Alequizão."]];
            $itens[] = ['@type' => 'ListItem', 'position' => $pos++, 'url' => $u, 'name' => $c['nome'] . ' em Alagoas',
                'item' => ['@type' => 'Product', 'name' => $c['nome'], 'category' => 'Combustível', 'url' => $u,
                    'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'BRL', 'lowPrice' => (float)$r['menor'], 'highPrice' => (float)$r['maior'], 'offerCount' => (int)$r['postos'], 'areaServed' => 'Alagoas, Brasil']]];
        } else {
            $html .= '<div class="px-4 py-6 text-sm text-gray-400">Sem vendas registradas nos últimos 7 dias.</div>';
        }
        $html .= '</a>';
    }
    $html .= '</div>';

    $html .= '<section class="mt-8 bg-white rounded-2xl shadow-md p-5"><h2 class="text-lg font-bold text-gray-800">Como funciona</h2><div class="text-sm text-gray-600 seo-prose">';
    $html .= '<p>Cada posto entra no ranking com o <strong>último preço de venda registrado</strong> na SEFAZ. Clique em um combustível para ver todos os postos do mais barato ao mais caro, com endereço e horário da última venda.</p>';
    $html .= '<p>Dados em JSON para integrações: <a class="text-green-700 font-semibold hover:underline" href="' . SEO_BASE_URL . '/combustiveis.json">combustiveis.json</a>.</p></div></section>';

    $ld = [
        ['@type' => 'WebPage', 'name' => $titulo, 'description' => $desc, 'url' => SEO_BASE_URL . '/combustiveis', 'dateModified' => seo_iso($ult), 'inLanguage' => 'pt-BR', 'isPartOf' => ['@type' => 'WebSite', 'name' => 'Economiza Alequizão', 'url' => SEO_BASE_URL . '/']],
        ['@type' => 'ItemList', 'name' => 'Combustíveis em Alagoas', 'itemListElement' => $itens],
        ['@type' => 'Dataset', 'name' => 'Preços de combustíveis em Alagoas (últimos 7 dias)', 'description' => 'Último preço de venda por posto, agregado por tipo de combustível, a partir de NF-e/NFC-e da SEFAZ/AL.', 'url' => SEO_BASE_URL . '/combustiveis', 'license' => 'https://creativecommons.org/licenses/by/4.0/', 'spatialCoverage' => 'Alagoas, Brasil', 'dateModified' => seo_iso($ult), 'creator' => ['@type' => 'Organization', 'name' => 'Economiza Alequizão', 'url' => SEO_BASE_URL . '/'], 'distribution' => [['@type' => 'DataDownload', 'encodingFormat' => 'application/json', 'contentUrl' => SEO_BASE_URL . '/combustiveis.json']]],
    ];
    if ($faq) $ld[] = ['@type' => 'FAQPage', 'mainEntity' => $faq];

    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => SEO_BASE_URL . '/combustiveis', 'jsonld' => $ld, 'atualizado' => $ult,
        'crumbs' => [['Combustíveis', SEO_BASE_URL . '/combustiveis']]], $html);
}

function seo_pagina_combustivel($slug) {
    $tipo = seo_fuel_by_slug($slug); if (!$tipo) seo_404('Combustível não encontrado');
    $c = COMBUSTIVEIS[$tipo];
    $rk = seo_fuel_ranking($tipo, 7, 150);
    if (!$rk) seo_404('Sem vendas recentes de ' . $c['nome']);
    $dias = seo_fuel_por_dia($tipo, 14);
    $vals = array_map(fn($r) => (float)$r['valor'], $rk);
    $menor = min($vals); $maior = max($vals); $medio = array_sum($vals) / count($vals);
    $ult = max(array_column($rk, 'data_venda'));
    $url = SEO_BASE_URL . '/combustiveis/' . $slug;
    $n = count($rk);
    $titulo = "{$c['nome']} em Alagoas: {$n} postos do mais barato ao mais caro (a partir de " . seo_brl($menor) . ") | Economiza Alequizão";
    $desc = "Ranking de {$n} postos de {$c['nome']} em Alagoas pelos últimos preços de venda registrados na SEFAZ/AL: de " . seo_brl($menor) . " a " . seo_brl($maior) . " por litro (média " . seo_brl($medio) . "). Posto mais barato: " . seo_titulo_caso($rk[0]['nome'] ?: 'posto') . ".";

    $html = '<h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 leading-tight">' . seo_h($c['nome']) . ' em <span class="text-green-700">Alagoas</span>: postos do mais barato ao mais caro</h1>';
    $html .= '<p class="text-gray-600 mt-2">Último preço de venda de cada posto nos últimos 7 dias. Atualizado ' . seo_h(seo_tempo_rel($ult)) . '.</p>';
    $html .= '<div class="grid grid-cols-3 gap-3 mt-5 text-center">';
    foreach ([['Menor', $menor, 'text-green-600'], ['Média', $medio, 'text-gray-800'], ['Maior', $maior, 'text-red-500']] as $k) {
        $html .= '<div class="bg-white rounded-xl shadow-sm p-3"><p class="text-[11px] uppercase tracking-wide text-gray-400">' . $k[0] . '</p><p class="text-xl sm:text-2xl font-extrabold ' . $k[2] . ' seo-rank">' . seo_brl($k[1]) . '</p></div>';
    }
    $html .= '</div>';
    if (count($dias) >= 2) {
        $html .= '<section class="bg-white rounded-xl shadow-sm p-4 mt-4"><div class="flex items-center justify-between"><h2 class="text-sm font-bold text-gray-700">Preço médio por dia · 14 dias</h2><span class="text-xs text-gray-400">' . seo_h(seo_data_br($dias[0]['dia'], false)) . ' → ' . seo_h(seo_data_br(end($dias)['dia'], false)) . '</span></div>' . seo_spark($dias) . '</section>';
    }

    $html .= '<section class="bg-white rounded-2xl shadow-md mt-6 overflow-hidden"><table class="w-full text-sm seo-table"><thead class="bg-gray-50 text-left text-[11px] uppercase tracking-wide text-gray-500"><tr><th class="w-8">#</th><th>Posto</th><th class="hidden sm:table-cell">Bairro / cidade</th><th class="text-right">Preço/L</th><th class="text-right hidden sm:table-cell">Última venda</th></tr></thead><tbody>';
    $itens = [];
    foreach ($rk as $i => $r) {
        $nome = seo_titulo_caso($r['nome'] ?: 'Posto ' . seo_cnpj_fmt($r['cnpj']));
        $local = trim(seo_titulo_caso($r['bairro'] ?: '') . ($r['bairro'] && $r['municipio'] ? ', ' : '') . seo_titulo_caso($r['municipio'] ?: ''));
        $lu = SEO_BASE_URL . '/loja/' . $r['cnpj'];
        $html .= '<tr><td class="text-gray-400 seo-rank">' . ($i + 1) . '</td><td><a href="' . $lu . '" class="font-semibold text-gray-800 hover:text-green-700">' . seo_h($nome) . '</a><div class="text-[11px] text-gray-400 sm:hidden">' . seo_h($local) . ' · ' . seo_h(seo_tempo_rel($r['data_venda'])) . '</div></td><td class="hidden sm:table-cell text-gray-500">' . seo_h($local) . '</td><td class="text-right font-bold seo-rank ' . ($i === 0 ? 'text-green-600' : 'text-gray-800') . '">' . seo_brl($r['valor']) . '</td><td class="text-right hidden sm:table-cell text-gray-400 text-xs"><time datetime="' . seo_iso($r['data_venda']) . '">' . seo_h(seo_data_br($r['data_venda'])) . '</time></td></tr>';
        if ($i < 30) {
            $gs = ['@type' => 'GasStation', 'name' => $nome, 'url' => $lu, 'address' => ['@type' => 'PostalAddress', 'streetAddress' => trim(seo_titulo_caso($r['logradouro'] ?: '') . ($r['numero'] ? ', ' . $r['numero'] : '')), 'addressLocality' => seo_titulo_caso($r['municipio'] ?: 'Maceió'), 'addressRegion' => 'AL', 'addressCountry' => 'BR']];
            if ($r['latitude'] && $r['longitude']) $gs['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$r['latitude'], 'longitude' => (float)$r['longitude']];
            $itens[] = ['@type' => 'ListItem', 'position' => $i + 1, 'item' => ['@type' => 'Offer', 'name' => $c['nome'] . ' em ' . $nome, 'price' => (float)$r['valor'], 'priceCurrency' => 'BRL', 'unitCode' => 'LTR', 'availability' => 'https://schema.org/InStock', 'validFrom' => seo_iso($r['data_venda']), 'seller' => $gs, 'itemOffered' => ['@type' => 'Product', 'name' => $c['nome'], 'category' => 'Combustível']]];
        }
    }
    $html .= '</tbody></table></section>';
    $html .= '<p class="text-xs text-gray-400 mt-3">Ver outros combustíveis: ' . implode(' · ', array_map(fn($id, $x) => $id === $tipo ? '<strong>' . seo_h($x['curto']) . '</strong>' : '<a class="hover:underline text-green-700" href="' . SEO_BASE_URL . '/combustiveis/' . $x['slug'] . '">' . seo_h($x['curto']) . '</a>', array_keys(COMBUSTIVEIS), COMBUSTIVEIS)) . '</p>';

    $ld = [
        ['@type' => 'WebPage', 'name' => $titulo, 'description' => $desc, 'url' => $url, 'dateModified' => seo_iso($ult), 'inLanguage' => 'pt-BR'],
        ['@type' => 'ItemList', 'name' => "Postos de {$c['nome']} em Alagoas, do mais barato ao mais caro", 'numberOfItems' => $n, 'itemListOrder' => 'https://schema.org/ItemListOrderAscending', 'itemListElement' => $itens],
        ['@type' => 'FAQPage', 'mainEntity' => [
            ['@type' => 'Question', 'name' => "Onde está a {$c['nome']} mais barata em Alagoas?", 'acceptedAnswer' => ['@type' => 'Answer', 'text' => "O menor preço registrado nos últimos 7 dias foi " . seo_brl($menor) . " por litro em " . seo_titulo_caso($rk[0]['nome']) . " (" . seo_titulo_caso($rk[0]['bairro'] ?: $rk[0]['municipio']) . "), venda de " . seo_data_br($rk[0]['data_venda']) . ". Fonte: SEFAZ/AL via Economiza Alequizão."]],
            ['@type' => 'Question', 'name' => "Qual o preço médio da {$c['nome']} em Alagoas?", 'acceptedAnswer' => ['@type' => 'Answer', 'text' => "Considerando o último preço de cada um dos {$n} postos com venda nos últimos 7 dias, a média é " . seo_brl($medio) . " por litro, variando de " . seo_brl($menor) . " a " . seo_brl($maior) . "."]],
        ]],
    ];
    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => $url, 'jsonld' => $ld, 'atualizado' => $ult,
        'crumbs' => [['Combustíveis', SEO_BASE_URL . '/combustiveis'], [$c['nome'], $url]]], $html);
}

function seo_pagina_lojas() {
    $ms = seo_municipios();
    $total = array_sum(array_column($ms, 'lojas'));
    $url = SEO_BASE_URL . '/lojas';
    $titulo = "Lojas e postos com preços registrados em Alagoas ($total estabelecimentos) | Economiza Alequizão";
    $desc = "Veja os $total estabelecimentos de " . count($ms) . " municípios de Alagoas com preços de venda registrados na SEFAZ/AL: supermercados, farmácias, postos, materiais de construção e mais.";
    $html = '<h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 leading-tight">Lojas e postos de <span class="text-green-700">Alagoas</span> com preços registrados</h1>';
    $html .= '<p class="text-gray-600 mt-2">' . $total . ' estabelecimentos em ' . count($ms) . ' municípios. Escolha a cidade para ver as lojas, o que vendem e por quanto.</p>';
    $html .= '<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 mt-6">';
    $itens = []; $pos = 1;
    foreach ($ms as $m) {
        $u = SEO_BASE_URL . '/lojas/' . seo_slug($m['municipio']);
        $html .= '<a href="' . $u . '" class="bg-white rounded-xl shadow-sm p-4 hover:shadow-md transition flex items-center justify-between gap-2"><span class="font-semibold text-gray-800">' . seo_h(seo_titulo_caso($m['municipio'])) . '</span><span class="chip text-xs font-bold px-2 py-0.5 rounded-full">' . (int)$m['lojas'] . '</span></a>';
        $itens[] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => seo_titulo_caso($m['municipio']), 'url' => $u];
    }
    $html .= '</div>';
    $ld = [['@type' => 'CollectionPage', 'name' => $titulo, 'description' => $desc, 'url' => $url, 'inLanguage' => 'pt-BR'], ['@type' => 'ItemList', 'itemListElement' => $itens]];
    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => $url, 'jsonld' => $ld, 'crumbs' => [['Lojas', $url]]], $html);
}

function seo_pagina_lojas_municipio($slug) {
    $mun = seo_municipio_por_slug($slug); if (!$mun) seo_404('Município não encontrado');
    $lojas = seo_lojas_municipio($mun);
    $nomeM = seo_titulo_caso($mun);
    $url = SEO_BASE_URL . '/lojas/' . $slug;
    $ult = null; foreach ($lojas as $l) if ($l['ultima'] && (!$ult || $l['ultima'] > $ult)) $ult = $l['ultima'];
    $nL = count(array_filter($lojas, fn($l) => (int)$l['vendas'] > 0));
    $titulo = "Lojas e postos em $nomeM, AL: $nL estabelecimentos com preços | Economiza Alequizão";
    $desc = $nL . " estabelecimentos de $nomeM (Alagoas) com preços de venda registrados na SEFAZ/AL. Veja o que cada loja vende e por quanto, com a hora da última venda.";
    $html = '<h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 leading-tight">Lojas e postos em <span class="text-green-700">' . seo_h($nomeM) . '</span></h1>';
    $lojas = array_values(array_filter($lojas, fn($l) => (int)$l['vendas'] > 0));
    $totalL = count($lojas); $lojas = array_slice($lojas, 0, 300);
    $html .= '<p class="text-gray-600 mt-2">' . $totalL . ' estabelecimentos com vendas registradas' . ($totalL > 300 ? ', mostrando os 300 mais movimentados. Para encontrar qualquer outro, <a class="text-green-700 font-semibold hover:underline" href="' . SEO_BASE_URL . '/?aba=estab">pesquise pelo nome no aplicativo</a>.' : ', ordenados pelos que mais têm vendas.') . '</p>';
    $html .= '<div class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-6">';
    $itens = [];
    foreach ($lojas as $i => $l) {
        $u = SEO_BASE_URL . '/loja/' . $l['cnpj'];
        $nome = seo_titulo_caso($l['nome'] ?: 'CNPJ ' . seo_cnpj_fmt($l['cnpj']));
        $end = trim(seo_titulo_caso($l['logradouro'] ?: '') . ($l['numero'] ? ', ' . $l['numero'] : '') . ($l['bairro'] ? ' · ' . seo_titulo_caso($l['bairro']) : ''));
        $html .= '<a href="' . $u . '" class="bg-white rounded-xl shadow-sm p-4 hover:shadow-md transition"><div class="flex items-start justify-between gap-2"><h2 class="font-bold text-gray-800 leading-tight">' . seo_h($nome) . '</h2><span class="shrink-0 text-[11px] text-gray-400">' . ($l['ultima'] ? seo_h(seo_tempo_rel($l['ultima'])) : '') . '</span></div><p class="text-xs text-gray-500 mt-1">' . seo_h($end) . '</p><p class="text-[11px] text-gray-400 mt-1"><i class="ph-bold ph-receipt mr-1 text-green-600"></i>' . (int)$l['vendas'] . ' vendas registradas</p></a>';
        if ($i < 100) $itens[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $nome, 'url' => $u];
    }
    $html .= '</div>';
    $ld = [['@type' => 'CollectionPage', 'name' => $titulo, 'description' => $desc, 'url' => $url, 'inLanguage' => 'pt-BR', 'about' => ['@type' => 'City', 'name' => $nomeM, 'containedInPlace' => ['@type' => 'State', 'name' => 'Alagoas']]], ['@type' => 'ItemList', 'numberOfItems' => $totalL, 'itemListElement' => $itens]];
    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => $url, 'jsonld' => $ld, 'atualizado' => $ult, 'crumbs' => [['Lojas', SEO_BASE_URL . '/lojas'], [$nomeM, $url]]], $html);
}

function seo_pagina_loja($cnpj) {
    $cnpj = preg_replace('/\D/', '', $cnpj);
    if (strlen($cnpj) !== 14) seo_404('CNPJ inválido');
    $d = seo_cached("loja:$cnpj", function () use ($cnpj) {
        $loja = estabelecimento_obter($cnpj);
        $prod = estabelecimento_produtos($cnpj, 300);
        if (!$loja && !$prod) return null;
        return ['loja' => $loja ?: ['cnpj' => $cnpj], 'produtos' => $prod, 'vendas48' => estabelecimento_vendas_recentes($cnpj, 48, 200)];
    });
    if (!$d) seo_404('Estabelecimento não encontrado');
    $loja = $d['loja']; $prod = $d['produtos']; $v48 = $d['vendas48'];
    $nome = seo_titulo_caso($loja['nome'] ?? '') ?: 'CNPJ ' . seo_cnpj_fmt($cnpj);
    $mun = seo_titulo_caso($loja['municipio'] ?? '') ?: 'Alagoas';
    $end = trim(seo_titulo_caso($loja['logradouro'] ?? '') . (!empty($loja['numero']) ? ', ' . $loja['numero'] : ''));
    $bairro = seo_titulo_caso($loja['bairro'] ?? '');
    $url = SEO_BASE_URL . '/loja/' . $cnpj;
    $ult = $prod ? max(array_column($prod, 'ultima_venda')) : null;
    $ehPosto = (bool)array_filter($v48, fn($x) => !empty($x['tipo_combustivel'])) || preg_match('/posto|combust|auto posto/i', $nome);
    $totalVendas = array_sum(array_column($prod, 'vendas'));

    $titulo = "$nome ($mun): " . count($prod) . " produtos com preço e " . count($v48) . " vendas nas últimas 48 h | Economiza Alequizão";
    $desc = "$nome, " . ($bairro ? "$bairro, " : '') . "$mun (AL). " . count($prod) . " produtos com último preço registrado e " . count($v48) . " vendas nas últimas 48 horas, com dados oficiais da SEFAZ/AL. Total de $totalVendas vendas registradas.";

    $html = '<div class="bg-white rounded-2xl shadow-md p-5"><div class="flex items-start gap-3"><span class="logo-mark shrink-0"><i class="ph-bold ' . ($ehPosto ? 'ph-gas-pump' : 'ph-storefront') . '"></i></span><div class="min-w-0"><h1 class="text-xl sm:text-2xl font-extrabold text-gray-900 leading-tight">' . seo_h($nome) . '</h1>';
    $html .= '<p class="text-sm text-gray-500 mt-1">' . seo_h(trim($end . ($bairro ? ' · ' . $bairro : '') . ' · ' . $mun . ', AL' . (!empty($loja['cep']) ? ' · CEP ' . $loja['cep'] : ''))) . '</p>';
    $html .= '<p class="text-xs text-gray-400 mt-1">CNPJ ' . seo_cnpj_fmt($cnpj) . ' · ' . $totalVendas . ' vendas registradas · ' . count($prod) . ' produtos' . ($ult ? ' · última venda ' . seo_h(seo_tempo_rel($ult)) : '') . '</p>';
    if (!empty($loja['latitude']) && !empty($loja['longitude'])) $html .= '<p class="mt-2"><a class="text-sm text-green-700 font-semibold hover:underline" target="_blank" rel="noopener" href="https://www.google.com/maps?q=' . (float)$loja['latitude'] . ',' . (float)$loja['longitude'] . '"><i class="ph-bold ph-map-pin mr-1"></i>Ver no mapa</a></p>';
    $html .= '</div></div></div>';

    // Vendas 48 h
    $html .= '<section class="mt-6"><h2 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="ph-bold ph-clock text-green-600"></i>Vendas nas últimas 48 horas <span class="chip text-xs font-bold px-2 py-0.5 rounded-full">' . count($v48) . '</span></h2>';
    if ($v48) {
        $html .= '<div class="bg-white rounded-2xl shadow-md mt-3 overflow-hidden"><table class="w-full text-sm seo-table"><thead class="bg-gray-50 text-left text-[11px] uppercase tracking-wide text-gray-500"><tr><th>Quando</th><th>Produto</th><th class="text-right">Preço</th></tr></thead><tbody>';
        foreach ($v48 as $x) {
            $html .= '<tr><td class="text-gray-500 whitespace-nowrap text-xs"><time datetime="' . seo_iso($x['data_venda']) . '">' . seo_h(seo_data_br($x['data_venda'])) . '</time></td><td class="font-medium text-gray-800 uppercase text-xs">' . ($x['gtin'] && $x['gtin'] !== '0' && strlen($x['gtin']) >= 8 ? '<a class="hover:text-green-700" href="' . SEO_BASE_URL . '/produto/' . seo_h($x['gtin']) . '">' . seo_h($x['descricao']) . '</a>' : seo_h($x['descricao'])) . '</td><td class="text-right font-bold text-green-700 seo-rank whitespace-nowrap">' . seo_brl($x['valor']) . '</td></tr>';
        }
        $html .= '</tbody></table></div>';
    } else {
        $html .= '<p class="text-sm text-gray-500 mt-2 bg-white rounded-xl shadow-sm p-4">Nenhuma venda registrada nesta loja nas últimas 48 horas.</p>';
    }
    $html .= '</section>';

    // Produtos
    $html .= '<section class="mt-8"><h2 class="text-lg font-bold text-gray-800 flex items-center gap-2"><i class="ph-bold ph-package text-green-600"></i>Todos os produtos com preço <span class="chip text-xs font-bold px-2 py-0.5 rounded-full">' . count($prod) . '</span></h2>';
    $html .= '<div class="bg-white rounded-2xl shadow-md mt-3 overflow-hidden"><table class="w-full text-sm seo-table"><thead class="bg-gray-50 text-left text-[11px] uppercase tracking-wide text-gray-500"><tr><th>Produto</th><th class="text-right">Último preço</th><th class="text-right hidden sm:table-cell">Faixa</th><th class="text-right hidden sm:table-cell">Última venda</th></tr></thead><tbody>';
    $ofertas = [];
    foreach ($prod as $i => $p) {
        $temG = $p['gtin'] && $p['gtin'] !== '0' && strlen($p['gtin']) >= 8;
        $html .= '<tr><td class="uppercase text-xs font-medium text-gray-800">' . ($temG ? '<a class="hover:text-green-700" href="' . SEO_BASE_URL . '/produto/' . seo_h($p['gtin']) . '">' . seo_h($p['descricao']) . '</a>' : seo_h($p['descricao'] ?: 'Cód. ' . $p['codigo'])) . '<div class="text-[10px] text-gray-400 font-normal sm:hidden">' . seo_h(seo_tempo_rel($p['ultima_venda'])) . ' · ' . (int)$p['vendas'] . '×</div></td><td class="text-right font-bold text-gray-800 seo-rank whitespace-nowrap">' . seo_brl($p['valor_atual']) . '</td><td class="text-right hidden sm:table-cell text-xs text-gray-400 whitespace-nowrap">' . ($p['menor'] != $p['maior'] ? seo_brl($p['menor']) . ' – ' . seo_brl($p['maior']) : '—') . '</td><td class="text-right hidden sm:table-cell text-xs text-gray-400 whitespace-nowrap">' . seo_h(seo_data_br($p['ultima_venda'])) . '</td></tr>';
        if ($i < 100) {
            $o = ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Product', 'name' => seo_titulo_caso($p['descricao'] ?: 'Produto')], 'price' => (float)$p['valor_atual'], 'priceCurrency' => 'BRL', 'availability' => 'https://schema.org/InStock', 'validFrom' => seo_iso($p['ultima_venda'])];
            if ($temG) { $o['itemOffered']['gtin'] = $p['gtin']; $o['itemOffered']['url'] = SEO_BASE_URL . '/produto/' . $p['gtin']; }
            $ofertas[] = $o;
        }
    }
    $html .= '</tbody></table></div></section>';

    $lb = ['@type' => $ehPosto ? 'GasStation' : 'Store', '@id' => $url . '#local', 'name' => $nome, 'url' => $url, 'taxID' => seo_cnpj_fmt($cnpj),
        'address' => ['@type' => 'PostalAddress', 'streetAddress' => $end, 'addressLocality' => $mun, 'addressRegion' => 'AL', 'postalCode' => $loja['cep'] ?? null, 'addressCountry' => 'BR'],
        'hasOfferCatalog' => ['@type' => 'OfferCatalog', 'name' => 'Produtos com preço registrado', 'numberOfItems' => count($prod), 'itemListElement' => $ofertas]];
    if (!empty($loja['latitude']) && !empty($loja['longitude'])) $lb['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => (float)$loja['latitude'], 'longitude' => (float)$loja['longitude']];
    if (!empty($loja['telefone'])) $lb['telephone'] = $loja['telefone'];
    $ld = [['@type' => 'WebPage', 'name' => $titulo, 'description' => $desc, 'url' => $url, 'dateModified' => seo_iso($ult), 'inLanguage' => 'pt-BR', 'mainEntity' => ['@id' => $url . '#local']], $lb];
    $crumbs = [['Lojas', SEO_BASE_URL . '/lojas']];
    if (!empty($loja['municipio'])) $crumbs[] = [$mun, SEO_BASE_URL . '/lojas/' . seo_slug($loja['municipio'])];
    $crumbs[] = [$nome, $url];
    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => $url, 'jsonld' => $ld, 'atualizado' => $ult, 'crumbs' => $crumbs], $html);
}

function seo_pagina_produto($gtin) {
    $gtin = preg_replace('/\D/', '', $gtin);
    if (strlen($gtin) < 8 || strlen($gtin) > 14) seo_404('Código de barras inválido');
    $d = seo_produto($gtin); if (!$d) seo_404('Produto não encontrado');
    $info = $d['info']; $lojas = $d['lojas']; $hist = $d['historico'];
    $nome = seo_titulo_caso($info['descricao'] ?: 'Produto ' . $gtin);
    $url = SEO_BASE_URL . '/produto/' . $gtin;
    $menorAtual = (float)$lojas[0]['valor'];
    $maiorAtual = (float)end($lojas)['valor'];
    $titulo = "$nome: menor preço " . seo_brl($menorAtual) . " em " . count($lojas) . " lojas de Alagoas | Economiza Alequizão";
    $desc = "Onde comprar $nome (código de barras $gtin) mais barato em Alagoas: de " . seo_brl($menorAtual) . " a " . seo_brl($maiorAtual) . " em " . count($lojas) . " lojas, pelos últimos preços de venda da SEFAZ/AL. Mais barato em " . seo_titulo_caso($lojas[0]['nome'] ?: 'loja') . ".";

    $html = '<h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 leading-tight">' . seo_h($nome) . '</h1>';
    $html .= '<p class="text-gray-500 text-sm mt-1"><i class="ph-bold ph-barcode mr-1"></i>Código de barras ' . seo_h($gtin) . ' · ' . (int)$info['vendas'] . ' vendas registradas' . ($info['primeira'] ? ' desde ' . seo_h(seo_data_br($info['primeira'], false)) : '') . '</p>';
    $html .= '<div class="grid grid-cols-3 gap-3 mt-5 text-center">';
    foreach ([['Menor agora', $menorAtual, 'text-green-600'], ['Média histórica', $info['medio'], 'text-gray-800'], ['Maior agora', $maiorAtual, 'text-red-500']] as $k) {
        $html .= '<div class="bg-white rounded-xl shadow-sm p-3"><p class="text-[11px] uppercase tracking-wide text-gray-400">' . $k[0] . '</p><p class="text-xl sm:text-2xl font-extrabold ' . $k[2] . ' seo-rank">' . seo_brl($k[1]) . '</p></div>';
    }
    $html .= '</div>';
    if (count($hist) >= 2) $html .= '<section class="bg-white rounded-xl shadow-sm p-4 mt-4"><div class="flex items-center justify-between"><h2 class="text-sm font-bold text-gray-700">Menor preço por dia · 30 dias</h2><span class="text-xs text-gray-400">' . seo_h(seo_data_br($hist[0]['dia'], false)) . ' → ' . seo_h(seo_data_br(end($hist)['dia'], false)) . '</span></div>' . seo_spark($hist, 'menor') . '</section>';

    $html .= '<section class="mt-6"><h2 class="text-lg font-bold text-gray-800">Onde comprar, do mais barato ao mais caro</h2><div class="bg-white rounded-2xl shadow-md mt-3 overflow-hidden"><table class="w-full text-sm seo-table"><thead class="bg-gray-50 text-left text-[11px] uppercase tracking-wide text-gray-500"><tr><th class="w-8">#</th><th>Loja</th><th class="text-right">Preço</th><th class="text-right hidden sm:table-cell">Última venda</th></tr></thead><tbody>';
    $ofertas = [];
    foreach ($lojas as $i => $l) {
        $ln = seo_titulo_caso($l['nome'] ?: 'CNPJ ' . seo_cnpj_fmt($l['cnpj']));
        $local = trim(seo_titulo_caso($l['bairro'] ?: '') . ($l['bairro'] && $l['municipio'] ? ', ' : '') . seo_titulo_caso($l['municipio'] ?: ''));
        $lu = SEO_BASE_URL . '/loja/' . $l['cnpj'];
        $html .= '<tr><td class="text-gray-400 seo-rank">' . ($i + 1) . '</td><td><a href="' . $lu . '" class="font-semibold text-gray-800 hover:text-green-700">' . seo_h($ln) . '</a><div class="text-[11px] text-gray-400">' . seo_h($local) . '<span class="sm:hidden"> · ' . seo_h(seo_tempo_rel($l['data_venda'])) . '</span></div></td><td class="text-right font-bold seo-rank ' . ($i === 0 ? 'text-green-600' : 'text-gray-800') . '">' . seo_brl($l['valor']) . '</td><td class="text-right hidden sm:table-cell text-xs text-gray-400"><time datetime="' . seo_iso($l['data_venda']) . '">' . seo_h(seo_data_br($l['data_venda'])) . '</time></td></tr>';
        $ofertas[] = ['@type' => 'Offer', 'price' => (float)$l['valor'], 'priceCurrency' => 'BRL', 'availability' => 'https://schema.org/InStock', 'validFrom' => seo_iso($l['data_venda']), 'url' => $lu,
            'seller' => ['@type' => 'Store', 'name' => $ln, 'url' => $lu, 'address' => ['@type' => 'PostalAddress', 'addressLocality' => seo_titulo_caso($l['municipio'] ?: 'Maceió'), 'addressRegion' => 'AL', 'addressCountry' => 'BR']]];
    }
    $html .= '</tbody></table></div></section>';

    $ld = [
        ['@type' => 'WebPage', 'name' => $titulo, 'description' => $desc, 'url' => $url, 'dateModified' => seo_iso($info['ultima']), 'inLanguage' => 'pt-BR'],
        ['@type' => 'Product', 'name' => $nome, 'gtin' => $gtin, 'url' => $url, 'description' => "Preços reais de venda de $nome em Alagoas, registrados em notas fiscais (SEFAZ/AL).",
            'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'BRL', 'lowPrice' => $menorAtual, 'highPrice' => $maiorAtual, 'offerCount' => count($lojas), 'offers' => $ofertas]],
        ['@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => "Onde comprar $nome mais barato em Alagoas?", 'acceptedAnswer' => ['@type' => 'Answer', 'text' => "O menor preço registrado é " . seo_brl($menorAtual) . " em " . seo_titulo_caso($lojas[0]['nome']) . " (" . seo_titulo_caso($lojas[0]['municipio'] ?: 'Alagoas') . "), venda de " . seo_data_br($lojas[0]['data_venda']) . ". Em " . count($lojas) . " lojas o preço varia de " . seo_brl($menorAtual) . " a " . seo_brl($maiorAtual) . ". Fonte: SEFAZ/AL via Economiza Alequizão."]]]],
    ];
    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => $url, 'jsonld' => $ld, 'atualizado' => $info['ultima'], 'crumbs' => [['Produtos', SEO_BASE_URL . '/produtos'], [$nome, $url]]], $html);
}

function seo_pagina_produtos() {
    $ps = seo_produtos_lista(600);
    $url = SEO_BASE_URL . '/produtos';
    $titulo = "Produtos com preços comparados em Alagoas (" . count($ps) . " mais vendidos) | Economiza Alequizão";
    $desc = "Lista dos " . count($ps) . " produtos com mais vendas registradas em Alagoas nos últimos 90 dias, com menor preço e link para ver onde comprar mais barato. Dados oficiais da SEFAZ/AL.";
    $html = '<h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 leading-tight">Produtos com preços comparados em <span class="text-green-700">Alagoas</span></h1><p class="text-gray-600 mt-2">Os mais vendidos nos últimos 90 dias. Clique para ver onde comprar mais barato.</p>';
    $html .= '<div class="bg-white rounded-2xl shadow-md mt-6 overflow-hidden"><table class="w-full text-sm seo-table"><thead class="bg-gray-50 text-left text-[11px] uppercase tracking-wide text-gray-500"><tr><th>Produto</th><th class="text-right">Menor preço</th><th class="text-right hidden sm:table-cell">Vendas</th></tr></thead><tbody>';
    $itens = [];
    foreach ($ps as $i => $p) {
        $u = SEO_BASE_URL . '/produto/' . $p['gtin'];
        $html .= '<tr><td><a href="' . $u . '" class="font-medium text-gray-800 uppercase text-xs hover:text-green-700">' . seo_h($p['descricao']) . '</a></td><td class="text-right font-bold text-green-700 seo-rank whitespace-nowrap">' . seo_brl($p['menor']) . '</td><td class="text-right hidden sm:table-cell text-xs text-gray-400">' . (int)$p['vendas'] . '</td></tr>';
        if ($i < 100) $itens[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => seo_titulo_caso($p['descricao']), 'url' => $u];
    }
    $html .= '</tbody></table></div>';
    $ld = [['@type' => 'CollectionPage', 'name' => $titulo, 'description' => $desc, 'url' => $url, 'inLanguage' => 'pt-BR'], ['@type' => 'ItemList', 'numberOfItems' => count($ps), 'itemListElement' => $itens]];
    seo_layout(['titulo' => $titulo, 'descricao' => $desc, 'url' => $url, 'jsonld' => $ld, 'crumbs' => [['Produtos', $url]]], $html);
}

function seo_json_combustiveis() {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=600');
    $res = seo_fuel_resumo(7);
    $out = ['fonte' => 'SEFAZ/AL (Economiza Alagoas) via Economiza Alequizão', 'url' => SEO_BASE_URL . '/combustiveis', 'periodo' => 'últimos 7 dias', 'fuso' => 'America/Maceio', 'gerado_em' => date('c'), 'combustiveis' => []];
    foreach (COMBUSTIVEIS as $id => $c) {
        $r = $res[$id] ?? null; if (!$r) continue;
        $mb = $r['mais_barato'];
        $out['combustiveis'][] = ['tipo' => $id, 'slug' => $c['slug'], 'nome' => $c['nome'], 'menor' => (float)$r['menor'], 'medio' => (float)$r['medio'], 'maior' => (float)$r['maior'], 'postos' => (int)$r['postos'], 'vendas' => (int)$r['vendas'], 'ultima_venda' => $r['ultima'],
            'mais_barato' => $mb ? ['cnpj' => $mb['cnpj'], 'nome' => seo_titulo_caso($mb['nome']), 'bairro' => seo_titulo_caso($mb['bairro']), 'municipio' => seo_titulo_caso($mb['municipio']), 'valor' => (float)$mb['valor'], 'data_venda' => $mb['data_venda'], 'url' => SEO_BASE_URL . '/loja/' . $mb['cnpj']] : null,
            'ranking_url' => SEO_BASE_URL . '/combustiveis/' . $c['slug']];
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
}

function seo_sitemap() {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    $hoje = date('Y-m-d');
    $u = function ($loc, $mod, $freq, $pri) { return "  <url><loc>" . seo_h($loc) . "</loc><lastmod>" . seo_h($mod) . "</lastmod><changefreq>$freq</changefreq><priority>$pri</priority></url>\n"; };
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    echo $u(SEO_BASE_URL . '/', $hoje, 'hourly', '1.0');
    echo $u(SEO_BASE_URL . '/combustiveis', $hoje, 'hourly', '0.9');
    foreach (COMBUSTIVEIS as $c) echo $u(SEO_BASE_URL . '/combustiveis/' . $c['slug'], $hoje, 'hourly', '0.9');
    echo $u(SEO_BASE_URL . '/lojas', $hoje, 'daily', '0.7');
    echo $u(SEO_BASE_URL . '/produtos', $hoje, 'daily', '0.8');
    echo $u(SEO_BASE_URL . '/api.html', '2026-09-15', 'monthly', '0.5');
    foreach (seo_municipios() as $m) echo $u(SEO_BASE_URL . '/lojas/' . seo_slug($m['municipio']), $hoje, 'daily', '0.6');
    foreach (seo_municipios() as $m) foreach (seo_lojas_municipio($m['municipio']) as $l) {
        if ((int)$l['vendas'] === 0) continue;
        echo $u(SEO_BASE_URL . '/loja/' . $l['cnpj'], substr($l['ultima'] ?: $hoje, 0, 10), 'daily', '0.6');
    }
    foreach (seo_produtos_lista(3000) as $p) echo $u(SEO_BASE_URL . '/produto/' . $p['gtin'], substr($p['ultima'], 0, 10), 'daily', '0.5');
    echo "</urlset>\n";
}

/* ============================ roteador ============================ */

/**
 * Chamado pelo index.php antes de renderizar o app. Retorna false se a URL não for de página SEO.
 */
function seo_rotear($basePath) {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($basePath && strpos($path, $basePath) === 0) $path = substr($path, strlen($basePath));
    $path = trim(rawurldecode($path), '/');
    if ($path === '' || $path === 'index.php') return false;
    try { db_init(); } catch (Exception $e) { return false; }

    if ($path === 'sitemap.xml') { seo_sitemap(); return true; }
    if ($path === 'combustiveis.json') { seo_json_combustiveis(); return true; }
    if ($path === 'combustiveis') { seo_pagina_combustiveis(); return true; }
    if (preg_match('#^combustiveis/([a-z0-9-]+)$#', $path, $m)) { seo_pagina_combustivel($m[1]); return true; }
    if ($path === 'lojas') { seo_pagina_lojas(); return true; }
    if (preg_match('#^lojas/([a-z0-9-]+)$#', $path, $m)) { seo_pagina_lojas_municipio($m[1]); return true; }
    if (preg_match('#^loja/(\d{14})$#', $path, $m)) { seo_pagina_loja($m[1]); return true; }
    if ($path === 'produtos') { seo_pagina_produtos(); return true; }
    if (preg_match('#^produto/(\d{8,14})$#', $path, $m)) { seo_pagina_produto($m[1]); return true; }
    return false;
}
