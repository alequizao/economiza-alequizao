<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Economiza Alequizão - Alagoas
 * Clone funcional do app "Economiza Alagoas" (SEFAZ/AL) com o design Alequizão.
 * Telas: Pesquisa de Produtos + Combustível (6 tipos). Backend: api.php (proxy/cache SEFAZ).
 */
require_once __DIR__ . '/db.php';

// Endpoints internos usados pelo front-end
if (isset($_GET['consulta'])) {
    // Busca por estabelecimento: lista lojas e tudo que vendem (do nosso banco)
    if ($_GET['consulta'] === 'estabelecimento') {
        header('Content-Type: application/json; charset=utf-8');
        try { db_init(); } catch (Exception $e) {}
        $in    = json_decode(file_get_contents('php://input'), true);
        if (!is_array($in)) $in = [];
        $cnpj  = preg_replace('/\D/', '', (string)($in['cnpj'] ?? ''));
        $termo = trim($in['termo'] ?? '');

        if ($cnpj !== '') {
            // Detalhe: produtos vendidos no estabelecimento escolhido
            $loja = estabelecimento_obter($cnpj);
            echo json_encode([
                'estabelecimento' => $loja,
                'produtos'        => estabelecimento_produtos($cnpj),
                'vendas48h'       => estabelecimento_vendas_recentes($cnpj, 48),
                'agora'           => date('c'),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (mb_strlen($termo) < 2) {
            echo json_encode(['estabelecimentos' => [], 'message' => 'Informe ao menos 2 caracteres.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        consulta_log(mb_substr($termo, 0, 150), 'estabelecimento', 0);
        echo json_encode(['estabelecimentos' => estabelecimentos_buscar($termo)], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($_GET['consulta'] === 'combustivel') {
        $_GET['metodo'] = 'combustivel';
    } else {
        $_GET['metodo'] = 'produto';
    }
    require __DIR__ . '/api.php';
    exit;
}

$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');

// Páginas indexáveis (SEO/GEO): /combustiveis, /lojas, /loja/{cnpj}, /produto/{gtin}, sitemap.xml...
require_once __DIR__ . '/paginas.php';
if (seo_rotear($basePath)) exit;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Economiza Alequizão | Pesquisa de Preços e Combustíveis em Alagoas</title>
    <meta name="description" content="Compare preços de produtos e combustíveis em Alagoas em tempo real com dados oficiais da SEFAZ/AL. Pesquise por nome, código de barras ou tipo de combustível, monitore as vendas dos seus produtos e economize!">
    <meta name="keywords" content="economiza alagoas, economiza alequizão, preço, produtos, combustível, gasolina, etanol, diesel, gnv, supermercado, sefaz al, maceió, alagoas, comparar preços, nota fiscal, nfc-e, monitorar preços">
    <meta name="author" content="Alex Junior - @alequizao">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    <meta name="googlebot" content="index, follow">
    <meta name="language" content="Portuguese">
    <meta name="geo.region" content="BR-AL">
    <meta name="geo.placename" content="Maceió, Alagoas">
    <meta name="geo.position" content="-9.6498;-35.7089">
    <meta name="ICBM" content="-9.6498, -35.7089">
    <meta name="rating" content="general">
    <meta name="revisit-after" content="1 day">
    <meta name="robots" content="index,follow,max-snippet:-1,max-image-preview:large">
    <link rel="canonical" href="https://alequizao.com/economizaalagoas/">
    <link rel="alternate" hreflang="pt-br" href="https://alequizao.com/economizaalagoas/">
    <link rel="alternate" hreflang="x-default" href="https://alequizao.com/economizaalagoas/">

    <!-- Open Graph -->
    <meta property="og:site_name" content="Economiza Alequizão">
    <meta property="og:title" content="Economiza Alequizão | Preços de produtos e combustíveis em Alagoas">
    <meta property="og:description" content="Pesquise produtos e combustíveis, monitore as vendas e descubra onde está mais barato perto de você. Dados oficiais da SEFAZ/AL.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://alequizao.com/economizaalagoas/">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:image" content="https://alequizao.com/economizaalagoas/icons/icon-512.png">
    <meta property="og:image:width" content="512">
    <meta property="og:image:height" content="512">
    <meta property="og:image:alt" content="Economiza Alequizão - preços em Alagoas">

    <!-- Twitter / X -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Economiza Alequizão | Preços em Alagoas">
    <meta name="twitter:description" content="Compare preços de produtos e combustíveis em Alagoas com dados oficiais da SEFAZ/AL e monitore as vendas.">
    <meta name="twitter:image" content="https://alequizao.com/economizaalagoas/icons/icon-512.png">

    <!-- PWA -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#059669">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Economiza AL">
    <link rel="apple-touch-icon" href="icons/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="32x32" href="favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="favicon-16.png">
    <link rel="icon" href="favicon.ico" sizes="any">

    <?php $v = ECONOMIZA_VERSAO; ?>
    <link rel="preload" href="assets/fonts/PlusJakartaSans.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="vendor/tailwind.css?v=<?php echo $v; ?>">
    <link rel="stylesheet" href="vendor/phosphor/phosphor.css?v=<?php echo $v; ?>">
    <link rel="stylesheet" href="assets/fonts.css?v=<?php echo $v; ?>">
    <link rel="stylesheet" href="assets/app.css?v=<?php echo $v; ?>">
</head>
<body class="antialiased">

    <!-- Header -->
    <header class="app-head sticky top-0 z-40">
        <div class="container mx-auto px-4">
            <div class="flex justify-between items-center py-3">
                <a href="<?php echo $basePath ?: '/'; ?>" class="flex items-center gap-2.5" aria-label="Economiza Alequizão">
                    <span class="logo-mark"><i class="ph-bold ph-barcode"></i></span>
                    <span class="logo-txt">Economiza<small>Alequizão<span class="hidden sm:inline"> · Alagoas</span></small></span>
                </a>
                <div class="flex items-center gap-3">
                    <span id="sefaz-status" class="hidden sm:inline-flex items-center gap-1.5 chip text-xs font-semibold px-2.5 py-1 rounded-full" title="Verificando a SEFAZ...">
                        <span id="sefaz-dot" class="w-2 h-2 rounded-full bg-gray-300 animate-pulse"></span>
                        <span id="sefaz-txt">SEFAZ...</span>
                    </span>
                    <a href="api.html" class="head-link transition hidden sm:inline-flex items-center" title="Manual da API">
                        API <i class="ph-bold ph-book-open-text ml-1"></i>
                    </a>
                    <!-- Deslogado -->
                    <button id="btn-entrar" onclick="abrirAuth('login')" class="head-btn flex items-center gap-2">
                        <i class="ph-bold ph-user-circle"></i> Entrar
                    </button>
                    <!-- Logado -->
                    <div id="user-box" class="hidden items-center gap-2">
                        <span class="text-sm font-semibold hidden sm:inline" id="user-nome"></span>
                        <a id="link-admin" href="admin.php" class="hidden bg-amber-400 hover:bg-amber-500 text-gray-900 text-sm font-medium px-3 py-1.5 rounded-lg transition" title="Painel administrativo"><i class="ph-bold ph-gauge"></i></a>
                        <button onclick="sair()" class="head-icon text-sm" title="Sair">
                            <i class="ph-bold ph-sign-out"></i>
                        </button>
                    </div>
                </div>
            </div>
            <!-- Navegação principal -->
            <nav class="nav-wrap text-sm">
                <button onclick="trocarAba('produtos')" id="nav-produtos" class="nav-tab active transition flex items-center gap-2">
                    <i class="ph-bold ph-magnifying-glass"></i> Produtos
                </button>
                <button onclick="trocarAba('combustivel')" id="nav-combustivel" class="nav-tab transition flex items-center gap-2">
                    <i class="ph-bold ph-gas-pump"></i> Combustível
                </button>
                <button onclick="trocarAba('estab')" id="nav-estab" class="nav-tab transition flex items-center gap-2">
                    <i class="ph-bold ph-storefront"></i> Lojas
                </button>
                <button onclick="trocarAba('monitor')" id="nav-monitor" class="nav-tab hidden transition items-center gap-2">
                    <i class="ph-bold ph-bell-ringing"></i> Monitorados <span id="nav-monitor-badge" class="hidden bg-yellow-400 text-gray-900 text-[10px] font-bold px-1.5 py-0.5 rounded-full"></span>
                </button>
            </nav>
        </div>
    </header>

    <main class="flex-grow container mx-auto px-4 py-6 max-w-6xl w-full">

        <!-- ====================== ABA PRODUTOS ====================== -->
        <section id="aba-produtos">
            <div class="hero">
                <div class="ico"><i class="ph-bold ph-shopping-cart"></i></div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Pesquisa de <span class="gradient-text">Preços</span></h1>
                <p class="text-gray-600 mt-1">Digite o nome do produto (ex.: <em>arroz 5kg</em>) ou o código de barras.</p>
            </div>

            <div class="bg-white p-4 md:p-6 rounded-2xl shadow-md max-w-3xl mx-auto">
                <form id="form-busca" onsubmit="return pesquisarProduto(event)">
                    <div class="flex flex-col md:flex-row gap-3">
                        <div class="relative flex-grow">
                            <i class="ph-bold ph-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input id="termo" type="text" autocomplete="off" placeholder="Descrição ou Código de Barras" required
                                   class="w-full bg-gray-50 border border-gray-300 rounded-lg py-3 pl-11 pr-4 focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500 transition">
                        </div>
                        <div class="relative">
                            <select id="raio" class="appearance-none bg-gray-50 border border-gray-300 rounded-lg py-3 px-4 pr-9 focus:outline-none focus:ring-2 focus:ring-green-500 transition w-full md:w-auto">
                                <option value="5">5 km</option>
                                <option value="10">10 km</option>
                                <option value="15" selected>15 km</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-gray-500"><i class="ph-bold ph-caret-down text-xs"></i></div>
                        </div>
                        <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-lg font-medium transition shadow-md whitespace-nowrap">
                            <i class="ph-bold ph-magnifying-glass mr-2"></i> Pesquisar
                        </button>
                    </div>
                </form>
                <div class="flex flex-wrap items-center justify-between mt-3 gap-2 text-sm text-gray-500">
                    <div class="flex items-center" id="local-info"><i class="ph-bold ph-map-pin mr-1 text-red-500"></i> <span>Usando sua localização (ou Maceió)</span></div>
                    <div class="flex items-center" id="update-time-p"></div>
                </div>
            </div>
        </section>

        <!-- ====================== ABA COMBUSTÍVEL ====================== -->
        <section id="aba-combustivel" class="hidden">
            <div class="hero">
                <div class="ico"><i class="ph-bold ph-gas-pump"></i></div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Preços de <span class="gradient-text">Combustíveis</span></h1>
                <p class="text-gray-600 mt-1">Selecione o tipo e veja os postos mais baratos perto de você.</p>
            </div>

            <div class="bg-white rounded-2xl shadow-md overflow-hidden">
                <div class="flex overflow-x-auto border-b border-gray-100 px-2" id="fuel-tabs">
                    <!-- preenchido via JS -->
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-gray-50/70">
                    <div class="relative">
                        <select id="raio-fuel" class="appearance-none bg-white border border-gray-300 rounded-lg py-2 px-4 pr-9 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                            <option value="5">Raio 5 km</option>
                            <option value="10">Raio 10 km</option>
                            <option value="15" selected>Raio 15 km</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-gray-500"><i class="ph-bold ph-caret-down text-xs"></i></div>
                    </div>
                    <div class="flex items-center text-sm text-gray-500" id="update-time-f"></div>
                </div>
            </div>
        </section>

        <!-- ====================== ABA ESTABELECIMENTOS ====================== -->
        <section id="aba-estab" class="hidden">
            <div class="hero">
                <div class="ico"><i class="ph-bold ph-storefront"></i></div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Pesquisar por <span class="gradient-text">Estabelecimento</span></h1>
                <p class="text-gray-600 mt-1">Digite o nome da loja e veja tudo que já registramos sendo vendido nela.</p>
            </div>

            <div class="bg-white p-4 md:p-6 rounded-2xl shadow-md max-w-3xl mx-auto">
                <form id="form-estab" onsubmit="return pesquisarEstab(event)">
                    <div class="flex flex-col md:flex-row gap-3">
                        <div class="relative flex-grow">
                            <i class="ph-bold ph-storefront absolute left-4 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            <input id="termo-estab" type="text" autocomplete="off" placeholder="Nome do estabelecimento, bairro ou CNPJ" required
                                   class="w-full bg-gray-50 border border-gray-300 rounded-lg py-3 pl-11 pr-4 focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500 transition">
                        </div>
                        <button type="submit" class="bg-green-600 hover:bg-green-700 text-white px-6 py-3 rounded-lg font-medium transition shadow-md whitespace-nowrap">
                            <i class="ph-bold ph-magnifying-glass mr-2"></i> Buscar loja
                        </button>
                    </div>
                </form>
                <p class="text-xs text-gray-400 mt-2"><i class="ph-bold ph-info mr-1"></i> Mostra os dados que o sistema já coletou. Quanto mais o app é usado, mais completo fica.</p>
            </div>

            <!-- Lista de lojas encontradas -->
            <div id="estab-lista" class="grid grid-cols-1 md:grid-cols-2 gap-3 mt-5"></div>
            <div id="estab-vazio" class="hidden text-center py-14">
                <i class="ph-bold ph-storefront text-4xl text-yellow-500 mb-4"></i>
                <h3 class="text-xl font-semibold text-gray-700 mb-2">Nenhuma loja encontrada</h3>
                <p class="text-gray-600">Ainda não há registros para esse nome. Tente outro termo.</p>
            </div>

            <!-- Detalhe da loja: produtos vendidos -->
            <div id="estab-detalhe" class="hidden mt-5">
                <div class="bg-white rounded-2xl shadow-md p-5 mb-4">
                    <button onclick="voltarLojas()" class="text-sm text-green-600 hover:underline mb-2"><i class="ph-bold ph-arrow-left mr-1"></i> Voltar às lojas</button>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="estab-nome" class="text-lg font-bold text-gray-800"></h2>
                            <p id="estab-end" class="text-sm text-gray-500"></p>
                            <p id="estab-meta" class="text-xs text-gray-400 mt-1"></p>
                        </div>
                        <button onclick="cardLoja()" class="shrink-0 bg-emerald-500 hover:bg-emerald-600 text-white px-3 py-2 rounded-lg transition text-xs font-medium" title="Enviar card desta loja com imagem e link"><i class="ph-bold ph-whatsapp-logo mr-1"></i> Enviar card</button>
                    </div>
                </div>
                <div class="flex flex-col sm:flex-row gap-2 max-w-3xl mx-auto mb-4">
                    <div class="relative flex-grow">
                        <i class="ph-bold ph-funnel-simple absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input id="estab-filtro" type="text" onkeyup="renderProdutosLoja()" placeholder="Filtre os produtos desta loja..."
                               class="w-full bg-white border border-gray-300 rounded-full py-2.5 pl-11 pr-4 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition shadow-sm">
                    </div>
                    <div class="relative">
                        <select id="estab-ordenar" onchange="renderProdutosLoja()"
                                class="appearance-none w-full sm:w-auto bg-white border border-gray-300 rounded-full py-2.5 pl-4 pr-9 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition shadow-sm">
                            <option value="recente">Mais recente</option>
                            <option value="preco">Menor preço</option>
                            <option value="vendas">Mais vendido</option>
                            <option value="nome">Nome (A–Z)</option>
                        </select>
                        <i class="ph-bold ph-sort-ascending pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    </div>
                </div>
                <div class="flex justify-center gap-2 mb-4" role="tablist" aria-label="Conteúdo da loja">
                    <button id="estab-tab-48h" role="tab" aria-selected="true" onclick="abaLoja('48h')" class="bg-green-600 text-white px-4 py-2 rounded-full text-sm font-semibold shadow-sm transition border border-gray-200"><i class="ph-bold ph-clock mr-1"></i>Últimas 48 horas <span id="estab-tab-48h-n" class="ml-1 inline-block min-w-[1.5rem] text-center rounded-full bg-black/10 px-1.5 text-xs">0</span></button>
                    <button id="estab-tab-prod" role="tab" aria-selected="false" onclick="abaLoja('prod')" class="bg-white text-gray-600 px-4 py-2 rounded-full text-sm font-semibold shadow-sm transition border border-gray-200"><i class="ph-bold ph-package mr-1"></i>Todos os produtos <span id="estab-tab-prod-n" class="ml-1 inline-block min-w-[1.5rem] text-center rounded-full bg-black/10 px-1.5 text-xs">0</span></button>
                </div>
                <div id="estab-vendas48" role="tabpanel">
                    <p id="estab-vendas48-resumo" class="text-center text-gray-700 font-medium mb-2"></p>
                    <div class="flex justify-center gap-1 mb-3 text-xs" aria-label="Como ver as vendas">
                        <button id="estab-visao-produto" type="button" aria-pressed="true" onclick="visao48('produto')" class="bg-green-600 text-white px-3 py-1.5 rounded-full font-semibold border border-gray-200 transition"><i class="ph-bold ph-receipt mr-1"></i>Por produto</button>
                        <button id="estab-visao-tempo" type="button" aria-pressed="false" onclick="visao48('tempo')" class="bg-white text-gray-600 px-3 py-1.5 rounded-full font-semibold border border-gray-200 transition"><i class="ph-bold ph-clock-counter-clockwise mr-1"></i>Linha do tempo</button>
                    </div>
                    <div id="estab-vendas48-lista" class="grid grid-cols-1 md:grid-cols-2 gap-2 max-w-4xl mx-auto"></div>
                </div>
                <div id="estab-produtos-wrap" role="tabpanel" class="hidden">
                    <p id="estab-resumo" class="text-center text-gray-700 font-medium mb-3"></p>
                    <div id="estab-produtos" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4"></div>
                </div>
            </div>
        </section>

        <!-- ====================== ABA MONITORADOS ====================== -->
        <section id="aba-monitor" class="hidden">
            <div class="hero">
                <div class="ico"><i class="ph-bold ph-bell-ringing"></i></div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">Meus <span class="gradient-text">Monitorados</span></h1>
                <p class="text-gray-600 mt-1">Acompanhe tudo que foi vendido dos seus produtos e combustíveis desde a última conferida.</p>
            </div>
            <div id="monitor-vazio" class="hidden text-center py-10 bg-white rounded-2xl shadow-md max-w-2xl mx-auto">
                <i class="ph-bold ph-bell-slash text-4xl text-gray-300 mb-3"></i>
                <p class="text-gray-600">Você ainda não monitora nada. Pesquise um produto ou combustível e toque em <span class="font-semibold text-amber-500">Monitorar</span>.</p>
            </div>
            <div id="monitor-lista" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
        </section>

        <!-- ====================== ÁREA DE RESULTADOS (compartilhada) ====================== -->
        <div class="mt-6">
            <!-- Loading -->
            <div id="loading-icon" class="flex flex-col items-center justify-center py-14 hidden">
                <div class="w-14 h-14 border-4 border-green-500 border-t-transparent rounded-full animate-spin mb-4"></div>
                <p class="text-gray-600">Buscando os melhores preços...</p>
            </div>

            <!-- Erro -->
            <div id="error-message" class="hidden bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4 rounded max-w-3xl mx-auto">
                <div class="flex items-center"><i class="ph-bold ph-warning-circle mr-2"></i><p id="error-text"></p></div>
            </div>

            <!-- Resumo + filtro -->
            <div id="resumo-bar" class="hidden mb-4">
                <p id="resumo" class="text-center text-gray-700 font-medium mb-3"></p>
                <div class="flex flex-col sm:flex-row gap-2 max-w-3xl mx-auto">
                    <div class="relative flex-grow">
                        <i class="ph-bold ph-funnel-simple absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input id="filtro" type="text" onkeyup="aplicarFiltro()" placeholder="Filtre por descrição, loja, rua, bairro..."
                               class="w-full bg-white border border-gray-300 rounded-full py-2.5 pl-11 pr-4 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition shadow-sm">
                    </div>
                    <div class="relative">
                        <select id="filtro-estab" onchange="aplicarFiltro()"
                                class="appearance-none w-full sm:w-auto bg-white border border-gray-300 rounded-full py-2.5 pl-4 pr-9 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition shadow-sm">
                            <option value="">Todos os estabelecimentos</option>
                        </select>
                        <i class="ph-bold ph-storefront pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    </div>
                    <div class="relative">
                        <select id="ordenar" onchange="aplicarFiltro()"
                                class="appearance-none w-full sm:w-auto bg-white border border-gray-300 rounded-full py-2.5 pl-4 pr-9 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition shadow-sm">
                            <option value="preco">Menor preço</option>
                            <option value="preco-desc">Maior preço</option>
                            <option value="distancia">Mais próximo</option>
                            <option value="vendas">Mais vendido aqui</option>
                        </select>
                        <i class="ph-bold ph-sort-ascending pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    </div>
                </div>
            </div>

            <!-- Grid de resultados -->
            <div id="resultado" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4"></div>

            <!-- Sem resultados -->
            <div id="no-results" class="hidden text-center py-14">
                <i class="ph-bold ph-package text-4xl text-yellow-500 mb-4"></i>
                <h3 class="text-xl font-semibold text-gray-700 mb-2">Nenhum resultado encontrado</h3>
                <p class="text-gray-600">Tente outro termo ou aumente o raio. Use abreviações comuns das notas fiscais.</p>
            </div>
        </div>
    </main>

    <!-- Modal Histórico -->
    <!-- Prévia do card para compartilhar -->
    <div id="cardModal" class="hidden fixed inset-0 z-[70] bg-black/60 backdrop-blur-sm flex items-end sm:items-center justify-center p-3 sm:p-6">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[94vh] flex flex-col overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
                <h3 class="font-bold text-gray-800 text-sm"><i class="ph-bold ph-whatsapp-logo text-green-600 mr-1"></i> Card para enviar</h3>
                <button onclick="fecharCard()" class="text-gray-400 hover:text-gray-700 p-1" aria-label="Fechar"><i class="ph-bold ph-x text-lg"></i></button>
            </div>
            <div class="overflow-y-auto px-4 pt-3 flex-1 min-h-0">
                <img id="cardImg" alt="Prévia do card" class="w-full rounded-xl shadow-md opacity-0 transition-opacity duration-300 bg-gray-100" style="aspect-ratio:1080/1350">
                <p id="cardStatus" class="text-xs text-gray-500 text-center mt-3"></p>
            </div>
            <div class="px-4 py-3 border-t border-gray-100 grid grid-cols-3 gap-2">
                <button onclick="baixarCard()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-2 py-2.5 rounded-lg text-xs font-medium"><i class="ph-bold ph-package mr-1"></i> Salvar</button>
                <button onclick="copiarTextoCard()" class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-2 py-2.5 rounded-lg text-xs font-medium"><i class="ph-bold ph-receipt mr-1"></i> Copiar texto</button>
                <button id="cardBtnEnviar" onclick="enviarCard()" class="bg-emerald-500 hover:bg-emerald-600 text-white px-2 py-2.5 rounded-lg text-xs font-bold"><i class="ph-bold ph-whatsapp-logo mr-1"></i> Enviar</button>
            </div>
        </div>
    </div>
    <div id="historicoModal" class="fixed inset-0 bg-gray-900/60 z-50 hidden flex items-center justify-center p-4 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden transform scale-95 transition-all duration-300" id="historicoModalContent">
            <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-gray-50/80">
                <h3 class="text-lg font-bold text-gray-800 flex items-center"><i class="ph-bold ph-clock-counter-clockwise text-green-600 mr-2"></i> Evolução de Preços</h3>
                <button onclick="fecharModalHistorico()" class="text-gray-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-full transition"><i class="ph-bold ph-x text-xl"></i></button>
            </div>
            <div class="p-6">
                <div class="mb-4 pb-3 border-b border-gray-100/60">
                    <div id="historicoProdNome" class="text-base text-gray-800 font-bold uppercase tracking-tight">Produto</div>
                    <div id="historicoLojaNome" class="text-xs uppercase font-medium bg-green-100 text-green-700 px-2 py-0.5 rounded inline-block mt-1">Estabelecimento</div>
                </div>
                <div class="overflow-y-auto max-h-64 pr-1">
                    <table class="w-full text-left border-collapse">
                        <thead><tr class="text-xs text-gray-400 uppercase tracking-wide border-b border-gray-100">
                            <th class="pb-2 font-semibold">Data da venda</th><th class="pb-2 font-semibold text-right">Preço</th>
                        </tr></thead>
                        <tbody id="historicoLista"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Autenticação -->
    <div id="authModal" class="fixed inset-0 bg-gray-900/60 z-50 hidden flex items-center justify-center p-4 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm overflow-hidden transform scale-95 transition-all duration-300" id="authModalContent">
            <div class="card-head text-white px-6 py-4 flex justify-between items-center">
                <h3 class="text-lg font-bold flex items-center"><i class="ph-bold ph-lock-key mr-2"></i> <span id="auth-titulo">Entrar</span></h3>
                <button onclick="fecharAuth()" class="text-white/70 hover:text-white transition"><i class="ph-bold ph-x text-xl"></i></button>
            </div>
            <form onsubmit="return enviarAuth(event)" class="p-6 space-y-4">
                <div id="auth-erro" class="hidden bg-red-100 border-l-4 border-red-500 text-red-700 p-3 rounded text-sm"></div>
                <div id="campo-nome" class="hidden">
                    <label class="block text-sm font-medium text-gray-600 mb-1">Nome</label>
                    <input id="auth-nome" type="text" autocomplete="name" class="w-full bg-gray-50 border border-gray-300 rounded-lg py-2.5 px-3 focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                </div>
                <div>
                    <label id="auth-email-label" class="block text-sm font-medium text-gray-600 mb-1">E-mail ou usuário</label>
                    <input id="auth-email" type="text" autocomplete="username" autocapitalize="none" spellcheck="false" required class="w-full bg-gray-50 border border-gray-300 rounded-lg py-2.5 px-3 focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Senha</label>
                    <input id="auth-senha" type="password" autocomplete="current-password" required minlength="6" class="w-full bg-gray-50 border border-gray-300 rounded-lg py-2.5 px-3 focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                </div>
                <button type="submit" id="auth-submit" class="w-full bg-green-600 hover:bg-green-700 text-white py-2.5 rounded-lg font-medium transition shadow-md">Entrar</button>
                <p class="text-center text-sm text-gray-500">
                    <span id="auth-troca-texto">Ainda não tem conta?</span>
                    <button type="button" onclick="alternarAuth()" id="auth-troca-btn" class="text-green-600 font-medium hover:underline ml-1">Cadastre-se</button>
                </p>
            </form>
        </div>
    </div>

    <!-- Modal Detalhe do Monitoramento -->
    <div id="monitorModal" class="fixed inset-0 bg-gray-900/60 z-50 hidden flex items-center justify-center p-4 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden transform scale-95 transition-all duration-300 flex flex-col max-h-[90vh]" id="monitorModalContent">
            <div class="card-head text-white px-6 py-4 flex justify-between items-center">
                <h3 class="text-base font-bold flex items-center gap-2 min-w-0"><i class="ph-bold ph-bell-ringing shrink-0"></i> <span id="monitor-titulo" class="truncate">Monitoramento</span></h3>
                <button onclick="fecharMonitor()" class="text-white/70 hover:text-white transition shrink-0"><i class="ph-bold ph-x text-xl"></i></button>
            </div>
            <div class="flex border-b border-gray-100 text-sm font-medium">
                <button onclick="abaMonitorDetalhe('novas')" id="md-tab-novas" class="md-tab active flex-1 py-2.5 text-green-600 border-b-2 border-green-600">Novas <span id="md-novas-count" class="bg-amber-400 text-gray-900 text-[10px] font-bold px-1.5 py-0.5 rounded-full"></span></button>
                <button onclick="abaMonitorDetalhe('historico')" id="md-tab-historico" class="md-tab flex-1 py-2.5 text-gray-500 border-b-2 border-transparent">Histórico</button>
                <button onclick="abaMonitorDetalhe('lojas')" id="md-tab-lojas" class="md-tab flex-1 py-2.5 text-gray-500 border-b-2 border-transparent">Lojas</button>
            </div>
            <!-- Filtro + ordenação (vale para Novas e Histórico) -->
            <div id="md-filtros" class="flex flex-col sm:flex-row gap-2 px-4 pt-3">
                <div class="relative flex-grow">
                    <i class="ph-bold ph-funnel-simple absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input id="md-filtro" type="text" onkeyup="renderMonitorListas()" placeholder="Filtrar por loja, bairro..."
                           class="w-full bg-white border border-gray-300 rounded-full py-2 pl-9 pr-3 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                </div>
                <div class="relative">
                    <select id="md-ordenar" onchange="renderMonitorListas()"
                            class="appearance-none w-full sm:w-auto bg-white border border-gray-300 rounded-full py-2 pl-3 pr-8 text-sm focus:outline-none focus:ring-2 focus:ring-green-500 transition">
                        <option value="recente">Mais recente</option>
                        <option value="preco">Menor preço</option>
                        <option value="distancia">Mais próximo</option>
                    </select>
                    <i class="ph-bold ph-sort-ascending pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                </div>
            </div>
            <div class="overflow-y-auto p-4 flex-grow">
                <div id="md-loading" class="hidden text-center py-10"><div class="w-10 h-10 border-4 border-green-500 border-t-transparent rounded-full animate-spin mx-auto"></div></div>
                <div id="md-novas" class="space-y-2"></div>
                <div id="md-historico" class="space-y-2 hidden"></div>
                <div id="md-lojas" class="space-y-2 hidden"></div>
            </div>
        </div>
    </div>

    <!-- Botão flutuante de suporte WhatsApp -->
    <a href="https://wa.me/5582988717072?text=Ol%C3%A1%2C%20preciso%20de%20suporte%20no%20Economiza%20Alequiz%C3%A3o" target="_blank" rel="noopener"
       class="fixed bottom-5 right-5 z-40 bg-green-500 hover:bg-green-600 text-white w-14 h-14 rounded-full shadow-lg flex items-center justify-center text-2xl transition transform hover:scale-110" title="Suporte via WhatsApp" aria-label="Suporte via WhatsApp">
        <i class="ph-bold ph-whatsapp-logo"></i>
    </a>

    <!-- Footer -->
    <footer class="bg-gray-800 text-white py-8 mt-auto">
        <div class="container mx-auto px-4 max-w-6xl">
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-6">
                <div>
                    <div class="flex items-center mb-3"><i class="ph-bold ph-barcode text-2xl text-green-400 mr-2"></i><span class="text-lg font-bold">Economiza Alequizão</span></div>
                    <p class="text-gray-400 text-sm">Compare preços de produtos e combustíveis em Alagoas com dados oficiais da SEFAZ/AL e economize.</p>
                </div>
                <div>
                    <h4 class="font-semibold mb-3">Recursos</h4>
                    <ul class="space-y-1.5 text-sm">
                        <li><a href="#" onclick="trocarAba('produtos');return false;" class="text-gray-400 hover:text-white transition">Pesquisar produtos</a></li>
                        <li><a href="#" onclick="trocarAba('combustivel');return false;" class="text-gray-400 hover:text-white transition">Preços de combustíveis</a></li>
                        <li><a href="api.html" class="text-gray-400 hover:text-white transition">Manual da API</a></li>
                        <li><a href="Manual_API_Economiza_Alequizao.pdf" target="_blank" class="text-gray-400 hover:text-white transition">Manual (PDF)</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-semibold mb-3">Preços em Alagoas</h4>
                    <ul class="space-y-1.5 text-sm">
                        <li><a href="<?php echo $basePath; ?>/combustiveis" class="text-gray-400 hover:text-white transition">Gasolina, etanol, diesel e GNV hoje</a></li>
                        <li><a href="<?php echo $basePath; ?>/combustiveis/gasolina-comum" class="text-gray-400 hover:text-white transition">Postos com gasolina mais barata</a></li>
                        <li><a href="<?php echo $basePath; ?>/produtos" class="text-gray-400 hover:text-white transition">Produtos mais vendidos e menor preço</a></li>
                        <li><a href="<?php echo $basePath; ?>/lojas" class="text-gray-400 hover:text-white transition">Lojas e postos por cidade</a></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-semibold mb-3">Contato &amp; Suporte</h4>
                    <ul class="space-y-1.5 text-sm">
                        <li><a href="https://wa.me/5582988717072" target="_blank" rel="noopener" class="flex items-center text-gray-400 hover:text-green-400 transition"><i class="ph-bold ph-whatsapp-logo text-green-400 mr-2"></i> Suporte: (82) 98871-7072</a></li>
                        <li class="flex items-center"><i class="ph-bold ph-envelope-simple text-gray-400 mr-2"></i><span class="text-gray-400">alequizao.dev@gmail.com</span></li>
                        <li class="flex items-center"><i class="ph-bold ph-map-pin text-gray-400 mr-2"></i><span class="text-gray-400">Maceió, AL</span></li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-gray-700 mt-6 pt-5 text-center text-gray-400 text-sm">
                <p>&copy; 2026 Economiza Alequizão. Dados fornecidos pela SEFAZ/AL — Projeto Economiza Alagoas. Desenvolvido por <a href="https://instagram.com/alequizao" target="_blank" rel="noopener" class="text-green-400 font-semibold hover:underline">Alequizão</a>.</p>
            </div>
        </div>
    </footer>

    <script>
        const BASE_PATH = '<?php echo $basePath; ?>';
        const APP_VERSAO = '<?php echo $v; ?>';
    </script>
    <script src="assets/app.js?v=<?php echo $v; ?>" defer></script>
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@graph": [
        {
          "@type": "WebSite",
          "@id": "https://alequizao.com/economizaalagoas/#website",
          "url": "https://alequizao.com/economizaalagoas/",
          "name": "Economiza Alequizão",
          "description": "Pesquisa e comparação de preços de produtos e combustíveis em Alagoas com dados oficiais da SEFAZ/AL.",
          "inLanguage": "pt-BR",
          "publisher": { "@id": "https://alequizao.com/#organization" },
          "potentialAction": {
            "@type": "SearchAction",
            "target": { "@type": "EntryPoint", "urlTemplate": "https://alequizao.com/economizaalagoas/?q={search_term_string}" },
            "query-input": "required name=search_term_string"
          }
        },
        {
          "@type": "Organization",
          "@id": "https://alequizao.com/#organization",
          "name": "Economiza Alequizão",
          "url": "https://alequizao.com/economizaalagoas/",
          "logo": "https://alequizao.com/economizaalagoas/icons/icon-512.png",
          "founder": { "@type": "Person", "name": "Alex Junior Calado", "alternateName": "Alequizão" },
          "areaServed": { "@type": "State", "name": "Alagoas" },
          "contactPoint": {
            "@type": "ContactPoint",
            "telephone": "+55-82-98871-7072",
            "contactType": "customer support",
            "areaServed": "BR",
            "availableLanguage": "Portuguese"
          }
        },
        {
          "@type": "WebApplication",
          "@id": "https://alequizao.com/economizaalagoas/#app",
          "name": "Economiza Alequizão",
          "url": "https://alequizao.com/economizaalagoas/",
          "description": "Compare preços de produtos e combustíveis em Alagoas, monitore as vendas dos seus produtos e economize. Dados oficiais da SEFAZ/AL.",
          "applicationCategory": "ShoppingApplication",
          "operatingSystem": "All",
          "browserRequirements": "Requires JavaScript",
          "inLanguage": "pt-BR",
          "isAccessibleForFree": true,
          "offers": { "@type": "Offer", "price": "0", "priceCurrency": "BRL" },
          "featureList": [
            "Pesquisa de preços de produtos por nome ou código de barras",
            "Preços de combustíveis (gasolina, etanol, diesel, GNV)",
            "Monitoramento de vendas de produtos e combustíveis",
            "Histórico de evolução de preços",
            "Aplicativo PWA instalável"
          ],
          "creator": { "@id": "https://alequizao.com/#organization" }
        },
        {
          "@type": "BreadcrumbList",
          "itemListElement": [
            { "@type": "ListItem", "position": 1, "name": "Alequizão", "item": "https://alequizao.com/" },
            { "@type": "ListItem", "position": 2, "name": "Economiza Alagoas", "item": "https://alequizao.com/economizaalagoas/" }
          ]
        },
        {
          "@type": "FAQPage",
          "mainEntity": [
            {
              "@type": "Question",
              "name": "De onde vêm os preços do Economiza Alequizão?",
              "acceptedAnswer": { "@type": "Answer", "text": "Os preços vêm das notas fiscais eletrônicas (NF-e e NFC-e) registradas na SEFAZ/AL, por meio do projeto oficial Economiza Alagoas." }
            },
            {
              "@type": "Question",
              "name": "Como funciona o monitoramento de produtos?",
              "acceptedAnswer": { "@type": "Answer", "text": "Crie uma conta gratuita e toque em Monitorar em qualquer produto ou combustível. O sistema acumula as vendas e mostra tudo que foi vendido desde a sua última conferida." }
            },
            {
              "@type": "Question",
              "name": "O Economiza Alequizão é gratuito?",
              "acceptedAnswer": { "@type": "Answer", "text": "Sim. A consulta de preços, o monitoramento e o aplicativo são totalmente gratuitos." }
            },
            {
              "@type": "Question",
              "name": "Posso instalar como aplicativo no celular?",
              "acceptedAnswer": { "@type": "Answer", "text": "Sim. É um aplicativo PWA: abra no navegador do celular e escolha Adicionar à tela inicial para instalar." }
            }
          ]
        }
      ]
    }
    </script>
</body>
</html>
