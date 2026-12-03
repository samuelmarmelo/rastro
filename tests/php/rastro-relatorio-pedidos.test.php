<?php
/**
 * Testes do relatório de pedidos detalhado do Rastro (relatorios/pedidos.php),
 * sem WordPress e sem WooCommerce: linha de um pedido (cliente, datas,
 * endereço com número e bairro, cupom, desconto, taxa negativa, itens,
 * quantidades, SKU, estoque, origem), CSV (colunas da planilha da loja,
 * vírgula decimal, data, proteção contra fórmula), Excel (moeda e data como
 * número), filtro de colunas, leitura do período e download com capacidade e
 * nonce.
 *
 * Uso: php tests/php/rastro-relatorio-pedidos.test.php (sai com 1 se algo falhar).
 * Dados de cliente são inventados.
 *
 * @package Rastro
 */

define( 'ABSPATH', __DIR__ . '/' );

/** Fuso do site nos testes. */
function wp_timezone() { // phpcs:ignore
	return new DateTimeZone( 'America/Sao_Paulo' );
}

$GLOBALS['rastro_teste_pedidos'] = array();

/** wc_get_orders() falso: status, `date_created` em timestamps, páginas. */
function wc_get_orders( $args ) { // phpcs:ignore
	$status = (array) ( $args['status'] ?? array() );
	$ini    = 0;
	$fim    = PHP_INT_MAX;
	if ( isset( $args['date_created'] ) && preg_match( '/^(\d+)\.\.\.(\d+)$/D', (string) $args['date_created'], $m ) ) {
		$ini = (int) $m[1];
		$fim = (int) $m[2];
	}
	$lista = array();
	foreach ( $GLOBALS['rastro_teste_pedidos'] as $p ) {
		$ts = $p->get_date_created()->getTimestamp();
		if ( in_array( $p->status, $status, true ) && $ts >= $ini && $ts <= $fim ) {
			$lista[] = $p;
		}
	}
	$limite = (int) ( $args['limit'] ?? 10 );
	$pagina = (int) ( $args['page'] ?? 1 );
	$fatia  = array_map( function ( $p ) { return $p->get_id(); }, array_slice( $lista, ( $pagina - 1 ) * $limite, $limite ) );
	return (object) array( 'orders' => $fatia, 'total' => count( $lista ), 'max_num_pages' => (int) ceil( count( $lista ) / max( 1, $limite ) ) );
}
function wc_get_order( $id ) { // phpcs:ignore
	foreach ( $GLOBALS['rastro_teste_pedidos'] as $p ) {
		if ( $p->get_id() === (int) $id ) {
			return $p;
		}
	}
	return false;
}
function WC() { return null; } // phpcs:ignore
function wc_get_order_status_name( $status ) { // phpcs:ignore
	$nomes = array( 'processing' => 'Processando', 'completed' => 'Concluído', 'separacao' => 'Em separação' );
	return $nomes[ $status ] ?? $status;
}

/** Produto falso. */
class Rastro_Teste_Produto { // phpcs:ignore
	public $sku;
	public $estoque;
	public function __construct( $sku, $estoque ) { $this->sku = $sku; $this->estoque = $estoque; }
	public function get_sku() { return $this->sku; }
	public function managing_stock() { return null !== $this->estoque; }
	public function get_stock_quantity() { return $this->estoque; }
}

/** Item de produto falso. */
class Rastro_Teste_Linha { // phpcs:ignore
	public $v;
	public function __construct( array $v ) { $this->v = $v; }
	public function get_name() { return $this->v['nome']; }
	public function get_quantity() { return $this->v['qtd']; }
	public function get_subtotal() { return $this->v['subtotal']; }
	public function get_product() { return isset( $this->v['sku'] ) ? new Rastro_Teste_Produto( $this->v['sku'], $this->v['estoque'] ?? null ) : false; }
}

/** Taxa falsa (`fee`). */
class Rastro_Teste_Taxa { // phpcs:ignore
	public $nome;
	public $total;
	public function __construct( $nome, $total ) { $this->nome = $nome; $this->total = $total; }
	public function get_name() { return $this->nome; }
	public function get_total() { return $this->total; }
}

/** Pedido falso com os campos do WooCommerce que o relatório lê. */
class Rastro_Teste_Pedido_Completo { // phpcs:ignore
	public static $proximo = 500;
	public $id;
	public $status = 'processing';
	public $campos = array();
	public $metas = array();
	public $itens = array();
	public $taxas = array();
	public $origem = array();
	public function __construct( array $v = array() ) {
		$this->id = ++self::$proximo;
		foreach ( $v as $k => $valor ) {
			$this->$k = $valor;
		}
	}
	// Métodos declarados (o relatório confere com method_exists, como no WC_Order real).
	public function get_billing_first_name() { return $this->campos['billing_first_name'] ?? ''; }
	public function get_billing_last_name() { return $this->campos['billing_last_name'] ?? ''; }
	public function get_billing_company() { return $this->campos['billing_company'] ?? ''; }
	public function get_billing_email() { return $this->campos['billing_email'] ?? ''; }
	public function get_billing_phone() { return $this->campos['billing_phone'] ?? ''; }
	public function get_billing_address_1() { return $this->campos['billing_address_1'] ?? ''; }
	public function get_billing_address_2() { return $this->campos['billing_address_2'] ?? ''; }
	public function get_billing_city() { return $this->campos['billing_city'] ?? ''; }
	public function get_billing_state() { return $this->campos['billing_state'] ?? ''; }
	public function get_billing_postcode() { return $this->campos['billing_postcode'] ?? ''; }
	public function get_shipping_first_name() { return $this->campos['shipping_first_name'] ?? ''; }
	public function get_shipping_last_name() { return $this->campos['shipping_last_name'] ?? ''; }
	public function get_shipping_address_1() { return $this->campos['shipping_address_1'] ?? ''; }
	public function get_shipping_address_2() { return $this->campos['shipping_address_2'] ?? ''; }
	public function get_shipping_city() { return $this->campos['shipping_city'] ?? ''; }
	public function get_shipping_state() { return $this->campos['shipping_state'] ?? ''; }
	public function get_shipping_postcode() { return $this->campos['shipping_postcode'] ?? ''; }
	public function get_shipping_method() { return $this->campos['shipping_method'] ?? ''; }
	public function get_payment_method_title() { return $this->campos['payment_method_title'] ?? ''; }
	public function get_discount_total() { return $this->campos['discount_total'] ?? ''; }
	public function get_shipping_total() { return $this->campos['shipping_total'] ?? ''; }
	public function get_total() { return $this->campos['total'] ?? ''; }
	public function get_total_tax() { return $this->campos['total_tax'] ?? ''; }
	public function get_total_refunded() { return $this->campos['total_refunded'] ?? ''; }
	public function get_customer_note() { return $this->campos['customer_note'] ?? ''; }
	public function get_id() { return $this->id; }
	public function get_type() { return 'shop_order'; }
	public function get_status() { return $this->status; }
	public function get_order_number() { return (string) $this->id; }
	public function get_meta( $chave, $unico = true ) { return $this->metas[ $chave ] ?? ''; }
	public function get_items( $tipo = 'line_item' ) { return 'line_item' === $tipo ? array_map( function ( $i ) { return new Rastro_Teste_Linha( $i ); }, $this->itens ) : array(); }
	public function get_fees() { return array_map( function ( $t ) { return new Rastro_Teste_Taxa( $t[0], $t[1] ); }, $this->taxas ); }
	public function get_coupon_codes() { return $this->campos['coupon_codes'] ?? array(); }
	public function get_date_created() { return $this->campos['date_created'] ?? null; }
	public function get_date_paid() { return $this->campos['date_paid'] ?? null; }
	public function get_date_completed() { return $this->campos['date_completed'] ?? null; }
}

require __DIR__ . '/stubs-rastro.php';

$rastro_dir = realpath( __DIR__ . '/../../rastro' );
define( 'RASTRO_VERSAO', '0.1.0' );
define( 'RASTRO_ARQUIVO', $rastro_dir . '/rastro.php' );
define( 'RASTRO_DIR', $rastro_dir . '/' );
define( 'RASTRO_URL', 'https://loja.exemplo.com.br/wp-content/plugins/rastro/' );

rastro_teste_reset( array( 'admin' => true ) );
foreach ( array( 'nucleo/config.php', 'nucleo/regras.php', 'nucleo/saida.php', 'admin/admin.php', 'relatorios/dados.php', 'relatorios/relatorios.php' ) as $arquivo ) {
	require $rastro_dir . '/' . $arquivo;
}

/** Origem da visita falsa (a leitura da T5 não é carregada aqui). */
function rastro_pedido_origem( $pedido, $modelo ) { // phpcs:ignore
	return array_merge( rastro_relatorio_origem_reserva(), $pedido->origem );
}

$falhas = 0;
$total  = 0;
function confere( $nome, $obtido, $esperado ) { // phpcs:ignore
	global $falhas, $total;
	++$total;
	if ( $obtido !== $esperado ) {
		++$falhas;
		fwrite( STDERR, "FALHOU: {$nome}\n  esperado: " . var_export( $esperado, true ) . "\n  obtido:   " . var_export( $obtido, true ) . "\n" );
	}
}
function parada( callable $fn ) { // phpcs:ignore
	ob_start();
	try {
		$fn();
	} catch ( Rastro_Teste_Parada $p ) {
		ob_end_clean();
		return $p;
	}
	ob_end_clean();
	return null;
}
function sp( string $quando ): DateTimeImmutable { // phpcs:ignore
	return new DateTimeImmutable( $quando, new DateTimeZone( 'America/Sao_Paulo' ) );
}

/* 1. Linha de um pedido ------------------------------------------------------------- */

$completo = new Rastro_Teste_Pedido_Completo(
	array(
		'status' => 'separacao',
		'campos' => array(
			'billing_first_name'   => 'Fulana',
			'billing_last_name'    => 'de Teste',
			'billing_email'        => 'fulana@exemplo.com',
			'billing_phone'        => '(21) 90000-0000',
			'billing_address_1'    => 'Rua da Cobrança',
			'billing_city'         => 'Niterói',
			'billing_state'        => 'RJ',
			'shipping_address_1'   => 'Avenida Exemplo',
			'shipping_address_2'   => 'Casa',
			'shipping_city'        => 'João Pessoa',
			'shipping_state'       => 'PB',
			'shipping_postcode'    => '58000-000',
			'shipping_method'      => 'PAC (Entrega em 11 dias úteis)',
			'payment_method_title' => 'Cartão de Crédito - via Pagar.me',
			'coupon_codes'         => array( 'bemvindo5' ),
			'discount_total'       => '11.55',
			'shipping_total'       => '48.97',
			'total'                => '248.42',
			'total_tax'            => '0',
			'total_refunded'       => 0,
			'customer_note'        => 'Entregar à tarde',
			'date_created'         => sp( '2025-01-31 23:55:58' ),
			'date_paid'            => sp( '2025-01-31 23:56:05' ),
		),
		'metas'  => array(
			'_shipping_number'       => '275',
			'_shipping_neighborhood' => 'Centro',
			'_billing_cpf'           => '000.000.000-00',
		),
		'itens'  => array(
			array( 'nome' => 'Comedouro 14 Anéis', 'qtd' => 1, 'subtotal' => '200.00', 'sku' => 'COM14' ),
			array( 'nome' => 'Anel Azul', 'qtd' => 2, 'subtotal' => '0', 'sku' => 'ANEL-AZ', 'estoque' => 743 ),
			array( 'nome' => 'Tigela | 500ml', 'qtd' => 1, 'subtotal' => '31.00', 'sku' => 'TIG500', 'estoque' => 43 ),
		),
		'taxas'  => array( array( 'Desconto Black Week (20%)', '-20.00' ) ),
		'origem' => array( 'fonte' => 'Instagram', 'utm_source' => 'instagram', 'utm_campaign' => 'bw' ),
	)
);
$linha = rastro_relatorio_pedido_linha( $completo, 'ultima' );

confere( 'linha: número', $linha['numero'], (string) $completo->id );
confere( 'linha: status pelo nome da loja (status próprio)', $linha['status'], 'Em separação' );
confere( 'linha: cliente da cobrança', $linha['cliente'], 'Fulana de Teste' );
confere( 'linha: datas em timestamp', array( $linha['data_pedido'], $linha['data_pagamento'], $linha['data_conclusao'] ), array( sp( '2025-01-31 23:55:58' )->getTimestamp(), sp( '2025-01-31 23:56:05' )->getTimestamp(), null ) );
confere( 'linha: endereço de entrega com número e complemento', $linha['endereco'], 'Avenida Exemplo, 275, Casa' );
confere( 'linha: bairro, cidade, estado e CEP da entrega', array( $linha['bairro'], $linha['cidade'], $linha['estado'], $linha['cep'] ), array( 'Centro', 'João Pessoa', 'PB', '58000-000' ) );
confere( 'linha: envio e pagamento', array( $linha['envio_metodo'], $linha['pagamento'] ), array( 'PAC (Entrega em 11 dias úteis)', 'Cartão de Crédito - via Pagar.me' ) );
confere( 'linha: cupom e desconto em centavos', array( $linha['cupons'], $linha['desconto'] ), array( 'bemvindo5', 1155 ) );
confere( 'linha: itens comprados (subtotal), envio e total', array( $linha['itens_valor'], $linha['envio_valor'], $linha['total'] ), array( 23100, 4897, 24842 ) );
confere( 'linha: taxa negativa (desconto no carrinho)', array( $linha['taxas_nomes'], $linha['taxas_valor'] ), array( 'Desconto Black Week (20%)', -2000 ) );
confere( 'linha: nomes alinhados, barra do nome trocada', $linha['itens'], 'Comedouro 14 Anéis | Anel Azul | Tigela / 500ml' );
confere( 'linha: quantidades e total de itens', array( $linha['quantidades'], $linha['itens_qtd'] ), array( '1 | 2 | 1', 4 ) );
confere( 'linha: SKU', $linha['skus'], 'COM14 | ANEL-AZ | TIG500' );
confere( 'linha: estoque só de produto com estoque controlado', $linha['estoque'], ' | 743 | 43' );
confere( 'linha: contato, documento e observação', array( $linha['email'], $linha['telefone'], $linha['documento'], $linha['observacao'] ), array( 'fulana@exemplo.com', '(21) 90000-0000', '000.000.000-00', 'Entregar à tarde' ) );
confere( 'linha: origem da visita', array( $linha['origem_fonte'], $linha['origem_utm_source'], $linha['origem_utm_campaign'], $linha['origem_utm_medium'] ), array( 'Instagram', 'instagram', 'bw', '' ) );

$so_cobranca = new Rastro_Teste_Pedido_Completo(
	array(
		'campos' => array(
			'billing_company'   => 'Pet Shop Exemplo',
			'billing_address_1' => 'Rua Um',
			'billing_city'      => 'Curitiba',
			'billing_state'     => 'PR',
			'total'             => '10',
			'date_created'      => sp( '2025-01-10 10:00:00' ),
		),
		'metas'  => array( '_billing_number' => '12', '_billing_cnpj' => '00.000.000/0001-00' ),
		'itens'  => array( array( 'nome' => 'Avulso', 'qtd' => 1, 'subtotal' => '10' ) ),
	)
);
$linha2 = rastro_relatorio_pedido_linha( $so_cobranca, 'primeira' );
confere( 'sem entrega: endereço de cobrança', array( $linha2['endereco'], $linha2['cidade'] ), array( 'Rua Um, 12', 'Curitiba' ) );
confere( 'sem nome: empresa', $linha2['cliente'], 'Pet Shop Exemplo' );
confere( 'sem CPF: CNPJ', $linha2['documento'], '00.000.000/0001-00' );
confere( 'produto apagado: sem SKU e sem estoque', array( $linha2['skus'], $linha2['estoque'] ), array( '', '' ) );
confere( 'sem cupom, sem taxa', array( $linha2['cupons'], $linha2['desconto'], $linha2['taxas_nomes'], $linha2['taxas_valor'] ), array( '', 0, '', 0 ) );
confere( 'sem pagamento: data vazia', $linha2['data_pagamento'], null );

class WC_Order_Refund extends Rastro_Teste_Pedido_Completo { // phpcs:ignore
	public function get_type() { return 'shop_order_refund'; }
}
confere( 'reembolso não é linha', rastro_relatorio_pedido_linha( new WC_Order_Refund(), 'primeira' ), null );
confere( 'não objeto não é linha', rastro_relatorio_pedido_linha( 'x', 'primeira' ), null );

/* 2. Colunas ------------------------------------------------------------------------- */

$colunas       = rastro_relatorio_pedidos_colunas();
$planilha_loja = array( 'Nº pedido', 'Status', 'Nome cliente', 'Data do pedido', 'Data de pagamento', 'Endereço', 'Cidade', 'Estado', 'Método de envio', 'Método de pagamento', 'Nome cupom', 'Valor de desconto', 'Valor itens comprados', 'Valor de envio', 'Valor total pago', 'Nome do item', 'Quantidade', 'Quantidade em estoque (hoje)' );
confere( 'colunas: as 18 da planilha da loja, na ordem', array_slice( array_column( array_values( $colunas ), 'rotulo' ), 0, 18 ), $planilha_loja );
confere( 'colunas: origem da visita no fim', array_slice( array_keys( $colunas ), -7 ), array( 'origem_fonte', 'origem_entrada', 'origem_utm_source', 'origem_utm_medium', 'origem_utm_campaign', 'origem_utm_content', 'origem_utm_term' ) );

$sem_documento = static function ( $c ) {
	unset( $c['documento'] );
	$c['invento']       = array( 'rotulo' => 'X', 'tipo' => 'texto', 'largura' => 5 );
	$c['total']['tipo'] = 'texto';
	return $c;
};
add_filter( 'rastro_relatorio_pedidos_colunas', $sem_documento );
$filtradas = rastro_relatorio_pedidos_colunas();
confere( 'filtro: tira coluna, ignora coluna inventada', array( isset( $filtradas['documento'] ), isset( $filtradas['invento'] ) ), array( false, false ) );
confere( 'filtro: tipo não muda', $filtradas['total']['tipo'], 'moeda' );
remove_all_filters( 'rastro_relatorio_pedidos_colunas' );
add_filter( 'rastro_relatorio_pedidos_colunas', static function () { return 'quebrado'; } );
confere( 'filtro quebrado: volta ao padrão', array_keys( rastro_relatorio_pedidos_colunas() ), array_keys( $colunas ) );
remove_all_filters( 'rastro_relatorio_pedidos_colunas' );

/* 3. CSV e Excel --------------------------------------------------------------------- */

$csv = rastro_relatorio_pedidos_csv_linhas( array( $linha ) );
$pos = array_flip( array_keys( $colunas ) );
confere( 'csv: cabeçalho e uma linha por pedido', array( count( $csv ), $csv[0][0], count( $csv[1] ) ), array( 2, 'Nº pedido', count( $colunas ) ) );
confere( 'csv: data no fuso do site, até o minuto', array( $csv[1][ $pos['data_pedido'] ], $csv[1][ $pos['data_conclusao'] ] ), array( '2025-01-31 23:55', '' ) );
confere( 'csv: moeda com vírgula, taxa negativa com sinal', array( $csv[1][ $pos['desconto'] ], $csv[1][ $pos['total'] ], $csv[1][ $pos['taxas_valor'] ] ), array( '11,55', '248,42', '-20,00' ) );
confere( 'csv: inteiro', $csv[1][ $pos['itens_qtd'] ], '4' );

$perigo             = $linha;
$perigo['cliente']  = '=HYPERLINK("http://x")';
$perigo['telefone'] = '+5521900000000';
$csv_perigo         = rastro_relatorio_pedidos_csv_linhas( array( $perigo ) );
confere( 'csv: fórmula vira texto', array( $csv_perigo[1][ $pos['cliente'] ], $csv_perigo[1][ $pos['telefone'] ] ), array( "'=HYPERLINK(\"http://x\")", "'+5521900000000" ) );

$xlsx = rastro_relatorio_pedidos_xlsx_linhas( array( $linha ) );
confere( 'xlsx: cabeçalho em negrito', $xlsx[0][0], array( 'valor' => 'Nº pedido', 'negrito' => true ) );
confere( 'xlsx: moeda em reais como número', $xlsx[1][ $pos['desconto'] ], array( 'valor' => 11.55, 'tipo' => 'moeda' ) );
confere( 'xlsx: data no número de série do Excel (2025-01-31 23:55)', $xlsx[1][ $pos['data_pedido'] ], array( 'valor' => round( 45688 + ( 23 * 60 + 55 ) / 1440, 8 ), 'tipo' => 'data' ) );
confere( 'xlsx: sem data, célula vazia', $xlsx[1][ $pos['data_conclusao'] ], array( 'valor' => '' ) );
confere( 'xlsx: célula de data no XML', rastro_xlsx_celula( $xlsx[1][ $pos['data_pedido'] ], 'D2' ), '<c r="D2" s="6"><v>45688.99652778</v></c>' );
confere( 'xlsx: estilo de data no pacote', false !== strpos( rastro_xlsx_estilos(), 'numFmtId="165" formatCode="yyyy\\-mm\\-dd\\ hh:mm"' ), true );
confere( 'xlsx: horário de verão antigo respeitado (2018-12-01 10:00 era -02)', rastro_relatorio_pedidos_data_excel( sp( '2018-12-01 10:00:00' )->getTimestamp() ), round( 43435 + 600 / 1440, 8 ) );

/* 4. Período, arquivos e download ---------------------------------------------------- */

$fora             = new Rastro_Teste_Pedido_Completo( array( 'campos' => array( 'total' => '5', 'date_created' => sp( '2025-02-01 00:00:01' ) ) ) );
$cancelado        = new Rastro_Teste_Pedido_Completo( array( 'status' => 'cancelled', 'campos' => array( 'total' => '5', 'date_created' => sp( '2025-01-15 12:00:00' ) ) ) );
$completo->status = 'processing';
$GLOBALS['rastro_teste_pedidos'] = array( $so_cobranca, $completo, $fora, $cancelado );

$filtros_ok = array( 'periodo' => 'personalizado', 'de' => '2025-01-01', 'ate' => '2025-01-31', 'modelo' => 'primeira' );
$detalhe    = rastro_relatorio_pedidos_detalhe( array( 'inicio' => '2025-01-01', 'fim' => '2025-01-31', 'modelo' => 'primeira' ) );
confere( 'período: só pedidos do período e dos status contados', array_column( $detalhe['linhas'], 'numero' ), array( (string) $so_cobranca->id, (string) $completo->id ) );
confere( 'período: argumentos inválidos', rastro_relatorio_pedidos_detalhe( array( 'inicio' => 'x' ) )['erro'], 'argumentos' );

$arquivo_csv = rastro_relatorio_pedidos_preparar( $filtros_ok, 'csv' );
confere( 'csv: nome do arquivo', $arquivo_csv['nome'], 'pedidos-2025-01-01-a-2025-01-31-primeira.csv' );
confere( 'csv: BOM, cabeçalho com ; e 3 linhas', array( substr( $arquivo_csv['bytes'], 0, 3 ), false !== strpos( $arquivo_csv['bytes'], '"Nº pedido";Status;"Nome cliente";' ), count( str_getcsv( substr( $arquivo_csv['bytes'], 3 ), "\n", '"', '' ) ) ), array( "\xEF\xBB\xBF", true, 3 ) );
$arquivo_xlsx = rastro_relatorio_pedidos_preparar( array_merge( $filtros_ok, array( 'de' => '2025-01-31' ) ), 'xlsx', 1735700000 );
confere( 'xlsx: nome de um dia e pacote ZIP', array( $arquivo_xlsx['nome'], substr( $arquivo_xlsx['bytes'], 0, 2 ) ), array( 'pedidos-2025-01-31-primeira.xlsx', 'PK' ) );
confere( 'filtro inválido: null', rastro_relatorio_pedidos_preparar( array( 'periodo' => 'semana' ), 'csv' ), null );

$cap_loja = array( 'manage_woocommerce' => true );
rastro_teste_reset( array( 'admin' => true, 'capacidades' => array(), 'get' => $filtros_ok ) );
confere( 'download: sem capacidade, 403', parada( 'rastro_relatorio_pedidos_csv' )->status, 403 );
rastro_teste_reset( array( 'admin' => true, 'capacidades' => $cap_loja, 'nonce_ok' => false, 'get' => $filtros_ok ) );
$p = parada( 'rastro_relatorio_pedidos_xlsx' );
confere( 'download: nonce da ação', array( $p->getMessage(), $p->dado, $p->status ), array( 'nonce', 'rastro_relatorio_pedidos_xlsx', 403 ) );
rastro_teste_reset( array( 'admin' => true, 'capacidades' => $cap_loja, 'get' => array_merge( $filtros_ok, array( 'periodo' => 'semana' ) ) ) );
confere( 'download: filtro inválido, 400', parada( 'rastro_relatorio_pedidos_csv' )->status, 400 );
confere( 'download: admin-post e AJAX registrados, sem visitante', array( has_action( 'admin_post_rastro_relatorio_pedidos_csv', 'rastro_relatorio_pedidos_csv' ), has_action( 'wp_ajax_rastro_relatorio_pedidos_xlsx', 'rastro_relatorio_pedidos_xlsx' ), has_action( 'admin_post_nopriv_rastro_relatorio_pedidos_csv' ), has_action( 'wp_ajax_nopriv_rastro_relatorio_pedidos_xlsx' ) ), array( 10, 10, false, false ) );
$url = rastro_relatorio_pedidos_url( rastro_relatorios_filtros( $filtros_ok ), 'xlsx' );
confere( 'download: endereço com nonce e período', 1 === preg_match( '#admin-post\.php\?action=rastro_relatorio_pedidos_xlsx&_wpnonce=nonce-[a-f0-9]{10}&dimensao=fonte&periodo=personalizado&modelo=primeira&de=2025-01-01&ate=2025-01-31$#D', $url ), true );

echo "{$total} conferências do relatório de pedidos do Rastro, {$falhas} falha(s).\n";
exit( $falhas > 0 ? 1 : 0 );
