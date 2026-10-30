/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
        const API_PRODUTO = BASE_PATH + '/index.php?consulta=produtos';
        const API_FUEL    = BASE_PATH + '/index.php?consulta=combustivel';
        const API_ESTAB   = BASE_PATH + '/index.php?consulta=estabelecimento';

        const LOCAL = { latitude: -9.6498, longitude: -35.7089, exata: false }; // Maceió (fallback)

        // Promessa de localização: as buscas aguardam a posição REAL do usuário.
        // O raio sempre parte exatamente de onde o usuário está.
        let _locPromise = null;
        function garantirLocalizacao(forcar) {
            if (_locPromise && !forcar) return _locPromise;
            _locPromise = new Promise(resolve => {
                if (!navigator.geolocation) {
                    setLocalInfo('Localização indisponível — usando Maceió', false);
                    return resolve(LOCAL);
                }
                setLocalInfo('Obtendo sua localização exata…', null);
                navigator.geolocation.getCurrentPosition(
                    pos => {
                        LOCAL.latitude  = pos.coords.latitude;
                        LOCAL.longitude = pos.coords.longitude;
                        LOCAL.exata = true;
                        const prec = pos.coords.accuracy ? ` (±${Math.round(pos.coords.accuracy)} m)` : '';
                        setLocalInfo('Usando sua localização atual' + prec, true);
                        resolve(LOCAL);
                    },
                    err => {
                        LOCAL.exata = false;
                        const msg = err && err.code === 1
                            ? 'Permissão negada — usando Maceió. Toque para tentar de novo.'
                            : 'Não foi possível localizar — usando Maceió. Toque para tentar de novo.';
                        setLocalInfo(msg, false);
                        resolve(LOCAL);
                    },
                    { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
                );
            });
            return _locPromise;
        }

        function setLocalInfo(texto, ok) {
            const span = document.querySelector('#local-info span');
            const icon = document.querySelector('#local-info i');
            if (span) span.textContent = texto;
            if (icon) icon.className = 'ph-bold ph-map-pin mr-1 ' +
                (ok === true ? 'text-green-600' : ok === false ? 'text-red-500' : 'text-amber-500');
        }
        let currentData = [];
        let abaAtual = 'produtos';
        let fuelAtual = 1;

        const FUEL_TYPES = [
            { id: 1, nome: 'Gas. Comum' },
            { id: 2, nome: 'Gas. Aditivada' },
            { id: 3, nome: 'Álcool' },
            { id: 4, nome: 'Diesel Comum' },
            { id: 5, nome: 'Diesel Aditivado' },
            { id: 6, nome: 'GNV' },
        ];

        const fmtPreco = v => parseFloat(v).toLocaleString('pt-BR', { style:'currency', currency:'BRL', minimumFractionDigits:2, maximumFractionDigits:2 });

        // Datas do banco vêm como "AAAA-MM-DD HH:MM:SS" já no horário de Maceió; da SEFAZ vêm em ISO (com Z).
        function parseData(s) {
            if (s instanceof Date) return s;
            s = String(s || '');
            if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(s)) return new Date(s.replace(' ', 'T') + '-03:00');
            return new Date(s);
        }

        // "Há X dias e Y horas" / "Há Z minutos" (como no app oficial)
        function tempoRelativo(d) {
            const data = parseData(d), agora = new Date();
            let s = Math.floor((agora - data) / 1000);
            if (isNaN(s) || s < 0) s = 0;
            const dias = Math.floor(s / 86400); s -= dias * 86400;
            const horas = Math.floor(s / 3600); s -= horas * 3600;
            const min = Math.floor(s / 60);
            if (dias > 0) return `Há ${dias} dia${dias>1?'s':''} e ${horas} hora${horas!==1?'s':''}`;
            if (horas > 0) return `Há ${horas} hora${horas>1?'s':''} e ${min} minuto${min!==1?'s':''}`;
            return `Há ${min} minuto${min!==1?'s':''}`;
        }

        // Versão curta: "há 13 h", "há 1 d 2 h", "há 20 min"
        function tempoCurto(d) {
            let s = Math.floor((new Date() - parseData(d)) / 1000);
            if (isNaN(s) || s < 0) s = 0;
            const dias = Math.floor(s / 86400), horas = Math.floor((s % 86400) / 3600), min = Math.floor((s % 3600) / 60);
            if (dias > 0) return `há ${dias} d ${horas} h`;
            if (horas > 0) return `há ${horas} h`;
            return `há ${min} min`;
        }

        function distancia(lat1, lon1, lat2, lon2) {
            if (!lat2 || !lon2) return null;
            const R = 6371, dLat = (lat2-lat1)*Math.PI/180, dLon = (lon2-lon1)*Math.PI/180;
            const a = Math.sin(dLat/2)**2 + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLon/2)**2;
            return (R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a))).toFixed(1);
        }

        function showError(msg) {
            const el = document.getElementById('error-message');
            document.getElementById('error-text').textContent = msg;
            el.classList.remove('hidden');
            setTimeout(() => el.classList.add('hidden'), 8000);
        }

        function ehCodigoBarras(t) { return /^[0-9]{8,14}$/.test(t.trim()); }

        function limparResultados() {
            document.getElementById('resultado').innerHTML = '';
            document.getElementById('no-results').classList.add('hidden');
            document.getElementById('error-message').classList.add('hidden');
            document.getElementById('resumo-bar').classList.add('hidden');
            document.getElementById('filtro').value = '';
            const fe = document.getElementById('filtro-estab'); if (fe) fe.value = '';
            const or = document.getElementById('ordenar');      if (or) or.value = 'preco';
        }

        /* ----------------- Navegação entre abas ----------------- */
        function trocarAba(aba) {
            if (aba === 'monitor' && !USER) { abrirAuth('login'); return; }
            abaAtual = aba;
            document.getElementById('aba-produtos').classList.toggle('hidden', aba !== 'produtos');
            document.getElementById('aba-combustivel').classList.toggle('hidden', aba !== 'combustivel');
            document.getElementById('aba-estab').classList.toggle('hidden', aba !== 'estab');
            document.getElementById('aba-monitor').classList.toggle('hidden', aba !== 'monitor');
            document.getElementById('nav-produtos').classList.toggle('active', aba === 'produtos');
            document.getElementById('nav-combustivel').classList.toggle('active', aba === 'combustivel');
            document.getElementById('nav-estab').classList.toggle('active', aba === 'estab');
            document.getElementById('nav-monitor').classList.toggle('active', aba === 'monitor');
            limparResultados();
            currentData = [];
            window.scrollTo({ top: 0, behavior: 'smooth' });
            if (aba === 'combustivel') buscarCombustivel(fuelAtual);
            if (aba === 'monitor') carregarMonitorados();
        }

        /* ----------------- Pesquisa de produtos ----------------- */
        async function pesquisarProduto(ev) {
            if (ev) ev.preventDefault();
            const termo = document.getElementById('termo').value.trim();
            if (termo.length < 2) { showError('Digite ao menos 2 caracteres.'); return false; }

            limparResultados();
            document.getElementById('loading-icon').classList.remove('hidden');

            await garantirLocalizacao(); // raio parte da posição exata do usuário
            const payload = {
                latitude: LOCAL.latitude, longitude: LOCAL.longitude,
                raio: parseInt(document.getElementById('raio').value),
                dias: 5, registrosPorPagina: 100, pagina: 1
            };
            if (ehCodigoBarras(termo)) payload.gtin = termo; else payload.descricao = termo;

            await consultar(API_PRODUTO, payload, 'update-time-p');
            return false;
        }

        /* ----------------- Pesquisa de combustível ----------------- */
        function renderFuelTabs() {
            const box = document.getElementById('fuel-tabs');
            box.innerHTML = FUEL_TYPES.map(f =>
                `<button onclick="buscarCombustivel(${f.id})" id="tab-fuel-${f.id}"
                    class="tab-fuel ${f.id===fuelAtual?'active':''} whitespace-nowrap px-4 py-3 text-sm font-medium text-gray-500 border-b-2 border-transparent hover:text-green-600 transition">
                    ${f.nome}</button>`).join('');
        }

        async function buscarCombustivel(tipo) {
            fuelAtual = tipo;
            FUEL_TYPES.forEach(f => document.getElementById('tab-fuel-'+f.id)?.classList.toggle('active', f.id===tipo));
            limparResultados();
            document.getElementById('loading-icon').classList.remove('hidden');

            await garantirLocalizacao(); // raio parte da posição exata do usuário
            const payload = {
                tipoCombustivel: tipo,
                latitude: LOCAL.latitude, longitude: LOCAL.longitude,
                raio: parseInt(document.getElementById('raio-fuel').value),
                dias: 5, registrosPorPagina: 200, pagina: 1
            };
            await consultar(API_FUEL, payload, 'update-time-f');
        }

        /* ----------------- Leitura segura de JSON -----------------
           Se o servidor/Cloudflare devolver HTML (502, 504, manutenção), não mostramos o
           erro cru do JSON.parse e sim uma mensagem humana. */
        async function lerJson(resp) {
            const texto = await resp.text();
            try { return JSON.parse(texto); }
            catch (e) {
                const err = new Error(resp.ok
                    ? 'Resposta inesperada do servidor. Tente de novo.'
                    : `Servidor indisponível no momento (erro ${resp.status}). Tente de novo em alguns segundos.`);
                err.status = resp.status; err.naoJson = true; throw err;
            }
        }
        // POST JSON com 1 nova tentativa automática em erro 5xx / falha de rede
        async function postJson(url, payload, opts = {}) {
            let resp;
            for (let tent = 0; tent < 2; tent++) {
                try {
                    resp = await fetch(url, Object.assign({ method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(payload) }, opts));
                    if (resp.status < 500 || tent === 1) break;
                } catch (e) { if (tent === 1) throw new Error('Sem conexão com o servidor. Verifique sua internet e tente de novo.'); }
                await new Promise(r => setTimeout(r, 1200));
            }
            return resp;
        }

        /* ----------------- Consulta genérica ----------------- */
        async function consultar(url, payload, updateEl) {
            try {
                const resp = await postJson(url, payload);
                const data = await lerJson(resp);
                if (!resp.ok) throw new Error(data.message || ('Erro ' + resp.status));

                const itens = (data.conteudo || []).filter(i => i.produto && i.produto.venda);
                itens.sort((a,b) => (a.produto.venda.valorVenda) - (b.produto.venda.valorVenda));
                currentData = itens;

                if (itens.length === 0) {
                    document.getElementById('no-results').classList.remove('hidden');
                } else {
                    document.getElementById('resumo-bar').classList.remove('hidden');
                    document.getElementById('resumo').innerHTML =
                        `<i class="ph-bold ph-check-circle text-green-600 mr-1"></i> <strong>${data.totalRegistros||itens.length}</strong> registros encontrados — exibindo os <strong>${itens.length}</strong> mais baratos.`;
                    popularFiltros();
                }
                aplicarFiltro();
                document.getElementById(updateEl).innerHTML =
                    `<i class="ph-bold ph-clock mr-1"></i> Atualizado às ${new Date().toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'})}`;
            } catch (e) {
                console.error(e);
                showError(e.message || 'Não foi possível consultar agora. Tente novamente.');
            } finally {
                document.getElementById('loading-icon').classList.add('hidden');
            }
        }

        /* ----------------- Filtro + ordenação ----------------- */
        function nomeLojaDe(i) {
            const est = i.estabelecimento || {};
            return est.nomeFantasia || est.razaoSocial || ('CNPJ ' + (est.cnpj || '—'));
        }

        // Preenche o seletor de estabelecimentos com as lojas presentes no resultado
        function popularFiltros() {
            const sel = document.getElementById('filtro-estab');
            const lojas = [...new Set(currentData.map(nomeLojaDe))].sort((a,b) => a.localeCompare(b, 'pt-BR'));
            sel.innerHTML = '<option value="">Todos os estabelecimentos</option>' +
                lojas.map(l => `<option value="${esc(l)}">${esc(l)}</option>`).join('');
            document.getElementById('ordenar').value = 'preco';
            const resumo = document.getElementById('resumo');
            resumo.dataset.base = resumo.innerHTML; // guarda o resumo original para restaurar
        }

        function aplicarFiltro() {
            const t      = document.getElementById('filtro').value.toLowerCase().trim();
            const loja   = document.getElementById('filtro-estab').value;
            const ordem  = document.getElementById('ordenar').value;

            let itens = currentData.filter(i => {
                if (loja && nomeLojaDe(i) !== loja) return false;
                if (!t) return true;
                const p = i.produto || {}, est = i.estabelecimento || {}, end = est.endereco || {};
                const blob = [p.descricao, p.descricaoSefaz, est.nomeFantasia, est.razaoSocial,
                              end.nomeLogradouro, end.bairro, end.municipio, end.cep].filter(Boolean).join(' ').toLowerCase();
                return blob.includes(t);
            });

            itens = ordenarItens(itens, ordem);
            atualizarResumoFiltro(itens.length);
            renderizar(itens);
        }

        function ordenarItens(itens, ordem) {
            const arr = itens.slice();
            if (ordem === 'distancia') {
                arr.sort((a,b) => (distNum(a) ?? Infinity) - (distNum(b) ?? Infinity));
            } else if (ordem === 'preco-desc') {
                arr.sort((a,b) => b.produto.venda.valorVenda - a.produto.venda.valorVenda);
            } else if (ordem === 'vendas') {
                arr.sort((a,b) => (b.vendasNoLocal||0) - (a.vendasNoLocal||0)
                                || (a.produto.venda.valorVenda - b.produto.venda.valorVenda));
            } else { // preco
                arr.sort((a,b) => a.produto.venda.valorVenda - b.produto.venda.valorVenda);
            }
            return arr;
        }

        function distNum(i) {
            const end = (i.estabelecimento || {}).endereco || {};
            const d = distancia(LOCAL.latitude, LOCAL.longitude, end.latitude, end.longitude);
            return d === null ? null : parseFloat(d);
        }

        function atualizarResumoFiltro(qtd) {
            const el = document.getElementById('resumo');
            if (!el) return;
            const filtrando = document.getElementById('filtro').value.trim()
                           || document.getElementById('filtro-estab').value;
            if (filtrando) {
                el.innerHTML = `<i class="ph-bold ph-funnel-simple text-green-600 mr-1"></i> <strong>${qtd}</strong> resultado(s) após o filtro.`;
            } else if (el.dataset.base) {
                el.innerHTML = el.dataset.base;
            }
        }

        /* =================== BUSCA POR ESTABELECIMENTO =================== */
        let lojaAtual = null;       // dados da loja aberta
        let lojaProdutos = [];      // produtos da loja aberta
        let lojaVendas48 = [];      // vendas das últimas 48 h na loja aberta
        let lojaVendasExpandido = false;
        let lojaVisao48 = 'produto';  // 'produto' = agrupado com quantidade de vendas | 'tempo' = linha do tempo
        let lojaAba = '48h';

        async function estabPost(payload) {
            const resp = await postJson(API_ESTAB, payload);
            const data = await lerJson(resp);
            if (!resp.ok) throw new Error(data.message || `Servidor indisponível (erro ${resp.status}). Tente de novo.`);
            return data;
        }

        async function pesquisarEstab(ev) {
            if (ev) ev.preventDefault();
            const termo = document.getElementById('termo-estab').value.trim();
            if (termo.length < 2) { showError('Digite ao menos 2 caracteres.'); return false; }
            document.getElementById('estab-detalhe').classList.add('hidden');
            document.getElementById('estab-vazio').classList.add('hidden');
            const lista = document.getElementById('estab-lista');
            lista.innerHTML = '<div class="col-span-full text-center py-8"><div class="w-10 h-10 border-4 border-green-500 border-t-transparent rounded-full animate-spin mx-auto"></div></div>';
            try {
                const data = await estabPost({ termo });
                const lojas = data.estabelecimentos || [];
                if (!lojas.length) { lista.innerHTML = ''; document.getElementById('estab-vazio').classList.remove('hidden'); return false; }
                renderLojas(lojas);
            } catch (e) { lista.innerHTML = ''; showError(e.message || 'Não foi possível buscar agora.'); }
            return false;
        }

        function renderLojas(lojas) {
            document.getElementById('estab-lista').innerHTML = lojas.map(e => {
                const dist = distancia(LOCAL.latitude, LOCAL.longitude, e.latitude, e.longitude);
                const end = [e.logradouro, e.numero].filter(Boolean).join(', ');
                const cidade = [e.bairro, e.municipio].filter(Boolean).join(' · ');
                return `<div class="prod-card bg-white rounded-xl p-4 cursor-pointer hover:ring-2 hover:ring-green-400 transition" onclick="verLoja('${esc(e.cnpj)}')">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="font-semibold text-gray-800 truncate flex items-center gap-2"><span class="ico-tile"><i class="ph-bold ph-storefront"></i></span><span class="truncate">${esc(e.nome || ('CNPJ ' + e.cnpj))}</span></h3>
                            ${end ? `<p class="text-xs text-gray-500 mt-0.5 truncate">${esc(end)}</p>` : ''}
                            ${cidade ? `<p class="text-xs text-gray-400 truncate">${esc(cidade)}</p>` : ''}
                        </div>
                        <i class="ph-bold ph-caret-right text-gray-300 mt-1 shrink-0"></i>
                    </div>
                    <div class="flex flex-wrap gap-x-3 gap-y-1 mt-2 text-[11px] text-gray-400">
                        <span><i class="ph-bold ph-package mr-1 text-green-600"></i>${Number(e.produtos||0).toLocaleString('pt-BR')} produto(s)</span>
                        <span><i class="ph-bold ph-receipt mr-1 text-green-600"></i>${Number(e.vendas||0).toLocaleString('pt-BR')} venda(s)</span>
                        ${dist ? `<span><i class="ph-bold ph-path mr-1 text-green-600"></i>${dist} km</span>` : ''}
                    </div>
                </div>`;
            }).join('');
        }

        async function verLoja(cnpj) {
            document.getElementById('estab-detalhe').classList.remove('hidden');
            document.getElementById('estab-produtos').innerHTML = '<div class="col-span-full text-center py-8"><div class="w-10 h-10 border-4 border-green-500 border-t-transparent rounded-full animate-spin mx-auto"></div></div>';
            document.getElementById('estab-filtro').value = '';
            document.getElementById('estab-ordenar').value = 'recente';
            window.scrollTo({ top: 0, behavior: 'smooth' });
            try {
                const data = await estabPost({ cnpj });
                lojaAtual = data.estabelecimento || { cnpj };
                lojaProdutos = data.produtos || [];
                lojaVendas48 = data.vendas48h || [];
                const end = [lojaAtual.logradouro, lojaAtual.numero, lojaAtual.bairro, lojaAtual.municipio].filter(Boolean).join(', ');
                document.getElementById('estab-nome').textContent = lojaAtual.nome || ('CNPJ ' + (lojaAtual.cnpj || cnpj));
                document.getElementById('estab-end').textContent = end;
                document.getElementById('estab-meta').textContent = `${lojaProdutos.length} produto(s) já registrado(s) nesta loja`;
                document.getElementById('estab-tab-48h-n').textContent = lojaVendas48.length;
                document.getElementById('estab-tab-prod-n').textContent = lojaProdutos.length;
                lojaVendasExpandido = false;
                visao48(lojaVisao48, false);
                abaLoja('48h');
                renderProdutosLoja();
                renderVendas48h();
            } catch (e) { showError(e.message || 'Não foi possível carregar a loja.'); }
        }

        function voltarLojas() {
            document.getElementById('estab-detalhe').classList.add('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function abaLoja(qual) {
            lojaAba = qual;
            document.getElementById('estab-vendas48').classList.toggle('hidden', qual !== '48h');
            document.getElementById('estab-produtos-wrap').classList.toggle('hidden', qual !== 'prod');
            ['48h', 'prod'].forEach(k => {
                const b = document.getElementById('estab-tab-' + k);
                const on = k === qual;
                b.classList.toggle('bg-green-600', on); b.classList.toggle('text-white', on);
                b.classList.toggle('bg-white', !on); b.classList.toggle('text-gray-600', !on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
        }

        // Alterna a visão da aba "Últimas 48 horas": por produto (quantidade de vendas) ou linha do tempo
        function visao48(qual, render = true) {
            lojaVisao48 = qual;
            ['produto', 'tempo'].forEach(k => {
                const b = document.getElementById('estab-visao-' + k);
                if (!b) return;
                const on = k === qual;
                b.classList.toggle('bg-green-600', on); b.classList.toggle('text-white', on);
                b.classList.toggle('bg-white', !on); b.classList.toggle('text-gray-600', !on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            try { localStorage.setItem('ea_visao48', qual); } catch (e) {}
            if (render) renderVendas48h();
        }
        try { if (localStorage.getItem('ea_visao48') === 'tempo') lojaVisao48 = 'tempo'; } catch (e) {}

        // Agrupa as vendas de 48 h por produto: quantidade, último preço, menor/maior, última venda
        function agruparVendas48(itens) {
            const m = new Map();
            itens.forEach(v => {
                const k = (v.codigo || '') + '|' + (v.gtin || '');
                let g = m.get(k);
                if (!g) { g = { codigo: v.codigo, gtin: v.gtin, descricao: v.descricao, tipo_combustivel: v.tipo_combustivel, vendas: 0, menor: +v.valor, maior: +v.valor, valor_atual: +v.valor, ultima_venda: v.data_venda }; m.set(k, g); }
                g.vendas++;
                g.menor = Math.min(g.menor, +v.valor); g.maior = Math.max(g.maior, +v.valor);
                if (String(v.data_venda) > String(g.ultima_venda)) { g.ultima_venda = v.data_venda; g.valor_atual = +v.valor; g.descricao = v.descricao || g.descricao; }
            });
            return [...m.values()];
        }

        // Vendas das últimas 48 horas nesta loja
        function renderVendas48h() {
            const t = document.getElementById('estab-filtro').value.toLowerCase().trim();
            const box = document.getElementById('estab-vendas48-lista');
            const resumo = document.getElementById('estab-vendas48-resumo');
            let itens = lojaVendas48.filter(v => !t || [v.descricao, v.gtin, v.codigo].filter(Boolean).join(' ').toLowerCase().includes(t));
            itens.sort((a, b) => String(b.data_venda).localeCompare(String(a.data_venda)));
            const total = itens.length;
            const grupos = agruparVendas48(itens);
            const qtdPorProduto = new Map(grupos.map(g => [(g.codigo || '') + '|' + (g.gtin || ''), g.vendas]));
            const ultima = itens[0] ? tempoRelativo(itens[0].data_venda).toLowerCase() : null;
            resumo.innerHTML = total
                ? `<i class="ph-bold ph-receipt text-green-600 mr-1"></i> <strong>${total}</strong> venda(s) de <strong>${grupos.length}</strong> produto(s) nas últimas 48 horas${t ? ' com este filtro' : ''} · última ${ultima}`
                : `<i class="ph-bold ph-clock text-gray-400 mr-1"></i> Nenhuma venda registrada nesta loja nas últimas 48 horas${t ? ' com este filtro' : ''}.`;
            if (!total) { box.innerHTML = ''; return; }

            // ---- Visão "Por produto": quantidade de vendas de cada produto ----
            if (lojaVisao48 === 'produto') {
                const ordem = document.getElementById('estab-ordenar').value;
                if (ordem === 'preco')       grupos.sort((a, b) => a.valor_atual - b.valor_atual);
                else if (ordem === 'nome')   grupos.sort((a, b) => String(a.descricao || '').localeCompare(String(b.descricao || ''), 'pt-BR'));
                else if (ordem === 'recente') grupos.sort((a, b) => String(b.ultima_venda).localeCompare(String(a.ultima_venda)));
                else                         grupos.sort((a, b) => b.vendas - a.vendas || String(b.ultima_venda).localeCompare(String(a.ultima_venda))); // mais vendido (padrão)
                const maxV = grupos[0] ? Math.max(...grupos.map(g => g.vendas)) : 1;
                box.innerHTML = grupos.map((g, i) => {
                    const pct = Math.max(6, Math.round(g.vendas / maxV * 100));
                    const variou = g.menor !== g.maior;
                    return `<div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3">
                        <div class="shrink-0 text-center w-14">
                            <div class="text-2xl font-extrabold text-green-600 leading-none">${g.vendas}</div>
                            <div class="text-[10px] text-gray-400 mt-1 uppercase tracking-wide">${g.vendas === 1 ? 'venda' : 'vendas'}</div>
                        </div>
                        <div class="flex-grow min-w-0">
                            <p class="text-sm font-semibold text-gray-800 uppercase leading-tight line-clamp-2" title="${esc(g.descricao || '')}">${esc(g.descricao || ('Cód. ' + g.codigo))}</p>
                            <div class="h-1.5 rounded-full bg-gray-100 mt-1.5 overflow-hidden" aria-hidden="true"><div class="h-full rounded-full bg-green-500" style="width:${pct}%"></div></div>
                            <p class="text-[11px] text-gray-400 mt-1">Última ${tempoCurto(g.ultima_venda)}${variou ? ` · de ${fmtPreco(g.menor)} a ${fmtPreco(g.maior)}` : ''}${g.gtin && g.gtin !== '0' ? ` · <i class="ph-bold ph-barcode"></i> ${esc(g.gtin)}` : ''}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <div class="text-lg font-bold text-green-600 leading-none">${fmtPreco(g.valor_atual)}</div>
                            <div class="text-[10px] text-gray-400 mt-1">último preço</div>
                        </div>
                    </div>`;
                }).join('');
                return;
            }

            // ---- Visão "Linha do tempo": venda por venda, agrupadas por dia ----
            const LIMITE = 60;
            const mostrar = lojaVendasExpandido ? itens : itens.slice(0, LIMITE);
            let diaAnterior = '';
            let html = '';
            mostrar.forEach(v => {
                const d = parseData(v.data_venda);
                const dia = d.toLocaleDateString('pt-BR', { timeZone: 'America/Maceio', weekday: 'long', day: '2-digit', month: '2-digit' });
                if (dia !== diaAnterior) {
                    diaAnterior = dia;
                    html += `<div class="col-span-full text-[11px] font-bold uppercase tracking-wide text-gray-400 mt-3 first:mt-0">${dia}</div>`;
                }
                const hora = d.toLocaleTimeString('pt-BR', { timeZone: 'America/Maceio', hour: '2-digit', minute: '2-digit' });
                const qtd = qtdPorProduto.get((v.codigo || '') + '|' + (v.gtin || '')) || 1;
                html += `<div class="bg-white rounded-xl border border-gray-100 shadow-sm px-4 py-3 flex items-center gap-3">
                    <div class="shrink-0 text-center w-14">
                        <div class="text-base font-bold text-gray-800 leading-none">${hora}</div>
                        <div class="text-[10px] text-gray-400 mt-1 whitespace-nowrap">${tempoCurto(v.data_venda)}</div>
                    </div>
                    <div class="flex-grow min-w-0">
                        <p class="text-sm font-semibold text-gray-800 uppercase leading-tight line-clamp-2" title="${esc(v.descricao || '')}">${esc(v.descricao || ('Cód. ' + v.codigo))}</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">${qtd > 1 ? `<span class="inline-block rounded-full bg-green-50 text-green-700 font-semibold px-1.5 mr-1" title="Vendas deste produto nas últimas 48 horas">×${qtd} em 48 h</span>` : ''}${v.tipo_combustivel ? esc(v.tipo_combustivel) : (v.gtin && v.gtin !== '0' ? '<i class="ph-bold ph-barcode mr-1"></i>' + esc(v.gtin) : 'Cód. ' + esc(v.codigo || ''))}</p>
                    </div>
                    <div class="shrink-0 text-right">
                        <div class="text-lg font-bold text-green-600 leading-none">${fmtPreco(v.valor)}</div>
                    </div>
                </div>`;
            });
            if (!lojaVendasExpandido && total > LIMITE) {
                html += `<div class="col-span-full text-center mt-2"><button onclick="lojaVendasExpandido=true;renderVendas48h()" class="text-sm text-green-700 font-semibold hover:underline"><i class="ph-bold ph-caret-down mr-1"></i>Mostrar todas as ${total} vendas</button></div>`;
            }
            box.innerHTML = html;
        }

        function renderProdutosLoja() {
            renderVendas48h();
            const t = document.getElementById('estab-filtro').value.toLowerCase().trim();
            const ordem = document.getElementById('estab-ordenar').value;
            let itens = lojaProdutos.filter(p => {
                if (!t) return true;
                return [p.descricao, p.gtin, p.codigo].filter(Boolean).join(' ').toLowerCase().includes(t);
            });
            itens = itens.slice();
            if (ordem === 'preco')       itens.sort((a,b) => (a.valor_atual||0) - (b.valor_atual||0));
            else if (ordem === 'vendas') itens.sort((a,b) => (b.vendas||0) - (a.vendas||0));
            else if (ordem === 'nome')   itens.sort((a,b) => String(a.descricao||'').localeCompare(String(b.descricao||''), 'pt-BR'));
            else                         itens.sort((a,b) => String(b.ultima_venda||'').localeCompare(String(a.ultima_venda||''))); // recente

            document.getElementById('estab-resumo').innerHTML = t
                ? `<i class="ph-bold ph-funnel-simple text-green-600 mr-1"></i> <strong>${itens.length}</strong> produto(s) após o filtro.`
                : `<i class="ph-bold ph-package text-green-600 mr-1"></i> <strong>${itens.length}</strong> produto(s) registrado(s).`;

            const box = document.getElementById('estab-produtos');
            if (!itens.length) { box.innerHTML = '<p class="col-span-full text-center text-gray-400 py-8">Nenhum produto encontrado.</p>'; return; }
            window._lojaItensRender = itens;
            box.innerHTML = itens.map((p, i) => {
                const variou = p.menor != p.maior;
                return `<div class="prod-card bg-white rounded-xl overflow-hidden flex flex-col">
                    <div class="card-head text-white px-4 py-3 flex items-start justify-between gap-2">
                        <h3 class="text-sm font-bold uppercase leading-tight">${esc(p.descricao || ('Cód. ' + p.codigo))}</h3>
                        <span class="shrink-0 inline-flex items-center gap-1 rounded-full bg-green-50 text-green-700 text-xs font-bold px-2 py-0.5 whitespace-nowrap" title="Vendas registradas deste produto nesta loja"><i class="ph-bold ph-receipt"></i>${Number(p.vendas||0).toLocaleString('pt-BR')} ${Number(p.vendas||0) === 1 ? 'venda' : 'vendas'}</span>
                    </div>
                    <div class="px-4 py-4 flex-grow">
                        <p class="text-2xl font-bold text-green-600 leading-none">${fmtPreco(p.valor_atual)}</p>
                        <p class="text-[11px] text-gray-500 mt-1">Último preço · ${tempoRelativo(p.ultima_venda)}</p>
                        ${variou ? `<p class="text-[11px] text-gray-400 mt-1">Variou de ${fmtPreco(p.menor)} a ${fmtPreco(p.maior)}</p>` : ''}
                        <div class="flex flex-wrap gap-x-3 gap-y-1 mt-2 text-[11px] text-gray-400">
                            ${p.gtin && p.gtin !== '0' ? `<span><i class="ph-bold ph-barcode mr-1 text-green-600"></i>${esc(p.gtin)}</span>` : ''}
                        </div>
                    </div>
                    <div class="px-4 py-3 flex gap-2 border-t border-gray-100">
                        <button onclick='cardProdutoLoja(${i})' class="flex-1 bg-emerald-500 hover:bg-emerald-600 text-white px-2 py-2 rounded-lg transition text-xs font-medium"><i class="ph-bold ph-whatsapp-logo mr-1"></i> Enviar card</button>
                    </div>
                </div>`;
            }).join('');
        }

        /* ----------------- Render dos cards (estilo Economiza Alagoas) ----------------- */
        function renderizar(itens) {
            const box = document.getElementById('resultado');
            if (!itens.length) { box.innerHTML = ''; return; }
            let html = '';
            itens.forEach((item) => {
                const idx = currentData.indexOf(item);
                const p = item.produto, v = p.venda, est = item.estabelecimento || {}, end = est.endereco || {};
                const dist = distancia(LOCAL.latitude, LOCAL.longitude, end.latitude, end.longitude);
                const mapa = (end.latitude && end.longitude) ? `https://www.google.com/maps?q=${end.latitude},${end.longitude}` : '';
                const endereco = [end.nomeLogradouro, end.numeroImovel].filter(Boolean).join(', ');
                const cidade = [end.bairro, end.municipio, end.cep].filter(Boolean).join(', ');
                const nomeLoja = est.nomeFantasia || est.razaoSocial || 'Estabelecimento';
                const temHist = item.historico && item.historico.length > 1;
                const barato = idx === 0;
                const declarado = v.valorDeclarado && v.valorDeclarado != v.valorVenda ? v.valorDeclarado : v.valorVenda;
                const unidade = p.unidadeMedida || (abaAtual === 'combustivel' ? 'LITRO' : 'UN');

                html += `
                <div class="prod-card bg-white rounded-xl overflow-hidden flex flex-col ${barato ? 'ring-2 ring-green-500' : ''}">
                    <div class="card-head text-white px-4 py-3 flex items-start justify-between gap-2">
                        <h3 class="text-sm font-bold uppercase leading-tight flex-grow">${p.descricao || p.descricaoSefaz || 'Produto'}</h3>
                        ${barato ? '<i class="ph-fill ph-trophy text-yellow-300 text-lg shrink-0" title="Menor preço"></i>' : '<i class="ph-bold ph-dots-three-vertical text-white/60 shrink-0"></i>'}
                    </div>
                    <div class="px-4 py-4 flex items-center justify-between gap-3 border-b border-gray-100">
                        <div class="text-center">
                            <p class="text-xl font-bold text-gray-500 leading-none">${fmtPreco(declarado)}</p>
                            <p class="text-[11px] uppercase text-gray-400 mt-1">${unidade}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-2xl font-bold text-green-600 leading-none">${fmtPreco(v.valorVenda)}</p>
                            <p class="text-[11px] text-gray-500 mt-1">Última Venda</p>
                            <p class="text-[11px] text-gray-400">${tempoRelativo(v.dataVenda)}</p>
                        </div>
                    </div>
                    <div class="px-4 py-3 bg-gray-50/60 flex-grow">
                        <p class="text-sm font-semibold text-gray-700">${nomeLoja}</p>
                        ${endereco ? `<p class="text-xs text-gray-500 mt-0.5">${endereco}</p>` : ''}
                        ${cidade ? `<p class="text-xs text-gray-500">${cidade}</p>` : ''}
                        <div class="flex flex-wrap gap-x-3 gap-y-1 mt-2 text-[11px] text-gray-400">
                            ${dist ? `<span><i class="ph-bold ph-path mr-1 text-green-600"></i>${dist} km</span>` : ''}
                            ${item.vendasNoLocal > 0 ? `<span title="Vendas deste produto já registradas nesta loja"><i class="ph-bold ph-receipt mr-1 text-green-600"></i>Vendido ${item.vendasNoLocal}× aqui</span>` : ''}
                            ${p.gtin && p.gtin !== '0' ? `<span><i class="ph-bold ph-barcode mr-1 text-green-600"></i>${p.gtin}</span>` : ''}
                        </div>
                    </div>
                    <div class="px-4 py-3 flex gap-2 border-t border-gray-100">
                        <button onclick='monitorarItem(${idx})' class="flex-1 bg-amber-400 hover:bg-amber-500 text-gray-900 px-2 py-2 rounded-lg transition text-xs font-medium" title="Monitorar preços"><i class="ph-bold ph-bell-ringing mr-1"></i> Monitorar</button>
                        ${temHist ? `<button onclick='abrirModalHistorico(${idx})' class="flex-1 bg-gray-100 hover:bg-gray-200 text-gray-600 px-2 py-2 rounded-lg transition text-xs"><i class="ph-bold ph-clock-counter-clockwise mr-1"></i> Histórico</button>` : ''}
                        ${mapa ? `<a href="${mapa}" target="_blank" class="flex-1 bg-green-600 hover:bg-green-700 text-white px-2 py-2 rounded-lg transition text-xs text-center"><i class="ph-bold ph-path mr-1"></i> Rota</a>` : ''}
                        <button onclick='compartilhar(${idx})' class="flex-1 bg-emerald-500 hover:bg-emerald-600 text-white px-2 py-2 rounded-lg transition text-xs" title="Enviar card com imagem e link"><i class="ph-bold ph-whatsapp-logo mr-1"></i> Enviar</button>
                    </div>
                </div>`;
            });
            box.innerHTML = html;
        }

        /* =================== CARD DE IMAGEM PARA COMPARTILHAR =================== */
        const CARD_W = 1080, CARD_H = 1350;
        const CARD_SITE = location.origin + BASE_PATH + '/';
        let cardAtual = null; // { blob, url, texto, nome }

        function cardFonte(peso, px) { return `${peso} ${px}px "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`; }
        function cardRound(ctx, x, y, w, h, r) {
            ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
            ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
        }
        function cardLinhas(ctx, texto, maxW, maxLinhas) {
            const palavras = String(texto || '').split(/\s+/).filter(Boolean), linhas = []; let atual = '';
            for (const p of palavras) {
                const teste = atual ? atual + ' ' + p : p;
                if (ctx.measureText(teste).width <= maxW) atual = teste;
                else { if (atual) linhas.push(atual); atual = p; }
            }
            if (atual) linhas.push(atual);
            if (linhas.length > maxLinhas) { linhas.length = maxLinhas; let u = linhas[maxLinhas - 1]; while (ctx.measureText(u + '…').width > maxW && u.length) u = u.slice(0, -1); linhas[maxLinhas - 1] = u.replace(/\s+$/, '') + '…'; }
            return linhas;
        }
        function cardCortar(ctx, texto, maxW) { let t = String(texto || ''); if (ctx.measureText(t).width <= maxW) return t; while (t.length && ctx.measureText(t + '…').width > maxW) t = t.slice(0, -1); return t.replace(/\s+$/, '') + '…'; }
        function cardChip(ctx, x, y, texto, cor, fundo) {
            ctx.font = cardFonte(700, 26); const w = ctx.measureText(texto).width + 44;
            ctx.fillStyle = fundo; cardRound(ctx, x, y, w, 54, 27); ctx.fill();
            ctx.fillStyle = cor; ctx.textBaseline = 'middle'; ctx.fillText(texto, x + 22, y + 28); ctx.textBaseline = 'alphabetic';
            return w;
        }
        function cardLogo() {
            return new Promise(res => { const img = new Image(); img.onload = () => res(img); img.onerror = () => res(null); img.src = BASE_PATH + '/icons/icon-192.png'; });
        }
        async function cardFontesProntas() {
            try { if (document.fonts && document.fonts.load) await Promise.all([document.fonts.load('400 30px "Plus Jakarta Sans"'), document.fonts.load('700 30px "Plus Jakarta Sans"'), document.fonts.load('800 30px "Plus Jakarta Sans"')]); } catch (e) {}
        }

        /**
         * dados = { rotulo, titulo, preco, unidade, precoNota, loja, endereco, cidade, chips:[{t,cor,fundo}], linhas:[{a,b}], rodape }
         */
        async function gerarCardPNG(d) {
            await cardFontesProntas();
            const logo = await cardLogo();
            const c = document.createElement('canvas'); c.width = CARD_W; c.height = CARD_H;
            const ctx = c.getContext('2d');
            // fundo verde com brilho
            const g = ctx.createLinearGradient(0, 0, CARD_W, CARD_H); g.addColorStop(0, '#0a7d4a'); g.addColorStop(1, '#064a2c');
            ctx.fillStyle = g; ctx.fillRect(0, 0, CARD_W, CARD_H);
            ctx.globalAlpha = .12; ctx.fillStyle = '#fff'; ctx.beginPath(); ctx.arc(CARD_W - 120, 140, 260, 0, Math.PI * 2); ctx.fill();
            ctx.beginPath(); ctx.arc(80, CARD_H - 160, 200, 0, Math.PI * 2); ctx.fill(); ctx.globalAlpha = 1;

            // cabeçalho: logo + nome
            if (logo) { ctx.save(); cardRound(ctx, 64, 64, 96, 96, 26); ctx.clip(); ctx.drawImage(logo, 64, 64, 96, 96); ctx.restore(); }
            ctx.fillStyle = '#fff'; ctx.font = cardFonte(800, 44); ctx.fillText('Economiza Alequizão', 184, 112);
            ctx.font = cardFonte(600, 24); ctx.fillStyle = 'rgba(255,255,255,.78)'; ctx.fillText('PREÇOS REAIS DAS NOTAS FISCAIS · ALAGOAS', 184, 148);

            // cartão branco
            const cx = 64, cy = 212, cw = CARD_W - 128, ch = CARD_H - 212 - 200;
            ctx.save(); ctx.shadowColor = 'rgba(0,0,0,.28)'; ctx.shadowBlur = 50; ctx.shadowOffsetY = 20;
            ctx.fillStyle = '#fff'; cardRound(ctx, cx, cy, cw, ch, 40); ctx.fill(); ctx.restore();

            let y = cy + 74; const px = cx + 56, maxW = cw - 112;
            ctx.fillStyle = '#0a7d4a'; ctx.font = cardFonte(800, 26); ctx.fillText(String(d.rotulo || '').toUpperCase(), px, y); y += 54;

            ctx.fillStyle = '#12231a'; ctx.font = cardFonte(800, 58);
            const tit = cardLinhas(ctx, String(d.titulo || '').toUpperCase(), maxW, 3);
            tit.forEach(l => { ctx.fillText(l, px, y); y += 70; }); y += 10;

            if (d.preco) {
                ctx.fillStyle = '#0a7d4a'; ctx.font = cardFonte(800, 132); ctx.fillText(d.preco, px, y + 100);
                const pw = ctx.measureText(d.preco).width;
                if (d.unidade) { ctx.fillStyle = '#5d6b62'; ctx.font = cardFonte(700, 30); ctx.fillText(d.unidade, px + pw + 18, y + 100); }
                y += 150;
                if (d.precoNota) { ctx.fillStyle = '#5d6b62'; ctx.font = cardFonte(600, 28); ctx.fillText(cardCortar(ctx, d.precoNota, maxW), px, y); y += 44; }
                y += 16;
            }

            if (d.chips && d.chips.length) {
                let x = px; const alt = 54;
                for (const chip of d.chips) {
                    ctx.font = cardFonte(700, 26); const w = ctx.measureText(chip.t).width + 44;
                    if (x + w > px + maxW) { x = px; y += alt + 14; }
                    cardChip(ctx, x, y, chip.t, chip.cor || '#075f38', chip.fundo || '#e3f4ea'); x += w + 14;
                }
                y += alt + 44;
            }

            // altura reservada ao bloco de endereço na base do cartão
            const blocoAlt = (d.loja ? 50 : 0) + (d.endereco ? 40 : 0) + (d.cidade ? 40 : 0) + ((d.loja || d.endereco || d.cidade) ? 40 : 0);
            if (d.linhas && d.linhas.length) {
                const disponivel = (cy + ch - 56 - blocoAlt) - y - 30;
                const cabem = Math.max(0, Math.floor(disponivel / 66));
                ctx.strokeStyle = '#e3e8e0'; ctx.lineWidth = 2;
                for (const l of d.linhas.slice(0, cabem)) {
                    ctx.beginPath(); ctx.moveTo(px, y - 26); ctx.lineTo(px + maxW, y - 26); ctx.stroke();
                    ctx.fillStyle = '#12231a'; ctx.font = cardFonte(700, 30);
                    ctx.font = cardFonte(800, 30); const bw = ctx.measureText(l.b || '').width;
                    ctx.font = cardFonte(700, 30); ctx.fillText(cardCortar(ctx, l.a, maxW - bw - 30), px, y + 12);
                    ctx.fillStyle = '#0a7d4a'; ctx.font = cardFonte(800, 30); ctx.textAlign = 'right'; ctx.fillText(l.b || '', px + maxW, y + 12); ctx.textAlign = 'left';
                    y += 66;
                }
                y += 10;
            }

            // loja / endereço (fixo na base do cartão)
            let by = cy + ch - 56;
            const bloco = [];
            if (d.cidade) bloco.push({ t: d.cidade, f: cardFonte(500, 28), cor: '#5d6b62' });
            if (d.endereco) bloco.push({ t: d.endereco, f: cardFonte(500, 28), cor: '#5d6b62' });
            if (d.loja) bloco.push({ t: d.loja, f: cardFonte(800, 36), cor: '#12231a' });
            for (const b of bloco) { ctx.fillStyle = b.cor; ctx.font = b.f; ctx.fillText(cardCortar(ctx, b.t, maxW), px, by); by -= (b.f.includes('36px') ? 50 : 40); }
            if (bloco.length) { ctx.fillStyle = '#0a7d4a'; ctx.font = cardFonte(800, 24); ctx.fillText(d.ondeRotulo || 'ONDE', px, by - 6); }

            // rodapé
            const fy = CARD_H - 200;
            ctx.fillStyle = '#fff'; ctx.font = cardFonte(800, 40); ctx.fillText('alequizao.com/economizaalagoas', 64, fy + 86);
            ctx.font = cardFonte(600, 26); ctx.fillStyle = 'rgba(255,255,255,.85)';
            ctx.fillText(d.rodape || 'Pesquise qualquer produto e veja onde está mais barato perto de você.', 64, fy + 128);
            ctx.textAlign = 'right'; ctx.fillStyle = 'rgba(255,255,255,.7)'; ctx.font = cardFonte(600, 24);
            ctx.fillText('Gerado em ' + new Date().toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }), CARD_W - 64, fy + 168);
            ctx.fillText('Desenvolvido por Alequizão', CARD_W - 64, fy + 46); ctx.textAlign = 'left';

            return new Promise(res => c.toBlob(b => res(b), 'image/png'));
        }

        /* ---- janela de prévia + envio ---- */
        async function abrirCard(dados, texto, nomeArquivo) {
            const modal = document.getElementById('cardModal'), img = document.getElementById('cardImg'), st = document.getElementById('cardStatus');
            if (cardAtual && cardAtual.url) URL.revokeObjectURL(cardAtual.url);
            cardAtual = null; img.removeAttribute('src'); img.classList.add('opacity-0');
            st.textContent = 'Gerando o card…'; modal.classList.remove('hidden');
            try {
                const blob = await gerarCardPNG(dados);
                const url = URL.createObjectURL(blob);
                cardAtual = { blob, url, texto, nome: (nomeArquivo || 'economiza-alequizao') + '.png' };
                img.src = url; img.onload = () => img.classList.remove('opacity-0');
                const file = new File([blob], cardAtual.nome, { type: 'image/png' });
                const podeArquivo = !!(navigator.canShare && navigator.canShare({ files: [file] }));
                document.getElementById('cardBtnEnviar').textContent = podeArquivo ? 'Enviar card + link' : 'Abrir WhatsApp';
                st.textContent = podeArquivo ? 'A imagem vai junto com o texto e o link.' : 'Neste aparelho a imagem é baixada e o WhatsApp abre com o texto e o link. É só anexar a imagem.';
            } catch (e) { st.textContent = 'Não consegui gerar o card. Tente de novo.'; }
        }
        function fecharCard() { document.getElementById('cardModal').classList.add('hidden'); }
        function baixarCard() {
            if (!cardAtual) return;
            const a = document.createElement('a'); a.href = cardAtual.url; a.download = cardAtual.nome; document.body.appendChild(a); a.click(); a.remove();
            toast('Imagem salva.');
        }
        async function enviarCard() {
            if (!cardAtual) return;
            const file = new File([cardAtual.blob], cardAtual.nome, { type: 'image/png' });
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                try { await navigator.share({ files: [file], text: cardAtual.texto, title: 'Economiza Alequizão' }); fecharCard(); return; }
                catch (e) { if (e && e.name === 'AbortError') return; }
            }
            baixarCard();
            window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(cardAtual.texto)}`, '_blank');
        }
        function copiarTextoCard() {
            if (!cardAtual) return;
            (navigator.clipboard ? navigator.clipboard.writeText(cardAtual.texto) : Promise.reject()).then(() => toast('Texto copiado.'), () => toast('Não deu para copiar.', true));
        }
        document.addEventListener('click', e => { if (e.target.id === 'cardModal') fecharCard(); });

        /* ---- montagem dos cards por tipo ---- */
        function cardProduto(idx) {
            const item = currentData[idx]; if (!item) return;
            const p = item.produto, v = p.venda || {}, est = item.estabelecimento || {}, end = est.endereco || {};
            const fuel = abaAtual === 'combustivel';
            const mapa = (end.latitude && end.longitude) ? `https://www.google.com/maps?q=${end.latitude},${end.longitude}` : '';
            const loja = est.nomeFantasia || est.razaoSocial || 'Estabelecimento';
            const dist = distancia(LOCAL.latitude, LOCAL.longitude, end.latitude, end.longitude);
            const unidade = p.unidadeMedida || (fuel ? 'LITRO' : 'UN');
            const UNID = { UN:'unidade', UND:'unidade', UNID:'unidade', PC:'peça', PÇ:'peça', L:'litro', LT:'litro', LITRO:'litro', KG:'kg', G:'grama', CX:'caixa', PCT:'pacote', FD:'fardo', PAR:'par', M:'metro', MT:'metro', M2:'m²', DZ:'dúzia', SC:'saco', FR:'frasco', GL:'galão' };
            const unidTxt = fuel ? 'litro' : (UNID[String(unidade).toUpperCase().replace(/[^A-ZÇ0-9]/g, '')] || String(unidade).toLowerCase());
            const chips = [];
            if (idx === 0) chips.push({ t: '🏆 Menor preço encontrado', cor: '#7a5600', fundo: '#fdf0c2' });
            if (v.dataVenda) chips.push({ t: 'Última venda ' + String(tempoRelativo(v.dataVenda)).replace(/^Há /, 'há ') });
            if (item.vendasNoLocal > 0) chips.push({ t: `Vendido ${item.vendasNoLocal}× nesta loja` });
            if (dist) chips.push({ t: `${String(dist).replace('.', ',')} km de você` });
            if (!fuel && p.gtin && p.gtin !== '0') chips.push({ t: 'Cód. ' + p.gtin, cor: '#5d6b62', fundo: '#eef1ec' });
            const declarado = v.valorDeclarado && v.valorDeclarado != v.valorVenda ? `Preço declarado ${fmtPreco(v.valorDeclarado)} · pago ${fmtPreco(v.valorVenda)}` : '';
            const dados = {
                rotulo: fuel ? 'Combustível mais barato' : 'Achei mais barato',
                titulo: p.descricao || p.descricaoSefaz || 'Produto',
                preco: fmtPreco(v.valorVenda), unidade: 'por ' + unidTxt, precoNota: declarado,
                chips, loja,
                endereco: [end.nomeLogradouro, end.numeroImovel].filter(Boolean).join(', '),
                cidade: [end.bairro, end.municipio].filter(Boolean).join(' · '),
                rodape: fuel ? 'Compare gasolina, álcool, diesel e GNV nos postos perto de você.' : 'Pesquise qualquer produto e veja onde está mais barato perto de você.'
            };
            const texto = `${fuel ? '⛽' : '🛒'} Achei *${p.descricao}* por *${fmtPreco(v.valorVenda)}*${fuel ? ' o litro' : ''}!\n🏪 ${loja}${mapa ? `\n📍 ${mapa}` : ''}\n\n🔍 Pesquise e economize no *Economiza Alequizão*:\n👉 ${CARD_SITE}${fuel ? 'combustiveis' : ''}`;
            abrirCard(dados, texto, (fuel ? 'combustivel-' : 'produto-') + String(p.descricao || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').slice(0, 40));
        }
        function compartilhar(idx) { cardProduto(idx); }

        function cardLoja() {
            if (!lojaAtual) return;
            const L = lojaAtual, nome = L.nome || ('CNPJ ' + L.cnpj);
            const mapa = (L.latitude && L.longitude) ? `https://www.google.com/maps?q=${L.latitude},${L.longitude}` : '';
            const link = `${CARD_SITE}loja/${L.cnpj}`;
            const vendas48 = lojaVendas48.length, prod48 = new Set(lojaVendas48.map(v => (v.codigo || '') + '|' + (v.gtin || ''))).size;
            const chips = [{ t: `${lojaProdutos.length} produto${lojaProdutos.length === 1 ? '' : 's'} com preço` }];
            if (vendas48) chips.push({ t: `${vendas48} venda${vendas48 === 1 ? '' : 's'} nas últimas 48 h` });
            const ultima = lojaProdutos.map(p => p.ultima_venda).filter(Boolean).sort().pop();
            if (ultima) chips.push({ t: 'Última venda ' + String(tempoRelativo(ultima)).replace(/^Há /, 'há '), cor: '#5d6b62', fundo: '#eef1ec' });
            const top = lojaProdutos.slice().sort((a, b) => (b.vendas || 0) - (a.vendas || 0)).slice(0, 6)
                .map(p => ({ a: `${p.descricao || ('Cód. ' + p.codigo)}  ·  ${Number(p.vendas || 0)} ${Number(p.vendas || 0) === 1 ? 'venda' : 'vendas'}`, b: fmtPreco(p.valor_atual) }));
            const dados = {
                rotulo: 'Preços nesta loja', titulo: nome, chips, linhas: top,
                ondeRotulo: 'ENDEREÇO', endereco: [L.logradouro, L.numero].filter(Boolean).join(', '), cidade: [L.bairro, L.municipio].filter(Boolean).join(' · '),
                rodape: 'Veja todos os produtos e preços desta loja no link.'
            };
            const texto = `🏪 *${nome}*\n📍 ${[L.logradouro, L.numero, L.bairro, L.municipio].filter(Boolean).join(', ')}${mapa ? `\n🗺️ ${mapa}` : ''}\n🛒 ${lojaProdutos.length} produto(s) com preço${vendas48 ? ` · ${vendas48} venda(s) nas últimas 48 h` : ''}\n\n🔍 Veja todos os preços desta loja no *Economiza Alequizão*:\n👉 ${link}`;
            abrirCard(dados, texto, 'loja-' + String(nome).toLowerCase().replace(/[^a-z0-9]+/g, '-').slice(0, 40));
        }
        function cardProdutoLoja(i) {
            const p = (window._lojaItensRender || [])[i]; if (!p || !lojaAtual) return;
            const L = lojaAtual, nome = L.nome || ('CNPJ ' + L.cnpj);
            const mapa = (L.latitude && L.longitude) ? `https://www.google.com/maps?q=${L.latitude},${L.longitude}` : '';
            const chips = [];
            if (p.ultima_venda) chips.push({ t: 'Última venda ' + String(tempoRelativo(p.ultima_venda)).replace(/^Há /, 'há ') });
            if (p.vendas) chips.push({ t: `Vendido ${Number(p.vendas)}× nesta loja` });
            if (p.gtin && p.gtin !== '0') chips.push({ t: 'Cód. ' + p.gtin, cor: '#5d6b62', fundo: '#eef1ec' });
            const dados = {
                rotulo: 'Preço registrado', titulo: p.descricao || ('Cód. ' + p.codigo), preco: fmtPreco(p.valor_atual),
                precoNota: p.menor != p.maior ? `Já variou de ${fmtPreco(p.menor)} a ${fmtPreco(p.maior)}` : '',
                chips, loja: nome, endereco: [L.logradouro, L.numero].filter(Boolean).join(', '), cidade: [L.bairro, L.municipio].filter(Boolean).join(' · ')
            };
            const texto = `🛒 *${p.descricao}* por *${fmtPreco(p.valor_atual)}*\n🏪 ${nome}${mapa ? `\n📍 ${mapa}` : ''}\n\n🔍 Veja todos os preços desta loja no *Economiza Alequizão*:\n👉 ${CARD_SITE}loja/${L.cnpj}`;
            abrirCard(dados, texto, 'produto-' + String(p.descricao || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').slice(0, 40));
        }

        function abrirModalHistorico(idx) {
            const item = currentData[idx]; if (!item) return;
            const p = item.produto, est = item.estabelecimento || {};
            document.getElementById('historicoProdNome').textContent = p.descricao || 'Produto';
            document.getElementById('historicoLojaNome').textContent = est.nomeFantasia || est.razaoSocial || 'Estabelecimento';
            const lista = document.getElementById('historicoLista');
            const hist = [...(item.historico || [])].reverse();
            if (hist.length) {
                lista.innerHTML = hist.map((e, i) => {
                    const d = new Date(e.date.replace(' ', 'T') + '-03:00'); // banco em horário de Maceió
                    const ds = d.toLocaleDateString('pt-BR') + ' ' + d.toLocaleTimeString('pt-BR',{hour:'2-digit',minute:'2-digit'});
                    const atual = i === 0;
                    let tend = '';
                    if (!atual && hist[i-1]) {
                        if (parseFloat(hist[i-1].price) > parseFloat(e.price)) tend = ' <i class="ph-bold ph-trend-up text-[10px] text-red-500/80"></i>';
                        else if (parseFloat(hist[i-1].price) < parseFloat(e.price)) tend = ' <i class="ph-bold ph-trend-down text-[10px] text-green-500/80"></i>';
                    }
                    return `<tr class="border-b border-gray-50"><td class="py-3 text-[13px] text-gray-500">${ds}</td><td class="py-3 text-right text-sm ${atual?'text-gray-900 font-bold':'text-gray-600'}">${fmtPreco(e.price)}${atual?' <span class="bg-green-100 text-green-600 text-[9px] font-bold px-1.5 py-0.5 rounded ml-1">ATUAL</span>':''}${tend}</td></tr>`;
                }).join('');
            } else lista.innerHTML = '<tr><td colspan="2" class="py-6 text-center text-gray-400 text-sm">Sem histórico ainda.</td></tr>';
            const modal = document.getElementById('historicoModal'), c = document.getElementById('historicoModalContent');
            modal.classList.remove('hidden');
            setTimeout(() => { c.classList.remove('scale-95'); c.classList.add('scale-100'); }, 10);
        }
        function fecharModalHistorico() {
            const modal = document.getElementById('historicoModal'), c = document.getElementById('historicoModalContent');
            c.classList.remove('scale-100'); c.classList.add('scale-95');
            setTimeout(() => modal.classList.add('hidden'), 200);
        }
        document.getElementById('historicoModal').addEventListener('click', e => { if (e.target.id === 'historicoModal') fecharModalHistorico(); });

        /* =================== CONTAS (login/cadastro) =================== */
        const APP_URL = BASE_PATH + '/app.php';
        let USER = null;
        let authModo = 'login';

        const esc = s => (s == null ? '' : String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])));

        async function appPost(acao, body) {
            const resp = await fetch(`${APP_URL}?acao=${acao}`, {
                method: 'POST', headers: {'Content-Type':'application/json'},
                credentials: 'same-origin', body: JSON.stringify(body || {})
            });
            const data = await resp.text().then(t => { try { return JSON.parse(t); } catch (e) { return {}; } });
            return { ok: resp.ok && data.ok, status: resp.status, data };
        }

        async function checarSessao() {
            try { const r = await appPost('sessao', {}); USER = r.data.usuario || null; }
            catch (e) { USER = null; }
            atualizarUIauth();
        }

        function atualizarUIauth() {
            const logado = !!USER;
            document.getElementById('btn-entrar').classList.toggle('hidden', logado);
            document.getElementById('user-box').classList.toggle('hidden', !logado);
            document.getElementById('user-box').classList.toggle('flex', logado);
            document.getElementById('nav-monitor').classList.toggle('hidden', !logado);
            document.getElementById('nav-monitor').classList.toggle('flex', logado);
            if (logado) document.getElementById('user-nome').textContent = USER.nome;
            document.getElementById('link-admin').classList.toggle('hidden', !(logado && USER.is_admin));
            if (logado) atualizarBadgeMonitor();
        }

        function abrirAuth(modo) {
            authModo = modo || 'login';
            aplicarModoAuth();
            document.getElementById('auth-erro').classList.add('hidden');
            const m = document.getElementById('authModal'), c = document.getElementById('authModalContent');
            m.classList.remove('hidden');
            setTimeout(() => { c.classList.remove('scale-95'); c.classList.add('scale-100'); }, 10);
        }
        function fecharAuth() {
            const m = document.getElementById('authModal'), c = document.getElementById('authModalContent');
            c.classList.remove('scale-100'); c.classList.add('scale-95');
            setTimeout(() => m.classList.add('hidden'), 200);
        }
        function alternarAuth() { abrirAuth(authModo === 'login' ? 'cadastro' : 'login'); }
        function aplicarModoAuth() {
            const cad = authModo === 'cadastro';
            document.getElementById('auth-titulo').textContent = cad ? 'Criar conta' : 'Entrar';
            document.getElementById('auth-submit').textContent = cad ? 'Cadastrar' : 'Entrar';
            document.getElementById('campo-nome').classList.toggle('hidden', !cad);
            document.getElementById('auth-nome').required = cad;
            document.getElementById('auth-troca-texto').textContent = cad ? 'Já tem conta?' : 'Ainda não tem conta?';
            document.getElementById('auth-troca-btn').textContent = cad ? 'Entrar' : 'Cadastre-se';
            document.getElementById('auth-senha').setAttribute('autocomplete', cad ? 'new-password' : 'current-password');
            // Login aceita usuário (ex.: alequizao) ou e-mail; cadastro exige e-mail
            document.getElementById('auth-email').type = cad ? 'email' : 'text';
            document.getElementById('auth-email').setAttribute('autocomplete', cad ? 'email' : 'username');
            document.getElementById('auth-email-label').textContent = cad ? 'E-mail' : 'E-mail ou usuário';
        }
        function authErro(msg) {
            const e = document.getElementById('auth-erro');
            e.textContent = msg; e.classList.remove('hidden');
        }

        async function enviarAuth(ev) {
            ev.preventDefault();
            const nome = document.getElementById('auth-nome').value.trim();
            const email = document.getElementById('auth-email').value.trim();
            const senha = document.getElementById('auth-senha').value;
            const acao = authModo === 'cadastro' ? 'registrar' : 'login';
            const r = await appPost(acao, { nome, email, senha });
            if (!r.ok) { authErro(r.data.message || 'Não foi possível concluir.'); return false; }
            USER = r.data.usuario;
            atualizarUIauth();
            fecharAuth();
            document.getElementById('auth-nome').value = document.getElementById('auth-senha').value = '';
            // Se havia uma intenção de monitorar, conclui
            if (intencaoMonitorar !== null) { const i = intencaoMonitorar; intencaoMonitorar = null; monitorarItem(i); }
            return false;
        }

        async function sair() {
            await appPost('logout', {});
            USER = null;
            atualizarUIauth();
            if (abaAtual === 'monitor') trocarAba('produtos');
        }

        /* =================== MONITORAMENTO =================== */
        let intencaoMonitorar = null;

        async function monitorarItem(idx) {
            if (!USER) { intencaoMonitorar = idx; abrirAuth('login'); return; }
            const item = currentData[idx]; if (!item) return;
            const p = item.produto || {};
            await garantirLocalizacao();
            const payload = {
                latitude: LOCAL.latitude, longitude: LOCAL.longitude,
                raio: parseInt((abaAtual === 'combustivel' ? document.getElementById('raio-fuel') : document.getElementById('raio')).value)
            };
            if (abaAtual === 'combustivel') {
                const f = FUEL_TYPES.find(x => x.id === fuelAtual);
                payload.tipoCombustivel = fuelAtual;
                payload.descricao = f ? f.nome : ('Combustível ' + fuelAtual);
                payload.rotulo = payload.descricao;
            } else {
                if (p.gtin && p.gtin !== '0') payload.gtin = p.gtin;
                else payload.descricao = p.descricao || p.descricaoSefaz;
                payload.rotulo = p.descricao || p.descricaoSefaz;
            }
            const r = await appPost('monitor_add', payload);
            if (r.ok) { toast('Monitoramento ativado! Veja em "Monitorados".'); atualizarBadgeMonitor(); }
            else toast(r.data.message || 'Não foi possível monitorar.', true);
        }

        async function atualizarBadgeMonitor() {
            if (!USER) return;
            const r = await appPost('monitor_list', {});
            if (!r.ok) return;
            const total = (r.data.monitoramentos || []).reduce((s, m) => s + (m.novidades || 0), 0);
            const badge = document.getElementById('nav-monitor-badge');
            if (total > 0) { badge.textContent = total > 99 ? '99+' : total; badge.classList.remove('hidden'); }
            else badge.classList.add('hidden');
        }

        async function carregarMonitorados() {
            const lista = document.getElementById('monitor-lista');
            const vazio = document.getElementById('monitor-vazio');
            lista.innerHTML = '<div class="col-span-full text-center py-8"><div class="w-10 h-10 border-4 border-green-500 border-t-transparent rounded-full animate-spin mx-auto"></div></div>';
            const r = await appPost('monitor_list', {});
            const mons = r.ok ? (r.data.monitoramentos || []) : [];
            vazio.classList.toggle('hidden', mons.length > 0);
            if (!mons.length) { lista.innerHTML = ''; return; }
            lista.innerHTML = mons.map(m => {
                const icone = m.tipo === 'combustivel' ? 'ph-gas-pump' : 'ph-package';
                const sub = m.tipo === 'combustivel' ? 'Combustível'
                          : (m.tipo === 'gtin' ? ('Cód. ' + esc(m.gtin)) : 'Por descrição');
                const badge = m.novidades > 0
                    ? `<span class="bg-amber-400 text-gray-900 text-xs font-bold px-2 py-1 rounded-full">${m.novidades} nova${m.novidades>1?'s':''}</span>`
                    : `<span class="text-xs text-gray-400">Em dia</span>`;
                const checagem = m.ultima_checagem ? `Conferido em ${fmtDataBR(m.ultima_checagem)}` : 'Ainda não conferido';
                return `<div class="prod-card bg-white rounded-xl p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0 cursor-pointer flex-grow" onclick="verMonitor(${m.id})">
                        <div class="flex items-center gap-2">
                            <span class="ico-tile"><i class="ph-bold ${icone}"></i></span>
                            <h3 class="font-semibold text-gray-800 truncate">${esc(m.rotulo)}</h3>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">${sub} · raio ${m.raio} km</p>
                        <p class="text-[11px] text-gray-400 mt-0.5">${checagem}</p>
                    </div>
                    <div class="flex flex-col items-end gap-2 shrink-0">
                        ${badge}
                        <div class="flex gap-1">
                            <button onclick="verMonitor(${m.id})" class="bg-green-600 hover:bg-green-700 text-white text-xs px-3 py-1.5 rounded-lg transition"><i class="ph-bold ph-eye"></i></button>
                            <button onclick="removerMonitor(${m.id})" class="bg-gray-100 hover:bg-red-100 text-gray-500 hover:text-red-500 text-xs px-3 py-1.5 rounded-lg transition"><i class="ph-bold ph-trash"></i></button>
                        </div>
                    </div>
                </div>`;
            }).join('');
        }

        async function removerMonitor(id) {
            if (!confirm('Deixar de monitorar este item?')) return;
            const r = await appPost('monitor_remove', { id });
            if (r.ok) { carregarMonitorados(); atualizarBadgeMonitor(); }
        }

        let mdNovas = [], mdHist = [], mdLojas = [], mdVendasMap = {};

        async function verMonitor(id) {
            abrirMonitor();
            document.getElementById('md-loading').classList.remove('hidden');
            document.getElementById('md-novas').innerHTML = '';
            document.getElementById('md-historico').innerHTML = '';
            document.getElementById('md-lojas').innerHTML = '';
            document.getElementById('md-filtro').value = '';
            document.getElementById('md-ordenar').value = 'recente';
            await garantirLocalizacao(); // distância parte da posição exata
            const r = await appPost('monitor_ver', { id });
            document.getElementById('md-loading').classList.add('hidden');
            if (!r.ok) { document.getElementById('md-novas').innerHTML = `<p class="text-center text-red-500 py-6">${esc(r.data.message||'Erro ao carregar.')}</p>`; return; }
            const m = r.data.monitor;
            mdNovas = r.data.novas || [];
            mdHist  = r.data.historico || [];
            mdLojas = r.data.lojas || [];
            mdVendasMap = {};
            mdLojas.forEach(l => { mdVendasMap[l.cnpj] = l.vendas; });
            document.getElementById('monitor-titulo').textContent = m.rotulo;
            document.getElementById('md-novas-count').textContent = mdNovas.length;
            renderMonitorListas();
            renderMonitorLojas();
            abaMonitorDetalhe('novas');
            atualizarBadgeMonitor();
        }

        // Filtra/ordena e redesenha as listas de Novas e Histórico
        function renderMonitorListas() {
            const t = document.getElementById('md-filtro').value.toLowerCase().trim();
            const ordem = document.getElementById('md-ordenar').value;
            const prep = (arr, vazio) => {
                let l = arr.filter(v => !t || [v.loja, v.endereco, v.bairro, v.descricao].filter(Boolean).join(' ').toLowerCase().includes(t));
                l = l.slice();
                if (ordem === 'preco')          l.sort((a,b) => (a.valor||0) - (b.valor||0));
                else if (ordem === 'distancia') l.sort((a,b) => (distVenda(a) ?? Infinity) - (distVenda(b) ?? Infinity));
                else                            l.sort((a,b) => String(b.data_venda||'').localeCompare(String(a.data_venda||'')));
                return l.length ? l.map(vendaCard).join('') : vazio;
            };
            document.getElementById('md-novas').innerHTML = prep(mdNovas,
                '<p class="text-center text-gray-400 py-8"><i class="ph-bold ph-check-circle text-green-500 text-2xl block mb-2"></i>Nenhuma venda nova desde a última conferida.</p>');
            document.getElementById('md-historico').innerHTML = prep(mdHist,
                '<p class="text-center text-gray-400 py-8">Sem histórico ainda. O coletor vai acumular vendas ao longo do tempo.</p>');
        }

        // Ranking: lojas que mais vendem o item (+ mais próxima)
        function renderMonitorLojas() {
            const box = document.getElementById('md-lojas');
            if (!mdLojas.length) { box.innerHTML = '<p class="text-center text-gray-400 py-8">Sem dados de lojas ainda.</p>'; return; }
            const comDist = mdLojas.map(l => ({ ...l, _d: distNumLL(l.latitude, l.longitude) }));
            const maxV = comDist.reduce((m,l) => Math.max(m, l.vendas||0), 0) || 1;
            const proxima = comDist.filter(l => l._d !== null).sort((a,b) => a._d - b._d)[0];
            box.innerHTML = comDist.map((l,i) => {
                const mapa = (l.latitude && l.longitude) ? `https://www.google.com/maps?q=${l.latitude},${l.longitude}` : '';
                const ehProx = proxima && l.cnpj === proxima.cnpj;
                return `<div class="mini-card">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-800 truncate">
                                ${i===0 ? '<i class="ph-fill ph-crown text-amber-400 mr-1" title="Vende mais"></i>' : ''}${esc(l.loja)}
                                ${ehProx ? '<span class="ml-1 text-[10px] bg-green-100 text-green-700 px-1.5 py-0.5 rounded-full">mais próxima</span>' : ''}
                            </p>
                            ${l.bairro ? `<p class="text-[11px] text-gray-400 truncate">${esc(l.bairro)}${l._d!==null ? ' · ' + l._d.toFixed(1) + ' km' : ''}</p>` : (l._d!==null ? `<p class="text-[11px] text-gray-400">${l._d.toFixed(1)} km</p>` : '')}
                        </div>
                        <div class="text-right shrink-0">
                            <p class="text-base font-bold text-green-600 leading-none">${l.valor_atual!=null ? fmtPreco(l.valor_atual) : '—'}</p>
                            <p class="text-[11px] text-gray-400 mt-0.5">${l.vendas} venda(s)</p>
                            ${mapa ? `<a href="${mapa}" target="_blank" class="text-xs text-green-600 hover:underline"><i class="ph-bold ph-path mr-1"></i>Rota</a>` : ''}
                        </div>
                    </div>
                    <div class="mt-2 h-1.5 bg-gray-200 rounded-full overflow-hidden"><div class="h-full bg-gradient-to-r from-green-500 to-green-400" style="width:${Math.round((l.vendas||0)/maxV*100)}%"></div></div>
                </div>`;
            }).join('');
        }

        function distVenda(v) { return distNumLL(v.latitude, v.longitude); }
        function distNumLL(lat, lon) {
            const d = distancia(LOCAL.latitude, LOCAL.longitude, lat, lon);
            return d === null ? null : parseFloat(d);
        }

        function vendaCard(v) {
            const mapa = (v.latitude && v.longitude) ? `https://www.google.com/maps?q=${v.latitude},${v.longitude}` : '';
            const dist = distVenda(v);
            const nVendas = mdVendasMap[v.cnpj];
            return `<div class="mini-card flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-800 truncate">${esc(v.descricao || v.loja)}</p>
                    <p class="text-xs text-gray-500 truncate"><i class="ph-bold ph-storefront text-green-600 mr-1"></i>${esc(v.loja)}</p>
                    ${v.endereco ? `<p class="text-[11px] text-gray-400 truncate">${esc(v.endereco)}${v.bairro ? ' · ' + esc(v.bairro) : ''}</p>` : ''}
                    <div class="flex flex-wrap gap-x-3 gap-y-0.5 mt-0.5 text-[11px] text-gray-400">
                        <span><i class="ph-bold ph-clock mr-1"></i>${fmtDataBR(v.data_venda)}</span>
                        ${dist!==null ? `<span><i class="ph-bold ph-path mr-1 text-green-600"></i>${dist.toFixed(1)} km</span>` : ''}
                        ${nVendas ? `<span title="Vendas registradas nesta loja"><i class="ph-bold ph-receipt mr-1 text-green-600"></i>${nVendas}× aqui</span>` : ''}
                    </div>
                </div>
                <div class="text-right shrink-0">
                    <p class="text-lg font-bold text-green-600 leading-none">${fmtPreco(v.valor)}</p>
                    ${mapa ? `<a href="${mapa}" target="_blank" class="text-xs text-green-600 hover:underline mt-1 inline-block"><i class="ph-bold ph-path mr-1"></i>Rota</a>` : ''}
                </div>
            </div>`;
        }

        function fmtDataBR(s) {
            if (!s) return '';
            const d = parseData(s); // banco em horário de Maceió
            if (isNaN(d)) return s;
            const o = { timeZone: 'America/Maceio' };
            return d.toLocaleDateString('pt-BR', o) + ' ' + d.toLocaleTimeString('pt-BR', {...o, hour:'2-digit', minute:'2-digit'});
        }

        function abaMonitorDetalhe(qual) {
            document.getElementById('md-novas').classList.toggle('hidden', qual !== 'novas');
            document.getElementById('md-historico').classList.toggle('hidden', qual !== 'historico');
            document.getElementById('md-lojas').classList.toggle('hidden', qual !== 'lojas');
            document.getElementById('md-filtros').classList.toggle('hidden', qual === 'lojas'); // filtro não se aplica ao ranking
            const tabs = { novas:'md-tab-novas', historico:'md-tab-historico', lojas:'md-tab-lojas' };
            Object.entries(tabs).forEach(([k,id]) => {
                document.getElementById(id).className = 'md-tab flex-1 py-2.5 border-b-2 ' +
                    (k === qual ? 'text-green-600 border-green-600' : 'text-gray-500 border-transparent');
            });
        }

        function abrirMonitor() {
            const m = document.getElementById('monitorModal'), c = document.getElementById('monitorModalContent');
            m.classList.remove('hidden');
            setTimeout(() => { c.classList.remove('scale-95'); c.classList.add('scale-100'); }, 10);
        }
        function fecharMonitor() {
            const m = document.getElementById('monitorModal'), c = document.getElementById('monitorModalContent');
            c.classList.remove('scale-100'); c.classList.add('scale-95');
            setTimeout(() => m.classList.add('hidden'), 200);
        }
        document.getElementById('authModal').addEventListener('click', e => { if (e.target.id === 'authModal') fecharAuth(); });
        document.getElementById('monitorModal').addEventListener('click', e => { if (e.target.id === 'monitorModal') fecharMonitor(); });

        /* Toast simples */
        function toast(msg, erro) {
            let t = document.getElementById('toast');
            if (!t) { t = document.createElement('div'); t.id = 'toast'; t.className = 'fixed top-20 left-1/2 -translate-x-1/2 z-[60] px-4 py-2.5 rounded-lg shadow-lg text-white text-sm transition-opacity duration-300'; document.body.appendChild(t); }
            t.style.background = erro ? '#dc2626' : '#059669';
            t.textContent = msg;
            t.style.opacity = '1';
            clearTimeout(window._toastT);
            window._toastT = setTimeout(() => { t.style.opacity = '0'; }, 3500);
        }

        // Geolocalização + inicialização
        window.onload = function() {
            renderFuelTabs();
            checarSessao();
            garantirLocalizacao(); // pede a posição exata já no carregamento
            const li = document.getElementById('local-info');
            if (li) { li.style.cursor = 'pointer'; li.title = 'Toque para atualizar sua localização';
                      li.addEventListener('click', () => garantirLocalizacao(true)); }
            // Atalhos do PWA (?aba=produtos|combustivel|monitor)
            const aba = new URLSearchParams(location.search).get('aba');
            if (aba === 'combustivel' || aba === 'monitor') setTimeout(() => trocarAba(aba), 50);
        };

        // Registro do Service Worker (PWA)
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('sw.js').catch(() => {});
            });
        }

// ---- Selo de status da SEFAZ (status.php, atualizado por cron a cada 2 min) ----
    (function () {
        var box = document.getElementById('sefaz-status'), dot = document.getElementById('sefaz-dot'), txt = document.getElementById('sefaz-txt');
        var mapa = { online: ['bg-green-400', 'SEFAZ no ar'], lento: ['bg-yellow-400', 'SEFAZ lenta'], fora: ['bg-red-500', 'SEFAZ fora do ar'] };
        function hora(iso) { return iso ? new Date(iso).toLocaleString('pt-BR', { timeZone: 'America/Maceio', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : 'nunca'; }
        function checar() {
            fetch('status.php?t=' + Date.now(), { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
                var m = mapa[d.status] || mapa.fora;
                dot.className = 'w-2 h-2 rounded-full ' + m[0];
                txt.textContent = m[1];
                box.title = d.mensagem + ' — resposta em ' + (d.tempo_ms / 1000).toFixed(1) + ' s, verificado ' + hora(d.verificado_em) +
                    (d.status === 'fora' ? '. Último OK: ' + hora(d.ultimo_ok_em) + '. Resultados podem vir do cache.' : '');
                box.classList.remove('hidden'); box.classList.add('inline-flex');
            }).catch(function () {});
        }
        checar(); setInterval(checar, 120000);
    })();

// ---- Atualização automática: páginas abertas recebem a versão nova sozinhas ----
(function () {
    var atual = (typeof APP_VERSAO !== 'undefined') ? APP_VERSAO : '';
    if (!atual) return;
    var aplicando = false;
    function aplicar(nova) {
        if (aplicando) return; aplicando = true;
        toast('Nova versão ' + nova + ' disponível. Atualizando…');
        var p = Promise.resolve();
        if (window.caches) {
            p = p.then(function () { return caches.keys(); })
                 .then(function (ks) { return Promise.all(ks.map(function (k) { return caches.delete(k); })); })
                 .catch(function () {});
        }
        if ('serviceWorker' in navigator) {
            p = p.then(function () { return navigator.serviceWorker.getRegistrations(); })
                 .then(function (rs) { return Promise.all(rs.map(function (r) { return r.update().catch(function () {}); })); })
                 .catch(function () {});
        }
        p.then(function () { setTimeout(function () { location.reload(); }, 1500); });
    }
    function checar() {
        if (document.hidden) return;
        fetch(BASE_PATH + '/versao.json?t=' + Date.now(), { cache: 'no-store' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (d && d.versao && d.versao !== atual) aplicar(d.versao); })
            .catch(function () {});
    }
    setTimeout(checar, 20000);
    setInterval(checar, 60000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) checar(); });
})();
