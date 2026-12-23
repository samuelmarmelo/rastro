#!/usr/bin/env bash
# Atualização real num WordPress (.github/workflows/atualizacao.yml).
set -euo pipefail
cd "$WP"
plugin=wp-content/plugins/rastro

# Os runners dividem o IP, e a leitura anônima da API tem 60 pedidos por hora.
# Só no teste, só para a API: o pedido leva o token do job.
echo 'leitura anônima da API neste runner:'
curl -sI "https://api.github.com/repos/$REPO/releases/latest" | grep -iE '^(HTTP|x-ratelimit-remaining)' || true
mkdir -p wp-content/mu-plugins
cat > wp-content/mu-plugins/token-do-teste.php <<'PHP'
<?php
add_filter( 'http_request_args', static function ( $args, $url ) {
	if ( 0 === strpos( $url, 'https://api.github.com/' ) ) {
		$args['headers']['Authorization'] = 'Bearer ' . getenv( 'GITHUB_TOKEN' );
	}
	return $args;
}, 10, 2 );
// Falha de conexão do runner aparece no log com o motivo.
add_action( 'http_api_debug', static function ( $resposta, $contexto, $classe, $args, $url ) {
	if ( is_wp_error( $resposta ) ) {
		fwrite( STDERR, 'conexão falhou: ' . wp_parse_url( $url, PHP_URL_HOST ) . ': ' . $resposta->get_error_message() . "\n" );
	}
}, 10, 5 );
PHP

# O código deste commit, só que dizendo ser a 0.0.1, e sem leitura em cache.
antiga() {
  mkdir -p "$plugin" && cp -r "$GITHUB_WORKSPACE/rastro/." "$plugin/"
  sed -i -E "s/(\* Version: +)\S+/\10.0.1/; s/(RASTRO_VERSAO', ')[^']+/\10.0.1/" "$plugin/rastro.php"
  wp plugin activate rastro --quiet
  wp transient delete update_plugins --network --quiet || true
  wp transient delete rastro_atualizador_release --network --quiet || true
  # O runner às vezes perde a conexão com a API: até 3 leituras, e a falha fica no log.
  for _ in 1 2 3; do
    wp eval 'exit( empty( rastro_atualizador_release( true )["ok"] ) ? 1 : 0 );' && break
    sleep 5
  done
}
versao() { tr -d '\r' < "$plugin/rastro.php" | sed -nE 's/^ \* Version: +(\S+)$/\1/p'; }
confere() { [ "$2" = "$3" ] || { echo "FALHOU: $1 (esperado '$3', veio '$2')"; exit 1; }; echo "ok: $1"; }

if [ "$GITHUB_EVENT_NAME" = release ]; then
  diff -r /tmp/fonte/rastro /tmp/original/rastro
  echo 'ok: pacote público igual ao código da tag'
fi

antiga
wp eval 'echo "leitura da versão: ", wp_json_encode( array_intersect_key( rastro_atualizador_release(), array( "ok" => 1, "erro" => 1, "versao" => 1, "data" => 1 ) ) ), "\n";'
confere 'a versão nova é oferecida' "$(wp plugin list --name=rastro --field=update_version)" "$VERSAO"

# Oferta já guardada e plugin desativado: nada instala sem conferência.
wp plugin list --name=rastro --field=update_version > /dev/null
wp plugin deactivate rastro --quiet
wp plugin update rastro || true
confere 'plugin desativado: nada instalado' "$(versao)" 0.0.1

antiga
wp plugin list --name=rastro --field=update_version > /dev/null
sed -i -E "s/'[0-9a-f]{64}'/'$(openssl rand -hex 32)'/" "$plugin/atualizacao/chaves.php"
wp plugin update rastro > /tmp/recusa.txt 2>&1 || true
cat /tmp/recusa.txt
grep -q 'assinatura do pacote não confere' /tmp/recusa.txt || { echo 'FALHOU: recusa sem o motivo'; exit 1; }
confere 'chave que não assinou: nada instalado' "$(versao)" 0.0.1

antiga
wp plugin update rastro
confere 'atualização pelo botão' "$(versao)" "$VERSAO"
diff -r /tmp/original/rastro "$plugin"
echo 'ok: arquivos iguais aos da versão publicada'
confere 'continua ativo' "$(wp plugin list --name=rastro --field=status)" active

antiga
wp eval-file "$GITHUB_WORKSPACE/tests/e2e/atualizacao-automatica.php" recente
confere 'automática: publicada há menos de 48 h espera' "$(versao)" 0.0.1
confere 'automática: e continua oferecida' "$(wp plugin list --name=rastro --field=update_version)" "$VERSAO"
wp eval-file "$GITHUB_WORKSPACE/tests/e2e/atualizacao-automatica.php" antiga
confere 'automática: publicada há mais de 48 h instala' "$(versao)" "$VERSAO"
confere 'continua ativo depois da automática' "$(wp plugin list --name=rastro --field=status)" active
if [ -d /tmp/anterior ]; then
  antiga
  cp -r /tmp/anterior/rastro/. "$plugin/"
  echo "versão anterior de verdade: $(versao)"
  if grep -qx "v$VERSAO" "$GITHUB_WORKSPACE/tests/e2e/troca-de-chave.txt"; then
    # Troca de chave: a anterior não conhece a chave nova e precisa recusar.
    anterior_versao=$(versao)
    wp plugin update rastro || true
    confere 'troca de chave: a versão anterior recusa a nova e fica intacta' "$(versao)" "$anterior_versao"
  else
    wp plugin update rastro
    confere 'a versão anterior publicada atualiza para a nova' "$(versao)" "$VERSAO"
  fi
fi

if grep 'plugins/rastro' wp-content/debug.log 2>/dev/null; then echo 'FALHOU: erro do plugin no debug.log'; exit 1; fi
echo 'ok: debug.log sem erro do plugin'
