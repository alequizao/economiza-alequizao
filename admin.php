<?php
/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/**
 * Painel administrativo - Economiza Alequizão
 * Acesso restrito a usuários com is_admin = 1. Login pela própria conta.
 */
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin — Economiza Alequizão</title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="stylesheet" href="vendor/tailwind.css?v=2.1.2">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
body{font-family:'Poppins',sans-serif;background:#f1f5f9}
.card-head{background:linear-gradient(90deg,#059669,#16a34a)}
</style>
</head>
<body class="min-h-screen">

<header class="card-head text-white shadow">
  <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between">
    <span class="font-bold flex items-center gap-2"><i class="fas fa-gauge-high"></i> Painel Admin · Economiza Alequizão</span>
    <div class="flex items-center gap-3 text-sm">
      <a href="index.php" class="hover:underline"><i class="fas fa-arrow-left mr-1"></i>App</a>
      <span id="admin-nome" class="hidden sm:inline"></span>
      <button id="btn-sair" onclick="sair()" class="hidden bg-white/15 hover:bg-white/25 px-3 py-1.5 rounded-lg">Sair</button>
    </div>
  </div>
</header>

<main class="max-w-6xl mx-auto px-4 py-8">

  <!-- Login -->
  <div id="login-box" class="hidden max-w-sm mx-auto bg-white rounded-2xl shadow p-6 mt-10">
    <h1 class="text-lg font-bold mb-1 text-center">Acesso administrativo</h1>
    <p class="text-sm text-gray-500 text-center mb-4">Entre com a conta de administrador.</p>
    <div id="login-erro" class="hidden bg-red-100 text-red-700 text-sm p-2 rounded mb-3"></div>
    <form onsubmit="return entrar(event)" class="space-y-3">
      <input id="email" type="text" placeholder="Usuário" autocomplete="username" autocapitalize="none" spellcheck="false" required class="w-full border border-gray-300 rounded-lg py-2.5 px-3 focus:ring-2 focus:ring-green-500 focus:outline-none">
      <input id="senha" type="password" placeholder="Senha" required class="w-full border border-gray-300 rounded-lg py-2.5 px-3 focus:ring-2 focus:ring-green-500 focus:outline-none">
      <button class="w-full bg-green-600 hover:bg-green-700 text-white py-2.5 rounded-lg font-medium">Entrar</button>
    </form>
  </div>

  <!-- Dashboard -->
  <div id="dash" class="hidden">
    <div id="cards" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-6"></div>
    <div class="grid lg:grid-cols-2 gap-6">
      <div class="bg-white rounded-2xl shadow p-5">
        <div class="flex items-center justify-between mb-3">
          <h2 class="font-bold"><i class="fas fa-users text-green-600 mr-2"></i>Usuários</h2>
          <span id="users-count" class="text-xs text-gray-400"></span>
        </div>
        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="text-xs text-gray-400 uppercase sticky top-0 bg-white"><tr>
              <th class="text-left py-1">Nome</th><th class="text-left">E-mail</th><th class="text-center">Mon.</th><th class="text-right">Cadastro</th>
            </tr></thead>
            <tbody id="users-body"></tbody>
          </table>
        </div>
      </div>
      <div class="bg-white rounded-2xl shadow p-5">
        <h2 class="font-bold mb-3"><i class="fas fa-magnifying-glass text-green-600 mr-2"></i>Termos mais pesquisados</h2>
        <div class="overflow-y-auto max-h-[420px]">
          <table class="w-full text-sm">
            <thead class="text-xs text-gray-400 uppercase sticky top-0 bg-white"><tr>
              <th class="text-left py-1">Termo</th><th class="text-left">Tipo</th><th class="text-right">Buscas</th>
            </tr></thead>
            <tbody id="termos-body"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Fluxo de vendas -->
    <div class="bg-white rounded-2xl shadow p-5 mt-6">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h2 class="font-bold"><i class="fas fa-chart-column text-green-600 mr-2"></i>Fluxo de vendas <span id="fluxo-label" class="text-xs font-normal text-gray-400">(últimos 14 dias)</span></h2>
        <div class="flex items-center gap-2">
          <div id="fluxo-periodos" class="flex gap-1"></div>
          <span id="fluxo-total" class="text-xs text-gray-400"></span>
        </div>
      </div>
      <div id="fluxo-chart" class="flex items-end gap-1 h-40"></div>
    </div>

    <div class="grid lg:grid-cols-2 gap-6 mt-6">
      <!-- Estabelecimentos que mais vendem -->
      <div class="bg-white rounded-2xl shadow p-5">
        <h2 class="font-bold mb-3"><i class="fas fa-store text-green-600 mr-2"></i>Estabelecimentos que mais vendem</h2>
        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="text-xs text-gray-400 uppercase sticky top-0 bg-white"><tr>
              <th class="text-left py-1">Loja</th><th class="text-left">Município</th><th class="text-center">Prod.</th><th class="text-right">Vendas</th>
            </tr></thead>
            <tbody id="estab-body"></tbody>
          </table>
        </div>
      </div>
      <!-- Produtos que mais giram -->
      <div class="bg-white rounded-2xl shadow p-5">
        <h2 class="font-bold mb-3"><i class="fas fa-boxes-stacked text-green-600 mr-2"></i>Produtos com mais vendas</h2>
        <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
          <table class="w-full text-sm">
            <thead class="text-xs text-gray-400 uppercase sticky top-0 bg-white"><tr>
              <th class="text-left py-1">Produto</th><th class="text-center">Lojas</th><th class="text-right">Vendas</th>
            </tr></thead>
            <tbody id="prod-body"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</main>

<script>
const APP = 'app.php';
const esc = s => (s==null?'':String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])));
async function post(acao, body){ const r=await fetch(`${APP}?acao=${acao}`,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(body||{})}); const d=await r.json().catch(()=>({})); return {ok:r.ok&&d.ok,status:r.status,data:d}; }

function mostrarLogin(msg){ document.getElementById('login-box').classList.remove('hidden'); document.getElementById('dash').classList.add('hidden'); document.getElementById('btn-sair').classList.add('hidden'); if(msg){const e=document.getElementById('login-erro');e.textContent=msg;e.classList.remove('hidden');} }

async function entrar(ev){ ev.preventDefault();
  const r = await post('login',{email:document.getElementById('email').value.trim(),senha:document.getElementById('senha').value});
  if(!r.ok){ mostrarLogin(r.data.message||'Falha no login'); return false; }
  if(!r.data.usuario.is_admin){ mostrarLogin('Esta conta não é administradora.'); await post('logout',{}); return false; }
  carregar(); return false;
}
async function sair(){ await post('logout',{}); location.reload(); }

async function carregar(){
  const r = await post('admin_stats',{});
  if(r.status===401){ mostrarLogin(); return; }
  if(r.status===403){ mostrarLogin('Acesso restrito ao administrador.'); return; }
  if(!r.ok){ mostrarLogin(r.data.message||'Erro'); return; }
  document.getElementById('login-box').classList.add('hidden');
  document.getElementById('dash').classList.remove('hidden');
  document.getElementById('btn-sair').classList.remove('hidden');

  const s = r.data.estatisticas;
  const cards = [
    ['Usuários', s.usuarios, 'fa-users'],
    ['Monitoramentos', s.monitoramentos, 'fa-bell'],
    ['Histórico (vendas)', s.historico, 'fa-clock-rotate-left'],
    ['Estabelecimentos', s.estabelecimentos, 'fa-store'],
    ['Consultas', s.consultas, 'fa-magnifying-glass'],
    ['Consultas 24h', s.consultas_24h, 'fa-chart-line'],
  ];
  document.getElementById('cards').innerHTML = cards.map(c=>`
    <div class="bg-white rounded-xl shadow p-4 text-center">
      <i class="fas ${c[2]} text-green-600 text-xl mb-1"></i>
      <p class="text-2xl font-bold text-gray-800">${(c[1]||0).toLocaleString('pt-BR')}</p>
      <p class="text-[11px] text-gray-400 uppercase">${c[0]}</p>
    </div>`).join('');

  const us = r.data.usuarios||[];
  document.getElementById('users-count').textContent = us.length + ' exibidos';
  document.getElementById('users-body').innerHTML = us.map(u=>`
    <tr class="border-b border-gray-50">
      <td class="py-1.5">${esc(u.nome)} ${u.is_admin==1?'<span class="bg-amber-100 text-amber-700 text-[9px] font-bold px-1 rounded">ADMIN</span>':''}</td>
      <td class="text-gray-500">${esc(u.email)}</td>
      <td class="text-center">${u.monitoramentos}</td>
      <td class="text-right text-gray-400 text-xs">${esc((u.criado_em||'').substring(0,10))}</td>
    </tr>`).join('') || '<tr><td colspan="4" class="text-center text-gray-400 py-4">Nenhum usuário.</td></tr>';

  const tt = r.data.top_termos||[];
  document.getElementById('termos-body').innerHTML = tt.map(t=>`
    <tr class="border-b border-gray-50">
      <td class="py-1.5">${esc(t.termo)}</td>
      <td class="text-gray-500">${esc(t.tipo)}</td>
      <td class="text-right font-medium">${t.total}</td>
    </tr>`).join('') || '<tr><td colspan="3" class="text-center text-gray-400 py-4">Sem dados.</td></tr>';

  // Fluxo de vendas (gráfico de barras simples)
  renderFluxoBotoes();
  renderFluxo(r.data.fluxo_vendas||[]);

  // Estabelecimentos que mais vendem
  const te = r.data.top_estabelecimentos||[];
  document.getElementById('estab-body').innerHTML = te.map(e=>`
    <tr class="border-b border-gray-50">
      <td class="py-1.5">${esc(e.nome || ('CNPJ '+e.cnpj))}</td>
      <td class="text-gray-500">${esc(e.municipio||'—')}</td>
      <td class="text-center">${e.produtos}</td>
      <td class="text-right font-medium">${Number(e.vendas).toLocaleString('pt-BR')}</td>
    </tr>`).join('') || '<tr><td colspan="4" class="text-center text-gray-400 py-4">Sem dados.</td></tr>';

  // Produtos com mais vendas
  const tp = r.data.top_produtos||[];
  document.getElementById('prod-body').innerHTML = tp.map(p=>`
    <tr class="border-b border-gray-50">
      <td class="py-1.5 truncate max-w-[220px]" title="${esc(p.descricao)}">${esc(p.descricao)}</td>
      <td class="text-center">${p.lojas}</td>
      <td class="text-right font-medium">${Number(p.vendas).toLocaleString('pt-BR')}</td>
    </tr>`).join('') || '<tr><td colspan="3" class="text-center text-gray-400 py-4">Sem dados.</td></tr>';
}

// Fluxo de vendas: filtro de período
let fluxoDias = 14;
const FLUXO_PERIODOS = [7, 14, 30, 60, 90];

function renderFluxoBotoes(){
  document.getElementById('fluxo-periodos').innerHTML = FLUXO_PERIODOS.map(d=>{
    const on = d===fluxoDias;
    return `<button type="button" onclick="mudarFluxo(${d})"
      class="px-2.5 py-1 rounded-full text-xs font-medium transition ${on?'bg-green-600 text-white':'bg-gray-100 text-gray-600 hover:bg-gray-200'}">${d}d</button>`;
  }).join('');
  document.getElementById('fluxo-label').textContent = `(últimos ${fluxoDias} dias)`;
}

function renderFluxo(fl){
  fl = fl||[];
  const totalFluxo = fl.reduce((s,f)=>s+Number(f.vendas||0),0);
  const maxFluxo = fl.reduce((m,f)=>Math.max(m,Number(f.vendas||0)),0) || 1;
  document.getElementById('fluxo-total').textContent = totalFluxo.toLocaleString('pt-BR') + ' vendas no período';
  document.getElementById('fluxo-chart').innerHTML = fl.length ? fl.map(f=>{
    const h = Math.max(4, Math.round(Number(f.vendas||0)/maxFluxo*100));
    const dia = String(f.dia||'').substring(5); // MM-DD
    return `<div class="flex-1 flex flex-col items-center justify-end h-full group" title="${esc(f.dia)}: ${f.vendas} vendas">
      <span class="text-[10px] text-gray-500 mb-1">${f.vendas}</span>
      <div class="w-full bg-gradient-to-t from-green-600 to-green-400 rounded-t" style="height:${h}%"></div>
      <span class="text-[9px] text-gray-400 mt-1">${esc(dia)}</span>
    </div>`;
  }).join('') : '<p class="text-sm text-gray-400 m-auto">Sem vendas registradas ainda.</p>';
}

async function mudarFluxo(dias){
  if(dias===fluxoDias) return;
  fluxoDias = dias;
  renderFluxoBotoes();
  document.getElementById('fluxo-chart').innerHTML = '<p class="text-sm text-gray-400 m-auto">Carregando…</p>';
  const r = await post('admin_fluxo',{dias});
  renderFluxo(r.ok ? (r.data.fluxo_vendas||[]) : []);
}

// Auto: se já estiver logado como admin, abre o dashboard
(async function(){
  const s = await post('sessao',{});
  if(s.ok && s.data.usuario && s.data.usuario.is_admin){ carregar(); }
  else { mostrarLogin(); }
})();
</script>
</body>
</html>
