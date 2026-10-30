#!/bin/bash
# Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
# https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
# Publica a versão de teste (economizaalagoas-teste) na oficial (economizaalagoas).
# Uso: ./publicar.sh [nova_versao] [descrição]
#   sem argumentos → incrementa o último número (2.0.0 → 2.0.1)
# As páginas abertas detectam a versão nova pelo versao.json e recarregam sozinhas.
set -euo pipefail
TESTE=/www/wwwroot/alequizao.com/economizaalagoas-teste
OFICIAL=/www/wwwroot/alequizao.com/economizaalagoas
URL=https://alequizao.com/economizaalagoas/
BACKUPS=/root/backups

cd "$TESTE"
ATUAL=$(python3 -c "import json;print(json.load(open('versao.json'))['versao'])")
if [ -n "${1:-}" ]; then NOVA="$1"; else
  IFS=. read -r a b c <<< "$ATUAL"; NOVA="$a.$b.$((c+1))"
fi
DESC="${2:-Atualização $NOVA}"
echo "[ 5%] versão $ATUAL → $NOVA"

# 1) grava versão no teste (versao.json, sw.js, ?v= de admin/api.html)
python3 - "$NOVA" "$DESC" <<'PY'
import json,sys,datetime
v,d=sys.argv[1],sys.argv[2]
json.dump({"versao":v,"data":datetime.datetime.now().strftime('%Y-%m-%d %H:%M'),"descricao":d},open('versao.json','w'),ensure_ascii=False,indent=2)
open('versao.json','a').write('\n')
PY
sed -i -E "s/^const VERSION = '[^']*';/const VERSION = '$NOVA';/" sw.js
sed -i -E "s/(vendor\/tailwind\.css\?v=)[0-9.]+/\1$NOVA/" admin.php api.html
echo "[15%] arquivos de versão atualizados"

# 2) recompila o Tailwind se houver node (classes novas no HTML/JS)
if command -v npx >/dev/null 2>&1; then
  TMP=$(mktemp -d)
  cat > "$TMP/tailwind.config.js" <<CFG
module.exports = { content: ['$TESTE/index.php','$TESTE/admin.php','$TESTE/api.html','$TESTE/assets/app.js','$TESTE/paginas.php'], theme:{extend:{}}, plugins:[] }
CFG
  printf '@tailwind base;\n@tailwind components;\n@tailwind utilities;\n' > "$TMP/in.css"
  (cd "$TMP" && npx -y tailwindcss@3.4.17 -c tailwind.config.js -i in.css -o "$TESTE/vendor/tailwind.css" --minify >/dev/null 2>&1) && echo "[30%] Tailwind recompilado" || echo "[30%] AVISO: Tailwind não recompilado (mantido o anterior)"
  rm -rf "$TMP"
fi

# 3) backup da oficial
mkdir -p "$BACKUPS"
tar --exclude='*/cache_status/*' -czf "$BACKUPS/economizaalagoas-pre-$NOVA-$(date +%Y%m%d%H%M).tar.gz" -C "$(dirname "$OFICIAL")" "$(basename "$OFICIAL")"
echo "[45%] backup da oficial feito"

# 4) copia teste → oficial (preserva .env, cache_status e apk da oficial)
rsync -a --delete \
  --exclude '.env' --exclude 'cache_status/' --exclude 'apk/' --exclude '.git/' --exclude 'publicar.sh' \
  "$TESTE/" "$OFICIAL/"
cp "$TESTE/publicar.sh" "$OFICIAL/publicar.sh"
echo "[65%] arquivos copiados"

# 5) ajusta caminhos da oficial
sed -i "s#/economizaalagoas-teste/#/economizaalagoas/#g" "$OFICIAL/sw.js" "$OFICIAL/manifest.json"
grep -rl "economizaalagoas-teste" "$OFICIAL" --include=*.php --include=*.js --include=*.json --include=*.html --include=*.xml --include=*.txt 2>/dev/null | grep -v '/vendor/' | xargs -r sed -i "s#economizaalagoas-teste#economizaalagoas#g" || true
echo "[75%] caminhos ajustados"

# 6) permissões
chown -R www:www "$OFICIAL"
find "$OFICIAL" -type d -exec chmod 755 {} +
find "$OFICIAL" -type f -exec chmod 644 {} +
chmod 640 "$OFICIAL/.env"; chmod 775 "$OFICIAL/cache_status" 2>/dev/null || true
chmod 755 "$OFICIAL/publicar.sh" "$TESTE/publicar.sh"
echo "[85%] permissões ok"

# 7) limpa o cache do Cloudflare da pasta (se a skill cloudflare estiver disponível)
CF_SKILL=/root/.claude/skills/cloudflare-alequizao/SKILL.md
if [ -f "$CF_SKILL" ]; then
  CF_TOKEN=$(grep -oE 'cfat_[A-Za-z0-9_-]+' "$CF_SKILL" | head -1 || true)
  CF_ZONE=$(grep -E '^- [a-f0-9]{32} alequizao\.com$' "$CF_SKILL" | grep -oE '[a-f0-9]{32}' | head -1 || true)
  if [ -n "$CF_TOKEN" ] && [ -n "$CF_ZONE" ]; then
    curl -s -X POST "https://api.cloudflare.com/client/v4/zones/$CF_ZONE/purge_cache" -H "Authorization: Bearer $CF_TOKEN" -H "Content-Type: application/json" \
      --data "{\"prefixes\":[\"alequizao.com/economizaalagoas/\"]}" | grep -q '"success":true' && echo "[90%] cache do Cloudflare limpo" || echo "[90%] AVISO: purge do Cloudflare falhou"
  fi
fi

# 8) verificação
C1=$(curl -s -o /dev/null -w '%{http_code}' "$URL")
C2=$(curl -s "$URL/versao.json" | python3 -c "import json,sys;print(json.load(sys.stdin)['versao'])" 2>/dev/null || echo erro)
C3=$(curl -s -o /dev/null -w '%{http_code}' "${URL}assets/app.js?v=$NOVA")
echo "[100%] site $C1 | versao.json=$C2 | app.js $C3"
[ "$C1" = "200" ] && [ "$C2" = "$NOVA" ] || { echo "ERRO: verificação falhou"; exit 1; }
