<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Coletor de vendas dos produtos monitorados (Economiza Alequizão).
 *
 * Consulta a SEFAZ para cada produto monitorado e acumula as vendas no
 * histórico, permitindo o monitoramento contínuo mesmo sem o usuário pesquisar.
 *
 * USO VIA CRON (recomendado a cada 30 min):
 *   CLI:  php /www/wwwroot/alequizao.com/economizaalagoas/coletar.php
 *   WEB:  curl "https://alequizao.com/economizaalagoas/coletar.php?token=SEU_TOKEN"
 *
 * O token (COLLECTOR_TOKEN) fica no .env. Pela linha de comando o token é dispensado.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/sefaz.php';

$ehCli = (PHP_SAPI === 'cli');

if (!$ehCli) {
    header('Content-Type: text/plain; charset=utf-8');
    $cfg = env_config();
    $tokenEsperado = $cfg['COLLECTOR_TOKEN'] ?? '';
    $tokenRecebido = $_GET['token'] ?? '';
    if ($tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenRecebido)) {
        http_response_code(403);
        echo "Acesso negado. Token inválido.\n";
        exit;
    }
}

@set_time_limit(0);
try { db_init(); } catch (Exception $e) { fwrite(STDERR, "Banco indisponível\n"); exit(1); }

$cfg      = env_config();
$appToken = $cfg['API_KEY'];
$alvos    = monitor_distintos();

$inicio = time();
$total  = count($alvos);
$ok = 0; $vendas = 0; $erros = 0;

echo "[" . date('d/m/Y H:i:s') . " Maceió] Coletando {$total} produto(s) monitorado(s)...\n";

foreach ($alvos as $a) {
    if (($a['tipo'] ?? '') === 'combustivel') {
        $metodo  = 'combustivel';
        $produto = ['tipoCombustivel' => (int)$a['tipo_combustivel']];
        $rotulo  = 'combustível ' . $a['tipo_combustivel'];
    } else {
        $metodo  = 'produto';
        $produto = !empty($a['gtin']) ? ['gtin' => (string)$a['gtin']] : ['descricao' => $a['termo']];
        $rotulo  = $a['gtin'] ?: $a['termo'];
    }
    $body = [
        'produto'            => $produto,
        'estabelecimento'    => ['geolocalizacao' => [
            'latitude'  => $a['latitude']  !== null ? (float)$a['latitude']  : -9.6498,
            'longitude' => $a['longitude'] !== null ? (float)$a['longitude'] : -35.7089,
            'raio'      => (int)($a['raio'] ?: 15),
        ]],
        'dias'               => 10,
        'pagina'             => 1,
        'registrosPorPagina' => 500,
    ];

    [$status, $raw, $data, $tag] = sefaz_consultar($metodo, $body, $appToken, false);

    if ($status >= 400 || $tag === 'ERR') {
        $erros++;
        echo "  ✗ {$rotulo}: erro (HTTP {$status})\n";
    } else {
        $n = is_array($data) && !empty($data['conteudo']) ? count($data['conteudo']) : 0;
        $vendas += $n; $ok++;
        echo "  ✓ {$rotulo}: {$n} registro(s)\n";
    }
    usleep(400000); // 0,4s entre chamadas (evita sobrecarregar a SEFAZ)
}

$seg = time() - $inicio;
echo "Concluído: {$ok}/{$total} ok, {$erros} erro(s), {$vendas} registro(s) processado(s) em {$seg}s.\n";

/* ---------- Manutenção: expurga respostas da SEFAZ guardadas há mais de 24 h ---------- */
$exp = cache_expurgar(24);
if ($exp) echo "Cache: {$exp} resposta(s) antiga(s) apagada(s).\n";

/* ---------- Alerta por e-mail: preço caiu nas últimas 24 h (1 aviso por item a cada 24 h) ---------- */
require_once __DIR__ . '/email.php';
monitor_alerta_migrar();
$avisos = 0;
foreach (monitor_todos_com_email() as $m) {
    if (empty($m['email'])) continue;
    if (!empty($m['alerta_em']) && strtotime($m['alerta_em']) > time() - 24 * 3600) continue;
    [$novo, $antes] = monitor_menores_precos($m, 24);
    if (!$novo || $antes === null) continue;
    $vNovo = (float)$novo['valor'];
    if ($vNovo <= 0 || $vNovo >= $antes * 0.99) continue;            // só queda real (≥ 1 %)
    if ($m['alerta_valor'] !== null && $vNovo >= (float)$m['alerta_valor']) continue; // já avisou preço igual/menor
    $queda = $antes - $vNovo; $pct = round($queda / $antes * 100, 1);
    $fmt = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
    $loja = trim(($novo['nome'] ?: 'Loja') . ' · ' . implode(', ', array_filter([$novo['bairro'], $novo['municipio']])));
    $quando = $novo['data_venda'] ? date('d/m \à\s H:i', strtotime($novo['data_venda'])) : '';
    $corpo = '<p>Olá, ' . htmlspecialchars($m['usuario_nome'] ?: '') . '! O item que você monitora ficou mais barato:</p>'
           . '<p style="font-size:18px;font-weight:700;margin:14px 0 4px">' . htmlspecialchars($m['rotulo']) . '</p>'
           . '<p style="margin:0"><span style="font-size:30px;font-weight:800;color:#0a7d4a">' . $fmt($vNovo) . '</span> '
           . '<span style="color:#64748B;text-decoration:line-through">' . $fmt($antes) . '</span> '
           . '<span style="background:#dcfce7;color:#166534;font-weight:700;padding:3px 8px;border-radius:999px;font-size:13px">-' . $pct . '%</span></p>'
           . '<p style="color:#475569;margin-top:10px">' . htmlspecialchars($novo['descricao'] ?: '') . '<br>🏪 ' . htmlspecialchars($loja) . ($quando ? '<br>🕒 Venda registrada em ' . $quando : '') . '</p>'
           . '<p style="font-size:13px;color:#64748B">Comparação: menor preço das últimas 24 h contra o menor dos 7 dias anteriores, na sua área de ' . (int)($m['raio'] ?: 15) . ' km.</p>';
    $html = email_modelo('Preço caiu ' . $pct . '%: ' . $m['rotulo'], $corpo, 'Ver no Economiza Alequizão', 'https://alequizao.com/economizaalagoas/?aba=monitor');
    $erro = null;
    if (email_enviar($m['email'], '📉 ' . $m['rotulo'] . ' caiu para ' . $fmt($vNovo), $html, $erro)) {
        monitor_alerta_marcar($m['id'], $vNovo); $avisos++;
        echo "  📧 alerta: {$m['rotulo']} {$fmt($antes)} → {$fmt($vNovo)} para {$m['email']}\n";
    } else {
        echo "  ✗ e-mail falhou ({$m['email']}): {$erro}\n";
    }
}
echo "Alertas de queda enviados: {$avisos}.\n";
