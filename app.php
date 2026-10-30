<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Economiza Alequizão - Backend de aplicação (contas + monitoramento)
 * Endpoints JSON usados pelo front-end (index.php).
 *   POST app.php?acao=registrar | login | logout | sessao
 *                | monitor_add | monitor_list | monitor_ver | monitor_remove
 */
require_once __DIR__ . '/db.php';

// Sessão por cookie
session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function uid() { return $_SESSION['uid'] ?? null; }
function exigir_login() {
    if (!uid()) out(['ok' => false, 'message' => 'Faça login para continuar.'], 401);
    return (int)uid();
}

try { db_init(); } catch (Exception $e) { out(['ok' => false, 'message' => 'Banco indisponível.'], 500); }

$acao  = $_GET['acao'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = [];

switch ($acao) {

    /* ------------------- AUTENTICAÇÃO ------------------- */
    case 'registrar': {
        $nome  = trim($input['nome'] ?? '');
        $email = strtolower(trim($input['email'] ?? ''));
        $senha = (string)($input['senha'] ?? '');
        if (mb_strlen_safe($nome) < 2)             out(['ok' => false, 'message' => 'Informe seu nome.'], 422);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'message' => 'E-mail inválido.'], 422);
        if (strlen($senha) < 6)                    out(['ok' => false, 'message' => 'A senha deve ter ao menos 6 caracteres.'], 422);
        if (usuario_por_email($email))             out(['ok' => false, 'message' => 'Este e-mail já está cadastrado.'], 409);
        try {
            $id = usuario_criar($nome, $email, $senha);
        } catch (Exception $e) {
            out(['ok' => false, 'message' => 'Não foi possível cadastrar. Tente outro e-mail.'], 500);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        out(['ok' => true, 'usuario' => ['id' => $id, 'nome' => $nome, 'email' => $email, 'is_admin' => false]]);
    }

    case 'login': {
        $email = strtolower(trim($input['email'] ?? ''));
        $senha = (string)($input['senha'] ?? '');
        $u = usuario_por_email($email);
        if (!$u || !password_verify($senha, $u['senha_hash'])) {
            out(['ok' => false, 'message' => 'Usuário/e-mail ou senha incorretos.'], 401);
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$u['id'];
        out(['ok' => true, 'usuario' => ['id' => (int)$u['id'], 'nome' => $u['nome'], 'email' => $u['email'], 'is_admin' => !empty($u['is_admin'])]]);
    }

    case 'logout': {
        $_SESSION = [];
        session_destroy();
        out(['ok' => true]);
    }

    case 'sessao': {
        $id = uid();
        if (!$id) out(['ok' => true, 'usuario' => null]);
        $u = usuario_por_id($id);
        out(['ok' => true, 'usuario' => $u ? ['id' => (int)$u['id'], 'nome' => $u['nome'], 'email' => $u['email'], 'is_admin' => !empty($u['is_admin'])] : null]);
    }

    case 'admin_stats': {
        $userId = exigir_login();
        $u = usuario_por_id($userId);
        if (!$u || empty($u['is_admin'])) out(['ok' => false, 'message' => 'Acesso restrito ao administrador.'], 403);
        out([
            'ok' => true,
            'estatisticas'      => admin_estatisticas(),
            'usuarios'          => admin_usuarios(),
            'top_termos'        => admin_top_termos(),
            'top_estabelecimentos' => analytics_top_estabelecimentos(),
            'top_produtos'      => analytics_top_produtos(),
            'fluxo_vendas'      => analytics_fluxo_vendas(14),
        ]);
    }

    case 'admin_fluxo': {
        $userId = exigir_login();
        $u = usuario_por_id($userId);
        if (!$u || empty($u['is_admin'])) out(['ok' => false, 'message' => 'Acesso restrito ao administrador.'], 403);
        $dias = (int)($input['dias'] ?? 14);
        out(['ok' => true, 'fluxo_vendas' => analytics_fluxo_vendas($dias)]);
    }

    /* ------------------- MONITORAMENTO ------------------- */
    case 'monitor_add': {
        $userId = exigir_login();
        $gtin   = preg_replace('/\D/', '', (string)($input['gtin'] ?? ''));
        $desc   = trim($input['descricao'] ?? '');
        $tipoComb = isset($input['tipoCombustivel']) ? (int)$input['tipoCombustivel'] : null;
        $lat    = isset($input['latitude'])  ? (float)$input['latitude']  : null;
        $lon    = isset($input['longitude']) ? (float)$input['longitude'] : null;
        $raio   = (int)($input['raio'] ?? 15); if ($raio < 1) $raio = 1; if ($raio > 15) $raio = 15;

        $gtinVal = null;
        if ($tipoComb !== null && $tipoComb >= 1 && $tipoComb <= 6) {
            $tipo = 'combustivel';
            $termo = $desc ?: ('Combustível ' . $tipoComb);   // nome do combustível
        } elseif (strlen($gtin) >= 8) {
            $tipo = 'gtin'; $termo = $gtin; $gtinVal = $gtin; $tipoComb = null;
        } elseif (mb_strlen_safe($desc) >= 2) {
            $tipo = 'descricao'; $termo = $desc; $tipoComb = null;
        } else {
            out(['ok' => false, 'message' => 'Informe um código de barras, a descrição do produto ou um tipo de combustível.'], 422);
        }
        $rotulo = trim($input['rotulo'] ?? '') ?: ($desc ?: ('Cód. ' . $gtin));
        try {
            $id = monitor_criar($userId, mb_substr_safe($rotulo, 150), $tipo, mb_substr_safe($termo, 150), $gtinVal, $tipoComb, $lat, $lon, $raio);
        } catch (Exception $e) {
            // Provável duplicado (uniq usuario+tipo+termo)
            out(['ok' => false, 'message' => 'Você já monitora este item.'], 409);
        }
        out(['ok' => true, 'id' => $id]);
    }

    case 'monitor_list': {
        $userId = exigir_login();
        out(['ok' => true, 'monitoramentos' => array_map('monitor_publico', monitor_listar($userId))]);
    }

    case 'monitor_remove': {
        $userId = exigir_login();
        $ok = monitor_remover((int)($input['id'] ?? 0), $userId);
        out(['ok' => $ok]);
    }

    // Consulta a SEFAZ ao vivo, acumula e devolve as vendas novas desde a última visita
    case 'monitor_ver': {
        $userId = exigir_login();
        $mon = monitor_obter((int)($input['id'] ?? 0), $userId);
        if (!$mon) out(['ok' => false, 'message' => 'Monitoramento não encontrado.'], 404);

        // 1) Atualização ao vivo na SEFAZ (alimenta o histórico)
        require_once __DIR__ . '/sefaz.php';
        $cfg = env_config();
        if ($mon['tipo'] === 'combustivel') {
            $metodoLive = 'combustivel';
            $produto = ['tipoCombustivel' => (int)$mon['tipo_combustivel']];
        } else {
            $metodoLive = 'produto';
            $produto = !empty($mon['gtin']) ? ['gtin' => (string)$mon['gtin']] : ['descricao' => $mon['termo']];
        }
        $body = [
            'produto'            => $produto,
            'estabelecimento'    => ['geolocalizacao' => [
                'latitude'  => $mon['latitude']  !== null ? (float)$mon['latitude']  : -9.6498,
                'longitude' => $mon['longitude'] !== null ? (float)$mon['longitude'] : -35.7089,
                'raio'      => (int)($mon['raio'] ?: 15),
            ]],
            'dias'               => 10,
            'pagina'             => 1,
            'registrosPorPagina' => 200,
        ];
        @sefaz_consultar($metodoLive, $body, $cfg['API_KEY'], false);

        // 2) Recarrega o monitor (id base) e busca novidades
        $mon  = monitor_obter($mon['id'], $userId);
        $novas = monitor_novas_vendas($mon);
        $hist  = monitor_historico($mon);
        $maxId = monitor_max_id($mon);

        // 3) Marca como visto (zera o contador de novidades)
        monitor_marcar_visto($mon['id'], $userId, $maxId);

        out([
            'ok' => true,
            'monitor'   => monitor_publico($mon),
            'novas'     => array_map('venda_publica', $novas),
            'historico' => array_map('venda_publica', $hist),
            'lojas'     => array_map('loja_ranking_publico', monitor_ranking_lojas($mon)),
        ]);
    }

    default:
        out(['ok' => false, 'message' => 'Ação inválida.'], 400);
}

/* --------------------- Helpers de saída --------------------- */
function monitor_publico($m) {
    return [
        'id'             => (int)$m['id'],
        'rotulo'         => $m['rotulo'],
        'tipo'           => $m['tipo'],
        'termo'          => $m['termo'],
        'gtin'           => $m['gtin'],
        'tipo_combustivel' => isset($m['tipo_combustivel']) ? (int)$m['tipo_combustivel'] : null,
        'raio'           => (int)$m['raio'],
        'novidades'      => isset($m['novidades']) ? (int)$m['novidades'] : 0,
        'ultima_checagem'=> $m['ultima_checagem'] ?? null,
        'criado_em'      => $m['criado_em'] ?? null,
    ];
}
function venda_publica($v) {
    return [
        'descricao'  => $v['descricao'],
        'gtin'       => $v['gtin'],
        'valor'      => (float)$v['valor'],
        'data_venda' => $v['data_venda'],
        'coletado_em'=> $v['coletado_em'],
        'loja'       => $v['nome'] ?: ('CNPJ ' . $v['cnpj']),
        'cnpj'       => $v['cnpj'],
        'endereco'   => trim(implode(', ', array_filter([$v['logradouro'], $v['numero']]))),
        'bairro'     => trim(implode(', ', array_filter([$v['bairro'], $v['municipio'], $v['cep']]))),
        'latitude'   => $v['latitude'] !== null ? (float)$v['latitude'] : null,
        'longitude'  => $v['longitude'] !== null ? (float)$v['longitude'] : null,
    ];
}
function loja_ranking_publico($l) {
    return [
        'cnpj'        => $l['cnpj'],
        'loja'        => $l['nome'] ?: ('CNPJ ' . $l['cnpj']),
        'endereco'    => trim(implode(', ', array_filter([$l['logradouro'], $l['numero']]))),
        'bairro'      => trim(implode(', ', array_filter([$l['bairro'], $l['municipio']]))),
        'vendas'      => (int)$l['vendas'],
        'valor_atual' => $l['valor_atual'] !== null ? (float)$l['valor_atual'] : null,
        'menor'       => $l['menor'] !== null ? (float)$l['menor'] : null,
        'maior'       => $l['maior'] !== null ? (float)$l['maior'] : null,
        'ultima_venda'=> $l['ultima_venda'] ?? null,
        'latitude'    => $l['latitude'] !== null ? (float)$l['latitude'] : null,
        'longitude'   => $l['longitude'] !== null ? (float)$l['longitude'] : null,
    ];
}
function mb_strlen_safe($s)        { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); }
function mb_substr_safe($s, $n)    { return function_exists('mb_substr') ? mb_substr($s, 0, $n) : substr($s, 0, $n); }
