<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Camada de acesso ao banco de dados - Economiza Alequizão
 * Banco: economiza (MySQL) | credenciais no .env
 */

// Todo o sistema trabalha no horário de Maceió (Alagoas não tem horário de verão)
date_default_timezone_set('America/Maceio');

// Versão do sistema (versao.json). Usada no ?v= dos assets e na atualização automática das páginas abertas.
if (!defined('ECONOMIZA_VERSAO')) {
    $__vj = @json_decode(@file_get_contents(__DIR__ . '/versao.json'), true);
    define('ECONOMIZA_VERSAO', (is_array($__vj) && !empty($__vj['versao'])) ? (string)$__vj['versao'] : '1.0.0');
    unset($__vj);
}

// Carrega variáveis do .env (com valores padrão de fallback)
function env_config() {
    static $cfg = null;
    if ($cfg !== null) return $cfg;

    $cfg = [
        'API_KEY'         => '',   // AppToken da SEFAZ/AL — defina no .env
        'DB_HOST'         => '127.0.0.1',
        'DB_NAME'         => 'economiza',
        'DB_USER'         => '',
        'DB_PASS'         => '',
        'COLLECTOR_TOKEN' => '',
        'ADMIN_NOME'      => 'Administrador',
        'ADMIN_EMAIL'     => '',
        'ADMIN_SENHA'     => '',
        'SMTP_HOST'       => 'smtp.gmail.com',
        'SMTP_PORTA'      => '465',
        'SMTP_USER'       => '',
        'SMTP_PASS'       => '',
        'SMTP_NOME'       => 'Economiza Alequizão',
    ];

    $envPath = __DIR__ . '/.env';
    if (file_exists($envPath)) {
        $vars = parse_ini_file($envPath);
        if (is_array($vars)) {
            foreach ($cfg as $k => $v) {
                if (isset($vars[$k]) && $vars[$k] !== '') $cfg[$k] = trim($vars[$k]);
            }
        }
    }
    return $cfg;
}

// Conexão PDO singleton
function db() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $c = env_config();
    $dsn = "mysql:host={$c['DB_HOST']};dbname={$c['DB_NAME']};charset=utf8mb4";
    $pdo = new PDO($dsn, $c['DB_USER'], $c['DB_PASS'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    try { $pdo->exec("SET time_zone = '-03:00'"); } catch (Exception $e) {}
    return $pdo;
}

// Cria as tabelas na primeira execução
function db_init() {
    $pdo = db();

    $pdo->exec("CREATE TABLE IF NOT EXISTS cache (
        chave     VARCHAR(191) NOT NULL PRIMARY KEY,
        conteudo  LONGTEXT     NOT NULL,
        criado_em INT          NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS historico_precos (
        id          BIGINT AUTO_INCREMENT PRIMARY KEY,
        cnpj        VARCHAR(20)  NOT NULL,
        codigo      VARCHAR(60)  NOT NULL,
        gtin        VARCHAR(20)  DEFAULT NULL,
        descricao   VARCHAR(150) DEFAULT NULL,
        valor       DECIMAL(13,4) NOT NULL,
        data_venda  DATETIME     DEFAULT NULL,
        tipo_combustivel TINYINT  DEFAULT NULL,
        coletado_em TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_item (cnpj, codigo, valor, data_venda),
        KEY idx_gtin (gtin, cnpj),
        KEY idx_codigo (codigo, cnpj),
        KEY idx_comb (tipo_combustivel)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migração: garante a coluna em bancos já existentes
    try { $pdo->exec("ALTER TABLE historico_precos ADD COLUMN tipo_combustivel TINYINT DEFAULT NULL"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE historico_precos ADD KEY idx_comb (tipo_combustivel)"); } catch (Exception $e) {}
    try { $pdo->exec("ALTER TABLE historico_precos ADD KEY idx_cnpj_data (cnpj, data_venda)"); } catch (Exception $e) {}

    $pdo->exec("CREATE TABLE IF NOT EXISTS consultas_log (
        id         BIGINT AUTO_INCREMENT PRIMARY KEY,
        termo      VARCHAR(150) DEFAULT NULL,
        tipo       VARCHAR(20)  DEFAULT NULL,
        resultados INT          DEFAULT 0,
        ip         VARCHAR(45)  DEFAULT NULL,
        criado_em  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        KEY idx_termo (termo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Usuários do sistema (login/senha)
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id         BIGINT AUTO_INCREMENT PRIMARY KEY,
        nome       VARCHAR(80)  NOT NULL,
        email      VARCHAR(150) NOT NULL,
        senha_hash VARCHAR(255) NOT NULL,
        is_admin   TINYINT      NOT NULL DEFAULT 0,
        criado_em  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { $pdo->exec("ALTER TABLE usuarios ADD COLUMN is_admin TINYINT NOT NULL DEFAULT 0"); } catch (Exception $e) {}

    // Cache de dados do estabelecimento (para enriquecer o monitoramento)
    $pdo->exec("CREATE TABLE IF NOT EXISTS estabelecimentos (
        cnpj         VARCHAR(20) NOT NULL PRIMARY KEY,
        nome         VARCHAR(150) DEFAULT NULL,
        logradouro   VARCHAR(150) DEFAULT NULL,
        numero       VARCHAR(20)  DEFAULT NULL,
        bairro       VARCHAR(80)  DEFAULT NULL,
        municipio    VARCHAR(80)  DEFAULT NULL,
        cep          VARCHAR(12)  DEFAULT NULL,
        latitude     DECIMAL(10,7) DEFAULT NULL,
        longitude    DECIMAL(10,7) DEFAULT NULL,
        telefone     VARCHAR(40)  DEFAULT NULL,
        atualizado_em TIMESTAMP   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Produtos monitorados por usuário
    $pdo->exec("CREATE TABLE IF NOT EXISTS monitoramentos (
        id            BIGINT AUTO_INCREMENT PRIMARY KEY,
        usuario_id    BIGINT NOT NULL,
        rotulo        VARCHAR(150) NOT NULL,
        tipo          VARCHAR(12)  NOT NULL,          -- 'gtin' | 'descricao' | 'combustivel'
        termo         VARCHAR(150) NOT NULL,
        gtin          VARCHAR(20)  DEFAULT NULL,
        tipo_combustivel TINYINT   DEFAULT NULL,
        latitude      DECIMAL(10,7) DEFAULT NULL,
        longitude     DECIMAL(10,7) DEFAULT NULL,
        raio          INT          DEFAULT 15,
        ultimo_historico_id BIGINT NOT NULL DEFAULT 0,
        ultima_checagem TIMESTAMP  NULL DEFAULT NULL,
        criado_em     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_mon (usuario_id, tipo, termo),
        KEY idx_user (usuario_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { $pdo->exec("ALTER TABLE monitoramentos ADD COLUMN tipo_combustivel TINYINT DEFAULT NULL"); } catch (Exception $e) {}

    usuario_seed_admin();
}

// Cria o administrador padrão (definido no .env) caso ainda não exista nenhum admin
function usuario_seed_admin() {
    try {
        $c = env_config();
        $email = strtolower(trim($c['ADMIN_EMAIL'] ?? ''));
        $senha = (string)($c['ADMIN_SENHA'] ?? '');
        $nome  = $c['ADMIN_NOME'] ?? 'Administrador';
        if ($email === '' || $senha === '') return;

        $existe = db()->query("SELECT COUNT(*) FROM usuarios WHERE is_admin = 1")->fetchColumn();
        if ((int)$existe > 0) return;

        $st = db()->prepare("INSERT INTO usuarios (nome, email, senha_hash, is_admin)
            VALUES (?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE is_admin = 1");
        $st->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
    } catch (Exception $e) { /* silencioso */ }
}

/* ----------------------- CACHE ----------------------- */

function cache_get($chave, $ttl) {
    try {
        $st = db()->prepare("SELECT conteudo, criado_em FROM cache WHERE chave = ?");
        $st->execute([$chave]);
        $row = $st->fetch();
        if ($row && (time() - (int)$row['criado_em']) < $ttl) {
            return $row['conteudo'];
        }
    } catch (Exception $e) { /* silencioso */ }
    return null;
}

// Retorna cache mesmo expirado (fallback quando a SEFAZ está fora do ar)
function cache_get_stale($chave) {
    try {
        $st = db()->prepare("SELECT conteudo FROM cache WHERE chave = ?");
        $st->execute([$chave]);
        $row = $st->fetch();
        return $row ? $row['conteudo'] : null;
    } catch (Exception $e) { return null; }
}

function cache_set($chave, $conteudo) {
    try {
        $st = db()->prepare("INSERT INTO cache (chave, conteudo, criado_em) VALUES (?, ?, ?)
                             ON DUPLICATE KEY UPDATE conteudo = VALUES(conteudo), criado_em = VALUES(criado_em)");
        $st->execute([$chave, $conteudo, time()]);
    } catch (Exception $e) { /* silencioso */ }
}

/* --------------------- HISTÓRICO --------------------- */

// Registra o preço de um item (ignora duplicados pela chave única)
function historico_registrar($cnpj, $codigo, $gtin, $descricao, $valor, $dataVenda, $tipoComb = null) {
    try {
        $st = db()->prepare("INSERT INTO historico_precos
            (cnpj, codigo, gtin, descricao, valor, data_venda, tipo_combustivel)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE tipo_combustivel = COALESCE(VALUES(tipo_combustivel), tipo_combustivel)");
        $st->execute([$cnpj, $codigo, $gtin, $descricao, $valor, $dataVenda, $tipoComb !== null ? (int)$tipoComb : null]);
    } catch (Exception $e) { /* silencioso */ }
}

// Retorna até 10 últimos preços de um item (cnpj + código)
function historico_listar($cnpj, $codigo) {
    try {
        $st = db()->prepare("SELECT valor AS price, data_venda AS date
            FROM historico_precos
            WHERE cnpj = ? AND codigo = ?
            ORDER BY data_venda ASC, id ASC
            LIMIT 10");
        $st->execute([$cnpj, $codigo]);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Quantas vendas deste produto já registramos neste estabelecimento
function historico_contar($cnpj, $codigo) {
    try {
        $st = db()->prepare("SELECT COUNT(*) FROM historico_precos WHERE cnpj = ? AND codigo = ?");
        $st->execute([$cnpj, $codigo]);
        return (int)$st->fetchColumn();
    } catch (Exception $e) { return 0; }
}

function consulta_log($termo, $tipo, $resultados) {
    try {
        $st = db()->prepare("INSERT INTO consultas_log (termo, tipo, resultados, ip) VALUES (?, ?, ?, ?)");
        $st->execute([$termo, $tipo, (int)$resultados, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (Exception $e) { /* silencioso */ }
}

/* ----------------- ESTABELECIMENTOS ----------------- */

// Guarda/atualiza os dados da loja para uso no monitoramento
function estabelecimento_registrar($cnpj, $est) {
    if (!$cnpj) return;
    try {
        $end = $est['endereco'] ?? [];
        $st = db()->prepare("INSERT INTO estabelecimentos
            (cnpj, nome, logradouro, numero, bairro, municipio, cep, latitude, longitude, telefone)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
              nome=VALUES(nome), logradouro=VALUES(logradouro), numero=VALUES(numero),
              bairro=VALUES(bairro), municipio=VALUES(municipio), cep=VALUES(cep),
              latitude=VALUES(latitude), longitude=VALUES(longitude), telefone=VALUES(telefone)");
        $st->execute([
            (string)$cnpj,
            $est['nomeFantasia'] ?? $est['razaoSocial'] ?? null,
            $end['nomeLogradouro'] ?? null,
            $end['numeroImovel'] ?? null,
            $end['bairro'] ?? null,
            $end['municipio'] ?? null,
            $end['cep'] ?? null,
            isset($end['latitude'])  ? (float)$end['latitude']  : null,
            isset($end['longitude']) ? (float)$end['longitude'] : null,
            $est['telefone'] ?? null,
        ]);
    } catch (Exception $e) { /* silencioso */ }
}

// Busca estabelecimentos por nome/endereço (no nosso banco acumulado)
function estabelecimentos_buscar($termo, $limit = 30) {
    try {
        $like = '%' . trim($termo) . '%';
        $st = db()->prepare("SELECT e.cnpj, e.nome, e.logradouro, e.numero, e.bairro, e.municipio, e.cep,
                                    e.latitude, e.longitude,
                                    (SELECT COUNT(*) FROM historico_precos h WHERE h.cnpj = e.cnpj) AS vendas,
                                    (SELECT COUNT(DISTINCT h.codigo) FROM historico_precos h WHERE h.cnpj = e.cnpj) AS produtos
                             FROM estabelecimentos e
                             WHERE e.nome LIKE ? OR e.logradouro LIKE ? OR e.bairro LIKE ? OR e.cnpj LIKE ?
                             ORDER BY vendas DESC, e.nome ASC
                             LIMIT " . (int)$limit);
        $st->execute([$like, $like, $like, $like]);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Tudo que já registramos sendo vendido num estabelecimento (preço mais recente por produto)
function estabelecimento_produtos($cnpj, $limit = 500) {
    try {
        $st = db()->prepare("SELECT h.codigo, h.gtin,
                                    SUBSTRING_INDEX(GROUP_CONCAT(h.descricao ORDER BY h.id DESC SEPARATOR '\\n'), '\\n', 1) AS descricao,
                                    COUNT(*)     AS vendas,
                                    MIN(h.valor) AS menor,
                                    MAX(h.valor) AS maior,
                                    CAST(SUBSTRING_INDEX(GROUP_CONCAT(h.valor ORDER BY COALESCE(h.data_venda, h.coletado_em) DESC, h.id DESC), ',', 1) AS DECIMAL(13,4)) AS valor_atual,
                                    MAX(COALESCE(h.data_venda, h.coletado_em)) AS ultima_venda
                             FROM historico_precos h
                             WHERE h.cnpj = ?
                             GROUP BY h.codigo, h.gtin
                             ORDER BY ultima_venda DESC
                             LIMIT " . (int)$limit);
        $st->execute([(string)$cnpj]);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Dados de um estabelecimento pelo CNPJ
function estabelecimento_obter($cnpj) {
    try {
        $st = db()->prepare("SELECT * FROM estabelecimentos WHERE cnpj = ? LIMIT 1");
        $st->execute([(string)$cnpj]);
        return $st->fetch() ?: null;
    } catch (Exception $e) { return null; }
}

/* --------------------- USUÁRIOS --------------------- */

function usuario_criar($nome, $email, $senha) {
    $hash = password_hash($senha, PASSWORD_DEFAULT);
    $st = db()->prepare("INSERT INTO usuarios (nome, email, senha_hash) VALUES (?, ?, ?)");
    $st->execute([$nome, $email, $hash]);
    return (int)db()->lastInsertId();
}

function usuario_por_email($email) {
    $st = db()->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
    $st->execute([$email]);
    return $st->fetch() ?: null;
}

function usuario_por_id($id) {
    $st = db()->prepare("SELECT id, nome, email, is_admin, criado_em FROM usuarios WHERE id = ? LIMIT 1");
    $st->execute([(int)$id]);
    return $st->fetch() ?: null;
}

/* ----------------------- ADMIN ----------------------- */

function admin_estatisticas() {
    $get = function($sql) { try { return (int)db()->query($sql)->fetchColumn(); } catch (Exception $e) { return 0; } };
    return [
        'usuarios'        => $get("SELECT COUNT(*) FROM usuarios"),
        'monitoramentos'  => $get("SELECT COUNT(*) FROM monitoramentos"),
        'historico'       => $get("SELECT COUNT(*) FROM historico_precos"),
        'estabelecimentos'=> $get("SELECT COUNT(*) FROM estabelecimentos"),
        'consultas'       => $get("SELECT COUNT(*) FROM consultas_log"),
        'consultas_24h'   => $get("SELECT COUNT(*) FROM consultas_log WHERE criado_em >= NOW() - INTERVAL 1 DAY"),
    ];
}

function admin_usuarios($limit = 200) {
    try {
        $st = db()->prepare("SELECT u.id, u.nome, u.email, u.is_admin, u.criado_em,
                                    (SELECT COUNT(*) FROM monitoramentos m WHERE m.usuario_id = u.id) AS monitoramentos
                             FROM usuarios u ORDER BY u.criado_em DESC LIMIT " . (int)$limit);
        $st->execute();
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

function admin_top_termos($limit = 15) {
    try {
        $st = db()->prepare("SELECT termo, tipo, COUNT(*) AS total FROM consultas_log
                             WHERE termo IS NOT NULL AND termo <> ''
                             GROUP BY termo, tipo ORDER BY total DESC LIMIT " . (int)$limit);
        $st->execute();
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

/* ---------------------- ANÁLISES ---------------------- */

// Estabelecimentos que mais vendem (nº de vendas registradas no histórico)
function analytics_top_estabelecimentos($limit = 15) {
    try {
        $st = db()->prepare("SELECT h.cnpj,
                                    COUNT(*)                 AS vendas,
                                    COUNT(DISTINCT h.codigo) AS produtos,
                                    MAX(COALESCE(h.data_venda, h.coletado_em)) AS ultima_venda,
                                    e.nome, e.bairro, e.municipio, e.latitude, e.longitude
                             FROM historico_precos h
                             LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
                             GROUP BY h.cnpj
                             ORDER BY vendas DESC
                             LIMIT " . (int)$limit);
        $st->execute();
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Produtos com mais vendas registradas (visão geral do que mais gira)
function analytics_top_produtos($limit = 15) {
    try {
        $st = db()->prepare("SELECT h.descricao,
                                    COUNT(*)               AS vendas,
                                    COUNT(DISTINCT h.cnpj) AS lojas,
                                    MIN(h.valor)           AS menor,
                                    MAX(h.valor)           AS maior
                             FROM historico_precos h
                             WHERE h.descricao IS NOT NULL AND h.descricao <> ''
                             GROUP BY h.descricao
                             ORDER BY vendas DESC
                             LIMIT " . (int)$limit);
        $st->execute();
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Fluxo de vendas por dia nos últimos N dias
function analytics_fluxo_vendas($dias = 14) {
    try {
        $dias = max(1, min(90, (int)$dias));
        $st = db()->prepare("SELECT DATE(COALESCE(data_venda, coletado_em)) AS dia,
                                    COUNT(*) AS vendas
                             FROM historico_precos
                             WHERE COALESCE(data_venda, coletado_em) >= (CURDATE() - INTERVAL " . $dias . " DAY)
                             GROUP BY dia
                             ORDER BY dia ASC");
        $st->execute();
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Estabelecimentos mais próximos de um ponto (raio em km) — usa fórmula de Haversine
function analytics_estabelecimentos_proximos($lat, $lon, $raioKm = 15, $limit = 20) {
    try {
        if ($lat === null || $lon === null) return [];
        $st = db()->prepare("SELECT e.cnpj, e.nome, e.bairro, e.municipio, e.latitude, e.longitude,
                                    (SELECT COUNT(*) FROM historico_precos h WHERE h.cnpj = e.cnpj) AS vendas,
                                    (6371 * ACOS(
                                        LEAST(1, COS(RADIANS(?)) * COS(RADIANS(e.latitude)) *
                                        COS(RADIANS(e.longitude) - RADIANS(?)) +
                                        SIN(RADIANS(?)) * SIN(RADIANS(e.latitude))))) AS distancia_km
                             FROM estabelecimentos e
                             WHERE e.latitude IS NOT NULL AND e.longitude IS NOT NULL
                             HAVING distancia_km <= ?
                             ORDER BY distancia_km ASC
                             LIMIT " . (int)$limit);
        $st->execute([(float)$lat, (float)$lon, (float)$lat, (float)$raioKm]);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

/* ------------------ MONITORAMENTOS ------------------ */

// Monta a cláusula WHERE de casamento do item monitorado:
//  - combustível: por tipo exato (confiável, descrição varia muito)
//  - produto com gtin: por código de barras
//  - produto sem gtin: por descrição (aproximado)
function _monitor_match($mon) {
    if (($mon['tipo'] ?? '') === 'combustivel') return ['h.tipo_combustivel = ?', [(int)$mon['tipo_combustivel']]];
    if (!empty($mon['gtin']))                   return ['h.gtin = ?', [(string)$mon['gtin']]];
    return ['h.descricao LIKE ?', ['%' . $mon['termo'] . '%']];
}

// Maior id de histórico já existente para o item (linha de base ao criar)
function monitor_max_id($mon) {
    try {
        [$w, $p] = _monitor_match($mon);
        $st = db()->prepare("SELECT COALESCE(MAX(h.id),0) FROM historico_precos h WHERE $w");
        $st->execute($p);
        return (int)$st->fetchColumn();
    } catch (Exception $e) { return (int)($mon['ultimo_historico_id'] ?? 0); }
}

function monitor_criar($uid, $rotulo, $tipo, $termo, $gtin, $tipoComb, $lat, $lon, $raio) {
    $base = monitor_max_id(['tipo' => $tipo, 'termo' => $termo, 'gtin' => $gtin, 'tipo_combustivel' => $tipoComb]);
    $st = db()->prepare("INSERT INTO monitoramentos
        (usuario_id, rotulo, tipo, termo, gtin, tipo_combustivel, latitude, longitude, raio, ultimo_historico_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $st->execute([(int)$uid, $rotulo, $tipo, $termo, $gtin ?: null,
        $tipoComb !== null ? (int)$tipoComb : null,
        $lat !== null ? (float)$lat : null, $lon !== null ? (float)$lon : null,
        (int)$raio, $base]);
    return (int)db()->lastInsertId();
}

function monitor_obter($id, $uid) {
    $st = db()->prepare("SELECT * FROM monitoramentos WHERE id = ? AND usuario_id = ? LIMIT 1");
    $st->execute([(int)$id, (int)$uid]);
    return $st->fetch() ?: null;
}

function monitor_remover($id, $uid) {
    $st = db()->prepare("DELETE FROM monitoramentos WHERE id = ? AND usuario_id = ?");
    $st->execute([(int)$id, (int)$uid]);
    return $st->rowCount() > 0;
}

// Conta vendas novas (ainda não vistas) de um monitoramento
function monitor_contar_novidades($mon) {
    try {
        [$w, $p] = _monitor_match($mon);
        $st = db()->prepare("SELECT COUNT(*) FROM historico_precos h WHERE $w AND h.id > ?");
        $st->execute(array_merge($p, [(int)$mon['ultimo_historico_id']]));
        return (int)$st->fetchColumn();
    } catch (Exception $e) { return 0; }
}

function monitor_listar($uid) {
    $st = db()->prepare("SELECT * FROM monitoramentos WHERE usuario_id = ? ORDER BY criado_em DESC");
    $st->execute([(int)$uid]);
    $rows = $st->fetchAll();
    foreach ($rows as &$m) { $m['novidades'] = monitor_contar_novidades($m); }
    return $rows;
}

// Vendas novas do produto desde a última visualização (com dados da loja)
function monitor_novas_vendas($mon, $limit = 300) {
    try {
        [$w, $p] = _monitor_match($mon);
        $sql = "SELECT h.id, h.cnpj, h.gtin, h.descricao, h.valor, h.data_venda, h.coletado_em,
                       e.nome, e.logradouro, e.numero, e.bairro, e.municipio, e.cep,
                       e.latitude, e.longitude
                FROM historico_precos h
                LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
                WHERE $w AND h.id > ?
                ORDER BY h.data_venda DESC, h.id DESC
                LIMIT " . (int)$limit;
        $st = db()->prepare($sql);
        $st->execute(array_merge($p, [(int)$mon['ultimo_historico_id']]));
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Histórico recente do produto (visto ou não), para a aba "Histórico completo"
function monitor_historico($mon, $limit = 300) {
    try {
        [$w, $p] = _monitor_match($mon);
        $sql = "SELECT h.id, h.cnpj, h.gtin, h.descricao, h.valor, h.data_venda, h.coletado_em,
                       e.nome, e.logradouro, e.numero, e.bairro, e.municipio, e.cep,
                       e.latitude, e.longitude
                FROM historico_precos h
                LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
                WHERE $w
                ORDER BY h.data_venda DESC, h.id DESC
                LIMIT " . (int)$limit;
        $st = db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Ranking de estabelecimentos que mais vendem o item monitorado (+ preço atual e distância)
function monitor_ranking_lojas($mon, $limit = 50) {
    try {
        [$w, $p] = _monitor_match($mon);
        $sql = "SELECT h.cnpj,
                       COUNT(*)     AS vendas,
                       MIN(h.valor) AS menor,
                       MAX(h.valor) AS maior,
                       CAST(SUBSTRING_INDEX(GROUP_CONCAT(h.valor ORDER BY COALESCE(h.data_venda, h.coletado_em) DESC, h.id DESC), ',', 1) AS DECIMAL(13,4)) AS valor_atual,
                       MAX(COALESCE(h.data_venda, h.coletado_em)) AS ultima_venda,
                       e.nome, e.logradouro, e.numero, e.bairro, e.municipio,
                       e.latitude, e.longitude
                FROM historico_precos h
                LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
                WHERE $w
                GROUP BY h.cnpj
                ORDER BY vendas DESC, valor_atual ASC
                LIMIT " . (int)$limit;
        $st = db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

// Marca o monitoramento como visto até o id informado
function monitor_marcar_visto($id, $uid, $maxId) {
    try {
        $st = db()->prepare("UPDATE monitoramentos
            SET ultimo_historico_id = GREATEST(ultimo_historico_id, ?), ultima_checagem = NOW()
            WHERE id = ? AND usuario_id = ?");
        $st->execute([(int)$maxId, (int)$id, (int)$uid]);
    } catch (Exception $e) { /* silencioso */ }
}

// Lista de alvos distintos a coletar (usado pelo coletar.php)
function monitor_distintos() {
    try {
        $st = db()->query("SELECT MIN(id) AS id, tipo, termo, gtin, tipo_combustivel,
                                  AVG(latitude) AS latitude, AVG(longitude) AS longitude,
                                  MAX(raio) AS raio
                           FROM monitoramentos
                           GROUP BY tipo, termo, gtin, tipo_combustivel");
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

/* ===================== Limite de uso (api.php) ===================== */
// Conta chamadas por chave (ex.: IP) numa janela de N segundos. Devolve true se passou do limite.
function rate_limit_hit($chave, $limite, $janelaSeg = 60) {
    try {
        $janela = (int)floor(time() / $janelaSeg);
        $pdo = db();
        $st = $pdo->prepare("INSERT INTO rate_limit (chave, janela, contador) VALUES (?, ?, 1)
                             ON DUPLICATE KEY UPDATE contador = contador + 1");
        $st->execute([mb_substr($chave, 0, 191), $janela]);
        $st = $pdo->prepare("SELECT contador FROM rate_limit WHERE chave = ? AND janela = ?");
        $st->execute([mb_substr($chave, 0, 191), $janela]);
        $n = (int)$st->fetchColumn();
        if (mt_rand(1, 50) === 1) $pdo->exec("DELETE FROM rate_limit WHERE janela < " . ($janela - 10));
        return $n > $limite;
    } catch (Exception $e) { return false; }
}

/* ===================== Manutenção ===================== */
// Apaga respostas da SEFAZ guardadas há mais de N horas (o STALE só faz sentido por pouco tempo)
function cache_expurgar($horas = 24) {
    try {
        $st = db()->prepare("DELETE FROM cache WHERE criado_em < ?");
        $st->execute([time() - $horas * 3600]);
        return $st->rowCount();
    } catch (Exception $e) { return 0; }
}

/* ===================== Loja: vendas das últimas 48 horas ===================== */
// Vendas individuais registradas no estabelecimento nas últimas N horas (horário de Maceió)
function estabelecimento_vendas_recentes($cnpj, $horas = 48, $limit = 500) {
    try {
        $st = db()->prepare("SELECT codigo, gtin, descricao, valor, tipo_combustivel,
                                    COALESCE(data_venda, coletado_em) AS data_venda
                             FROM historico_precos
                             WHERE cnpj = ? AND COALESCE(data_venda, coletado_em) >= NOW() - INTERVAL ? HOUR
                             ORDER BY data_venda DESC, id DESC
                             LIMIT " . (int)$limit);
        $st->execute([(string)$cnpj, (int)$horas]);
        return $st->fetchAll();
    } catch (Exception $e) { return []; }
}

/* ===================== Alerta de queda de preço (coletar.php) ===================== */
// Garante as colunas de controle do alerta (bancos antigos)
function monitor_alerta_migrar() {
    try { db()->exec("ALTER TABLE monitoramentos ADD COLUMN alerta_valor DECIMAL(13,4) DEFAULT NULL"); } catch (Exception $e) {}
    try { db()->exec("ALTER TABLE monitoramentos ADD COLUMN alerta_em TIMESTAMP NULL DEFAULT NULL"); } catch (Exception $e) {}
}
// Todos os monitoramentos com o e-mail do dono
function monitor_todos_com_email() {
    try {
        return db()->query("SELECT m.*, u.email, u.nome AS usuario_nome FROM monitoramentos m JOIN usuarios u ON u.id = m.usuario_id")->fetchAll();
    } catch (Exception $e) { return []; }
}
// Menor preço nas últimas N horas e menor preço nos 7 dias anteriores a essa janela
function monitor_menores_precos($mon, $horas = 24) {
    try {
        [$w, $p] = _monitor_match($mon);
        $geo = '';
        if ($mon['latitude'] !== null && $mon['longitude'] !== null) {
            $geo = " AND e.latitude IS NOT NULL AND (6371 * ACOS(LEAST(1, COS(RADIANS(?)) * COS(RADIANS(e.latitude)) * COS(RADIANS(e.longitude) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(e.latitude))))) <= ?";
            $p = array_merge($p, [(float)$mon['latitude'], (float)$mon['longitude'], (float)$mon['latitude'], (float)($mon['raio'] ?: 15)]);
        }
        $sql = "SELECT h.valor, h.descricao, h.data_venda, e.nome, e.bairro, e.municipio
                FROM historico_precos h LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
                WHERE $w $geo AND h.data_venda >= NOW() - INTERVAL ? HOUR
                ORDER BY h.valor ASC, h.data_venda DESC LIMIT 1";
        $st = db()->prepare($sql); $st->execute(array_merge($p, [(int)$horas])); $novo = $st->fetch() ?: null;
        $sql = "SELECT MIN(h.valor) FROM historico_precos h LEFT JOIN estabelecimentos e ON e.cnpj = h.cnpj
                WHERE $w $geo AND h.data_venda < NOW() - INTERVAL ? HOUR AND h.data_venda >= NOW() - INTERVAL ? HOUR";
        $st = db()->prepare($sql); $st->execute(array_merge($p, [(int)$horas, (int)$horas + 7 * 24])); $antes = $st->fetchColumn();
        return [$novo, $antes !== null && $antes !== false ? (float)$antes : null];
    } catch (Exception $e) { return [null, null]; }
}
function monitor_alerta_marcar($id, $valor) {
    try { db()->prepare("UPDATE monitoramentos SET alerta_valor = ?, alerta_em = NOW() WHERE id = ?")->execute([$valor, (int)$id]); } catch (Exception $e) {}
}
