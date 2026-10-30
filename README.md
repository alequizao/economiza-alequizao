# Economiza Alequizão

Comparador de preços de **produtos e combustíveis em Alagoas** com dados oficiais da SEFAZ/AL (programa Economiza Alagoas). PWA em PHP + MySQL, sem framework, com API pública, páginas indexáveis (SEO/GEO) e alerta de queda de preço por e-mail.

🌐 **Site:** https://alequizao.com/economizaalagoas/

## O que faz

- Pesquisa de produtos por nome ou código de barras e de 6 combustíveis (gasolina comum/aditivada, etanol, diesel, diesel S10, GNV), do mais barato ao mais caro, com distância e rota.
- Página da loja com **vendas das últimas 48 horas** e todos os produtos com preço.
- Conta de usuário para **monitorar** produtos e combustíveis; o coletor roda a cada 30 min e envia **e-mail quando o preço cai** (1 aviso a cada 24 h por item).
- Selo de status da SEFAZ (online / lento / fora) atualizado a cada 2 min.
- **Páginas SEO/GEO** renderizadas no servidor, com JSON-LD (schema.org) e FAQ:
  - `/combustiveis` e `/combustiveis/{slug}` — painel e ranking de postos
  - `/lojas`, `/lojas/{municipio}`, `/loja/{cnpj}`
  - `/produtos`, `/produto/{gtin}`
  - `/combustiveis.json` (resumo para integrações e IAs), `/sitemap.xml` dinâmico, `llms.txt`, `ai.txt`
- **API pública** (`api.php`, POST JSON) com cache de 15 min, limite de 60 req/min por IP e corpo até 16 KB. Documentação em `api.html`.
- **Atualização automática**: a página aberta consulta `versao.json` a cada minuto e recarrega sozinha quando sai versão nova (toast + reload). Service worker versionado, sem CDN externa (Tailwind, Phosphor e fonte são locais).
- Tudo em **horário de Maceió** (UTC−3), do banco ao navegador.

## Estrutura

| Arquivo | Função |
|---|---|
| `index.php` | App (HTML) + endpoints internos `?consulta=` + roteador das páginas SEO |
| `paginas.php` | Páginas indexáveis, JSON-LD, sitemap, `combustiveis.json` |
| `assets/app.js`, `assets/app.css` | Front do app (JS puro) |
| `api.php` | API pública (proxy com cache, rate limit) |
| `app.php` | Login, cadastro e monitoramentos |
| `sefaz.php` | Cliente da API da SEFAZ, cache, histórico |
| `db.php` | Conexão, migrações, consultas, versão (`versao.json`) |
| `coletar.php` | Cron: coleta monitorados, expurga cache, alertas de preço |
| `status.php` | Cron: mede a SEFAZ e grava `cache_status/status.json` |
| `email.php` | Envio SMTP (Gmail, porta 465) |
| `admin.php` | Painel administrativo |
| `sw.js`, `manifest.json` | PWA |
| `publicar.sh` | Deploy: teste → oficial, versão, Tailwind, backup, purge Cloudflare |

## Instalação

1. PHP 7.4+ com PDO MySQL, cURL e mbstring; Apache com `mod_rewrite`.
2. Copie `.env.example` para `.env` e preencha (AppToken da SEFAZ, banco, SMTP). As tabelas são criadas na primeira execução.
3. Crons:
   ```
   */2  * * * * php /caminho/status.php
   */30 * * * * flock -n /tmp/economiza-coletar.lock php /caminho/coletar.php
   ```
4. Para recompilar o CSS após mudar classes: `npx tailwindcss@3.4.17 -c tailwind.config.js -i in.css -o vendor/tailwind.css --minify` (o `publicar.sh` faz isso).

## Fonte dos dados

SEFAZ/AL — API pública do Economiza Alagoas (`api.sefaz.al.gov.br/sfz-economiza-alagoas-api`). Os preços vêm de NF-e/NFC-e reais e refletem a última venda registrada.

## 👨‍💻 Desenvolvedor

**Alequizão** (Alex Junior Calado) — Maceió, AL
Instagram: [@alequizao](https://instagram.com/alequizao) · E-mail: alequizao.dev@gmail.com · WhatsApp: [(82) 98871-7072](https://wa.me/5582988717072)

© 2026 Alequizao. Todos os direitos reservados.
