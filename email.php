<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Envio de e-mail por SMTP (Gmail, SSL na porta 465) — Economiza Alequizão.
 * Credenciais no .env: SMTP_HOST, SMTP_PORTA, SMTP_USER, SMTP_PASS, SMTP_NOME.
 */
require_once __DIR__ . '/db.php';

function email_enviar(string $para, string $assunto, string $html, ?string &$erro = null): bool {
    $c = env_config();
    $host = $c['SMTP_HOST'] ?: 'smtp.gmail.com'; $porta = (int)($c['SMTP_PORTA'] ?: 465);
    $user = $c['SMTP_USER']; $pass = $c['SMTP_PASS']; $nome = $c['SMTP_NOME'] ?: 'Economiza Alequizão';
    if (!$user || !$pass) { $erro = 'SMTP não configurado'; return false; }
    if (!filter_var($para, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n<>,;"\s]/', $para)) { $erro = 'destinatário inválido'; return false; }
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $s = @stream_socket_client(($porta === 465 ? 'ssl://' : 'tcp://') . "$host:$porta", $en, $es, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) { $erro = "conexão: $es"; return false; }
    stream_set_timeout($s, 20);
    $ler = function () use ($s) { $r = ''; while (($l = fgets($s, 1024)) !== false) { $r .= $l; if (strlen($l) < 4 || $l[3] === ' ') break; } return $r; };
    $cmd = function ($cmdTxt, $esp) use ($s, $ler, &$erro) { if ($cmdTxt !== null) fwrite($s, $cmdTxt . "\r\n"); $r = $ler(); if ((int)substr($r, 0, 3) !== $esp) { $erro = trim($r); return false; } return true; };
    $b64 = fn($t) => '=?UTF-8?B?' . base64_encode($t) . '?=';
    $ok = $cmd(null, 220) && $cmd('EHLO alequizao.com', 250);
    if ($ok && $porta !== 465) {
        $ok = $cmd('STARTTLS', 220) && stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) && $cmd('EHLO alequizao.com', 250);
    }
    $ok = $ok && $cmd('AUTH LOGIN', 334) && $cmd(base64_encode($user), 334) && $cmd(base64_encode($pass), 235)
       && $cmd("MAIL FROM:<$user>", 250) && $cmd("RCPT TO:<$para>", 250) && $cmd('DATA', 354);
    if ($ok) {
        $texto = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h\d|\/li|\/tr)>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
        $bd = 'b' . bin2hex(random_bytes(8));
        $m = "From: " . $b64($nome) . " <$user>\r\nTo: <$para>\r\nSubject: " . $b64($assunto) . "\r\nDate: " . date('r')
           . "\r\nMessage-ID: <" . bin2hex(random_bytes(10)) . "@alequizao.com>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$bd\"\r\n\r\n"
           . "--$bd\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto))
           . "--$bd\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$bd--\r\n";
        $ok = $cmd(str_replace("\r\n.", "\r\n..", $m) . "\r\n.", 250);
    }
    @fwrite($s, "QUIT\r\n"); fclose($s); return $ok;
}

function email_modelo(string $titulo, string $corpo, ?string $botaoTxt = null, ?string $botaoUrl = null): string {
    $b = $botaoTxt ? '<p style="text-align:center;margin:26px 0"><a href="' . htmlspecialchars($botaoUrl) . '" style="background:#0a7d4a;color:#fff;text-decoration:none;font-weight:700;padding:14px 26px;border-radius:14px;display:inline-block">' . htmlspecialchars($botaoTxt) . '</a></p>' : '';
    return '<div style="background:#f0fdf4;padding:24px 12px;font-family:Arial,Helvetica,sans-serif"><div style="max-width:560px;margin:0 auto;background:#fff;border-radius:20px;padding:28px 24px;color:#0F172A;line-height:1.55">'
        . '<div style="font-size:40px;text-align:center">🛒</div><h2 style="text-align:center;margin:6px 0 18px;color:#0a7d4a">' . htmlspecialchars($titulo) . '</h2>' . $corpo . $b
        . '<p style="font-size:12px;color:#64748B;margin-top:26px;text-align:center">Economiza Alequizão · alequizao.com/economizaalagoas<br>Dados oficiais da SEFAZ/AL. Para parar de receber, remova o item em Meus Monitorados.</p></div></div>';
}
