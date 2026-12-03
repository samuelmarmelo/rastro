<?php
/**
 * Rastro: relatório de pedidos detalhado, uma linha por pedido (2026-12-03).
 *
 * Pedido original: a loja quer baixar os pedidos do período no mesmo nível de
 * detalhe da planilha que já usava ("Relatorio Pedidos jan.25"): número,
 * status, cliente, datas, endereço, envio, pagamento, cupom, desconto, itens,
 * frete, total, itens comprados, quantidades e estoque. Este arquivo monta essa
 * lista em CSV e em Excel (.xlsx), com as mesmas regras de download do
 * relatório por dimensão (capacidade `manage_woocommerce`, nonce por ação,
 * mesmos filtros de período, status e atribuição).
 *
 * Diferença do relatório por dimensão: este traz dado de cliente (nome,
 * e-mail, telefone, documento, endereço). Por isso nada dele vai para cache,
 * para o navegador por AJAX ou para log; só sai no arquivo baixado por quem
 * gerencia a loja. O filtro `rastro_relatorio_pedidos_colunas` tira colunas
 * (por exemplo, o documento) sem mexer no código.
 *
 * Itens do pedido: uma célula por campo, com os itens na ordem do pedido
 * separados por " | " (nome, quantidade, SKU e estoque ficam alinhados pela
 * posição). A vírgula da planilha antiga quebrava o alinhamento quando o nome
 * do produto tinha vírgula.
 *
 * @package Rastro
 */

defined( 'ABSPATH' ) || exit;

/** Ação do CSV dos pedidos (AJAX e admin-post) e do nonce dele. */
const RASTRO_RELATORIO_ACAO_PEDIDOS_CSV = 'rastro_relatorio_pedidos_csv';

/** Ação do Excel dos pedidos (AJAX e admin-post) e do nonce dele. */
const RASTRO_RELATORIO_ACAO_PEDIDOS_XLSX = 'rastro_relatorio_pedidos_xlsx';

/** Separador dos itens dentro de uma célula. */
const RASTRO_RELATORIO_PEDIDOS_SEPARADOR = ' | ';

/* Colunas ------------------------------------------------------------------------ */

/**
 * Colunas do relatório de pedidos, na ordem da planilha. As 18 primeiras
 * seguem a planilha que a loja usava; depois vêm os campos extras do pedido e
 * a origem da visita (Rastro).
 *
 * @return array<string,array{rotulo:string,tipo:string,largura:int}> chave => coluna.
 */
function rastro_relatorio_pedidos_colunas(): array {
	$colunas = array(
		'numero'         => array( __( 'Nº pedido', 'rastro' ), 'texto', 11 ),
		'status'         => array( __( 'Status', 'rastro' ), 'texto', 16 ),
		'cliente'        => array( __( 'Nome cliente', 'rastro' ), 'texto', 26 ),
		'data_pedido'    => array( __( 'Data do pedido', 'rastro' ), 'data', 17 ),
		'data_pagamento' => array( __( 'Data de pagamento', 'rastro' ), 'data', 17 ),
		'endereco'       => array( __( 'Endereço', 'rastro' ), 'texto', 34 ),
		'cidade'         => array( __( 'Cidade', 'rastro' ), 'texto', 18 ),
		'estado'         => array( __( 'Estado', 'rastro' ), 'texto', 8 ),
		'envio_metodo'   => array( __( 'Método de envio', 'rastro' ), 'texto', 30 ),
		'pagamento'      => array( __( 'Método de pagamento', 'rastro' ), 'texto', 30 ),
		'cupons'         => array( __( 'Nome cupom', 'rastro' ), 'texto', 14 ),
		'desconto'       => array( __( 'Valor de desconto', 'rastro' ), 'moeda', 14 ),
		'itens_valor'    => array( __( 'Valor itens comprados', 'rastro' ), 'moeda', 14 ),
		'envio_valor'    => array( __( 'Valor de envio', 'rastro' ), 'moeda', 14 ),
		'total'          => array( __( 'Valor total pago', 'rastro' ), 'moeda', 14 ),
		'itens'          => array( __( 'Nome do item', 'rastro' ), 'texto', 60 ),
		'quantidades'    => array( __( 'Quantidade', 'rastro' ), 'texto', 14 ),
		'estoque'        => array( __( 'Quantidade em estoque (hoje)', 'rastro' ), 'texto', 16 ),
		'itens_qtd'      => array( __( 'Total de itens', 'rastro' ), 'inteiro', 10 ),
		'skus'           => array( __( 'SKU', 'rastro' ), 'texto', 20 ),
		'taxas_nomes'    => array( __( 'Taxas e descontos no carrinho', 'rastro' ), 'texto', 28 ),
		'taxas_valor'    => array( __( 'Valor das taxas e descontos no carrinho', 'rastro' ), 'moeda', 14 ),
		'imposto'        => array( __( 'Imposto', 'rastro' ), 'moeda', 12 ),
		'reembolsado'    => array( __( 'Valor reembolsado', 'rastro' ), 'moeda', 14 ),
		'data_conclusao' => array( __( 'Data de conclusão', 'rastro' ), 'data', 17 ),
		'email'          => array( __( 'E-mail', 'rastro' ), 'texto', 28 ),
		'telefone'       => array( __( 'Telefone', 'rastro' ), 'texto', 16 ),
		'documento'      => array( __( 'CPF/CNPJ', 'rastro' ), 'texto', 18 ),
		'bairro'         => array( __( 'Bairro', 'rastro' ), 'texto', 18 ),
		'cep'            => array( __( 'CEP', 'rastro' ), 'texto', 11 ),
		'observacao'     => array( __( 'Observação do cliente', 'rastro' ), 'texto', 30 ),
	);
	foreach ( rastro_relatorio_dimensoes() as $chave => $rotulo ) {
		$colunas[ 'origem_' . $chave ] = array( $rotulo, 'texto', 'entrada' === $chave ? 34 : 18 );
	}

	$saida = array();
	foreach ( $colunas as $chave => $coluna ) {
		$saida[ $chave ] = array(
			'rotulo'  => $coluna[0],
			'tipo'    => $coluna[1],
			'largura' => $coluna[2],
		);
	}

	/**
	 * Filtra as colunas do relatório de pedidos (tirar, reordenar, trocar o
	 * rótulo ou a largura). Só chaves desta lista valem: coluna nova não tem
	 * de onde vir o valor, e o tipo não muda.
	 *
	 * @param array $saida chave => array( rotulo, tipo, largura ).
	 */
	$filtradas = apply_filters( 'rastro_relatorio_pedidos_colunas', $saida );
	if ( ! is_array( $filtradas ) ) {
		return $saida;
	}
	$validas = array();
	foreach ( $filtradas as $chave => $coluna ) {
		if ( is_string( $chave ) && isset( $saida[ $chave ] ) && is_array( $coluna ) ) {
			$validas[ $chave ] = array_merge( $saida[ $chave ], array_intersect_key( $coluna, array( 'rotulo' => 1, 'largura' => 1 ) ) );
		}
	}

	return array() === $validas ? $saida : $validas;
}

/* Leitura de um pedido ----------------------------------------------------------- */

/**
 * Chama um método do pedido (ou item) se existir; senão devolve o padrão.
 *
 * @param mixed  $objeto Objeto do WooCommerce.
 * @param string $metodo Método.
 * @param mixed  $padrao Valor sem o método.
 * @param array  $args   Argumentos.
 * @return mixed
 */
function rastro_relatorio_pedidos_ler( $objeto, string $metodo, $padrao = '', array $args = array() ) {
	if ( ! is_object( $objeto ) || ! method_exists( $objeto, $metodo ) ) {
		return $padrao;
	}
	try {
		return $objeto->$metodo( ...$args );
	} catch ( \Throwable $erro ) {
		do_action( 'rastro_falha', 'relatorios-pedidos', $erro );
		return $padrao;
	}
}

/**
 * Texto limpo de uma célula: sem caracteres de controle, até 1000
 * caracteres.
 *
 * @param mixed $valor Valor.
 * @return string
 */
function rastro_relatorio_pedidos_texto( $valor ): string {
	if ( ! is_scalar( $valor ) ) {
		return '';
	}
	$texto = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) $valor ) );

	return function_exists( 'mb_substr' ) ? mb_substr( $texto, 0, 1000 ) : substr( $texto, 0, 1000 );
}

/**
 * Data do WooCommerce em timestamp (null sem data).
 *
 * @param mixed $data WC_DateTime ou null.
 * @return int|null
 */
function rastro_relatorio_pedidos_timestamp( $data ): ?int {
	return $data instanceof \DateTimeInterface ? $data->getTimestamp() : null;
}

/**
 * Metadado do pedido (o primeiro que tiver valor).
 *
 * @param object   $pedido WC_Order.
 * @param string[] $chaves Chaves, em ordem de preferência.
 * @return string
 */
function rastro_relatorio_pedidos_meta( $pedido, array $chaves ): string {
	foreach ( $chaves as $chave ) {
		$valor = rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_meta', '', array( $chave, true ) ) );
		if ( '' !== $valor ) {
			return $valor;
		}
	}

	return '';
}

/**
 * Endereço de entrega do pedido (ou o de cobrança, sem entrega): rua, número
 * e complemento numa célula; bairro, cidade, estado e CEP separados. Número
 * e bairro vêm dos campos brasileiros comuns (`_shipping_number`,
 * `_shipping_neighborhood` e os de cobrança), quando a loja os tem.
 *
 * @param object $pedido WC_Order.
 * @return array{endereco:string,bairro:string,cidade:string,estado:string,cep:string}
 */
function rastro_relatorio_pedidos_endereco( $pedido ): array {
	$tipo = '' !== rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_shipping_address_1' ) ) ? 'shipping' : 'billing';
	$ler  = static function ( string $campo ) use ( $pedido, $tipo ) {
		return rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_' . $tipo . '_' . $campo ) );
	};

	$partes = array_filter(
		array( $ler( 'address_1' ), rastro_relatorio_pedidos_meta( $pedido, array( '_' . $tipo . '_number' ) ), $ler( 'address_2' ) ),
		static function ( $parte ) {
			return '' !== $parte;
		}
	);

	return array(
		'endereco' => implode( ', ', $partes ),
		'bairro'   => rastro_relatorio_pedidos_meta( $pedido, array( '_' . $tipo . '_neighborhood' ) ),
		'cidade'   => $ler( 'city' ),
		'estado'   => $ler( 'state' ),
		'cep'      => $ler( 'postcode' ),
	);
}

/**
 * Nome do cliente: cobrança; sem ele, entrega; sem os dois, empresa.
 *
 * @param object $pedido WC_Order.
 * @return string
 */
function rastro_relatorio_pedidos_cliente( $pedido ): string {
	foreach ( array( 'billing', 'shipping' ) as $tipo ) {
		$nome = trim( rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_' . $tipo . '_first_name' ) ) . ' ' . rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_' . $tipo . '_last_name' ) ) );
		if ( '' !== $nome ) {
			return $nome;
		}
	}

	return rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_billing_company' ) );
}

/**
 * Itens do pedido (linhas de produto): nomes, quantidades, SKUs e estoque de
 * hoje, alinhados pela posição; soma das quantidades e dos subtotais.
 *
 * @param object $pedido WC_Order.
 * @return array{itens:string,quantidades:string,skus:string,estoque:string,itens_qtd:int,itens_valor:int}
 */
function rastro_relatorio_pedidos_itens( $pedido ): array {
	$nomes  = array();
	$qtds   = array();
	$skus   = array();
	$estoq  = array();
	$soma_q = 0;
	$valor  = 0;
	foreach ( (array) rastro_relatorio_pedidos_ler( $pedido, 'get_items', array(), array( 'line_item' ) ) as $item ) {
		if ( ! is_object( $item ) ) {
			continue;
		}
		$quantidade = (int) rastro_relatorio_pedidos_ler( $item, 'get_quantity', 0 );
		$produto    = rastro_relatorio_pedidos_ler( $item, 'get_product', null );
		$gerencia   = is_object( $produto ) && (bool) rastro_relatorio_pedidos_ler( $produto, 'managing_stock', false );
		$em_estoque = $gerencia ? rastro_relatorio_pedidos_ler( $produto, 'get_stock_quantity', null ) : null;

		$nomes[] = str_replace( trim( RASTRO_RELATORIO_PEDIDOS_SEPARADOR ), '/', rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $item, 'get_name' ) ) );
		$qtds[]  = (string) $quantidade;
		$skus[]  = is_object( $produto ) ? rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $produto, 'get_sku' ) ) : '';
		$estoq[] = is_numeric( $em_estoque ) ? (string) (int) $em_estoque : '';
		$soma_q += $quantidade;
		$valor  += rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $item, 'get_subtotal', 0 ) );
	}
	$juntar = static function ( array $lista ): string {
		// Lista toda vazia (nenhum SKU, nenhum estoque controlado) vira célula vazia.
		return '' === implode( '', $lista ) ? '' : implode( RASTRO_RELATORIO_PEDIDOS_SEPARADOR, $lista );
	};

	return array(
		'itens'       => $juntar( $nomes ),
		'quantidades' => $juntar( $qtds ),
		'skus'        => $juntar( $skus ),
		'estoque'     => $juntar( $estoq ),
		'itens_qtd'   => $soma_q,
		'itens_valor' => $valor,
	);
}

/**
 * Taxas do pedido (`fee`): nomes e soma em centavos. Desconto lançado como
 * taxa negativa (desconto progressivo, desconto do Pix) entra negativo.
 *
 * @param object $pedido WC_Order.
 * @return array{nomes:string,valor:int}
 */
function rastro_relatorio_pedidos_taxas( $pedido ): array {
	$nomes = array();
	$valor = 0;
	foreach ( (array) rastro_relatorio_pedidos_ler( $pedido, 'get_fees', array() ) as $taxa ) {
		if ( ! is_object( $taxa ) ) {
			continue;
		}
		$nome = str_replace( trim( RASTRO_RELATORIO_PEDIDOS_SEPARADOR ), '/', rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $taxa, 'get_name' ) ) );
		if ( '' !== $nome ) {
			$nomes[] = $nome;
		}
		$valor += rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $taxa, 'get_total', 0 ) );
	}

	return array(
		'nomes' => implode( RASTRO_RELATORIO_PEDIDOS_SEPARADOR, $nomes ),
		'valor' => $valor,
	);
}

/**
 * Linha de um pedido: chave da coluna => valor (centavos para moeda,
 * timestamp ou null para data, inteiro, texto). null para o que não é pedido.
 *
 * @param object $pedido WC_Order.
 * @param string $modelo primeira ou ultima (origem da visita).
 * @return array<string,mixed>|null
 */
function rastro_relatorio_pedido_linha( $pedido, string $modelo ): ?array {
	if ( ! is_object( $pedido ) || is_a( $pedido, 'WC_Order_Refund' ) ) {
		return null;
	}
	if ( method_exists( $pedido, 'get_type' ) && 'shop_order' !== $pedido->get_type() ) {
		return null;
	}

	$status = (string) rastro_relatorio_pedidos_ler( $pedido, 'get_status' );
	$numero = rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_order_number', '' ) );
	$cupons = rastro_relatorio_pedidos_ler( $pedido, 'get_coupon_codes', array() );
	$taxas  = rastro_relatorio_pedidos_taxas( $pedido );

	$linha = array_merge(
		array(
			'numero'         => '' !== $numero ? $numero : (string) (int) rastro_relatorio_pedidos_ler( $pedido, 'get_id', 0 ),
			'status'         => rastro_relatorio_pedidos_texto( function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $status ) : $status ),
			'cliente'        => rastro_relatorio_pedidos_cliente( $pedido ),
			'data_pedido'    => rastro_relatorio_pedidos_timestamp( rastro_relatorio_pedidos_ler( $pedido, 'get_date_created', null ) ),
			'data_pagamento' => rastro_relatorio_pedidos_timestamp( rastro_relatorio_pedidos_ler( $pedido, 'get_date_paid', null ) ),
			'envio_metodo'   => rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_shipping_method' ) ),
			'pagamento'      => rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_payment_method_title' ) ),
			'cupons'         => is_array( $cupons ) ? implode( ', ', array_map( 'rastro_relatorio_pedidos_texto', $cupons ) ) : '',
			'desconto'       => rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $pedido, 'get_discount_total', 0 ) ),
			'envio_valor'    => rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $pedido, 'get_shipping_total', 0 ) ),
			'total'          => rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $pedido, 'get_total', 0 ) ),
			'taxas_nomes'    => $taxas['nomes'],
			'taxas_valor'    => $taxas['valor'],
			'imposto'        => rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $pedido, 'get_total_tax', 0 ) ),
			'reembolsado'    => rastro_relatorio_centavos( rastro_relatorio_pedidos_ler( $pedido, 'get_total_refunded', 0 ) ),
			'data_conclusao' => rastro_relatorio_pedidos_timestamp( rastro_relatorio_pedidos_ler( $pedido, 'get_date_completed', null ) ),
			'email'          => rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_billing_email' ) ),
			'telefone'       => rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_billing_phone' ) ),
			'documento'      => rastro_relatorio_pedidos_meta( $pedido, array( '_billing_cpf', '_billing_cnpj' ) ),
			'observacao'     => rastro_relatorio_pedidos_texto( rastro_relatorio_pedidos_ler( $pedido, 'get_customer_note' ) ),
		),
		rastro_relatorio_pedidos_itens( $pedido ),
		rastro_relatorio_pedidos_endereco( $pedido )
	);
	foreach ( rastro_relatorio_origem( $pedido, $modelo ) as $chave => $valor ) {
		$linha[ 'origem_' . $chave ] = $valor;
	}

	return $linha;
}

/* Leitura do período ------------------------------------------------------------- */

/**
 * Linhas dos pedidos do período (status e datas da aba Relatórios), lidas em
 * páginas de 200 como o relatório por dimensão. Sem cache: tem dado de
 * cliente.
 *
 * @param array $args inicio, fim (AAAA-MM-DD), modelo, status (opcional).
 * @return array{linhas:array,truncado:bool,erro:string}
 */
function rastro_relatorio_pedidos_detalhe( array $args ): array {
	$validos = rastro_relatorio_args( array_merge( $args, array( 'dimensao' => 'fonte' ) ) );
	if ( null === $validos ) {
		return array( 'linhas' => array(), 'truncado' => false, 'erro' => 'argumentos' );
	}
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array( 'linhas' => array(), 'truncado' => false, 'erro' => 'woocommerce' );
	}

	// Mesmo limite de páginas do relatório por dimensão.
	$max_paginas = max( 1, (int) apply_filters( 'rastro_relatorio_max_paginas', RASTRO_RELATORIO_MAX_PAGINAS ) );
	$linhas      = array();
	$truncado    = false;
	$pagina      = 1;
	do {
		$resultado = wc_get_orders( rastro_relatorio_consulta( $validos, $pagina ) );
		$ids       = is_object( $resultado ) && isset( $resultado->orders ) && is_array( $resultado->orders ) ? $resultado->orders : array();
		$paginas   = is_object( $resultado ) && isset( $resultado->max_num_pages ) ? (int) $resultado->max_num_pages : 0;

		foreach ( rastro_relatorio_carregar_pedidos( $ids ) as $pedido ) {
			$linha = rastro_relatorio_pedido_linha( $pedido, $validos['modelo'] );
			if ( null !== $linha ) {
				$linhas[] = $linha;
			}
		}
		// Os pedidos da página saem da memória (a linha guarda só os textos e números).
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}

		if ( $pagina >= $max_paginas && $pagina < $paginas ) {
			$truncado = true;
			break;
		}
		++$pagina;
	} while ( array() !== $ids && $pagina <= $paginas );

	return array( 'linhas' => $linhas, 'truncado' => $truncado, 'erro' => '' );
}

/* Formatos ----------------------------------------------------------------------- */

/**
 * Data no fuso do site, "AAAA-MM-DD HH:MM" ('' sem data).
 *
 * @param int|null $timestamp Timestamp.
 * @return string
 */
function rastro_relatorio_pedidos_data_texto( $timestamp ): string {
	if ( ! is_int( $timestamp ) ) {
		return '';
	}
	$utc = \DateTimeImmutable::createFromFormat( 'U', (string) $timestamp );

	return $utc instanceof \DateTimeImmutable ? $utc->setTimezone( rastro_relatorio_fuso() )->format( 'Y-m-d H:i' ) : '';
}

/**
 * Data no número de série do Excel (dias desde 1899-12-30, hora como
 * fração), no fuso do site, arredondada ao minuto. null sem data.
 *
 * @param int|null $timestamp Timestamp.
 * @return float|null
 */
function rastro_relatorio_pedidos_data_excel( $timestamp ): ?float {
	if ( ! is_int( $timestamp ) ) {
		return null;
	}
	$utc = \DateTimeImmutable::createFromFormat( 'U', (string) $timestamp );
	if ( ! $utc instanceof \DateTimeImmutable ) {
		return null;
	}
	$minutos = intdiv( $timestamp + rastro_relatorio_fuso()->getOffset( $utc ), 60 );

	return round( $minutos / 1440 + 25569, 8 );
}

/**
 * Linhas do CSV dos pedidos: cabeçalho e uma linha por pedido.
 *
 * @param array $linhas Linhas de rastro_relatorio_pedido_linha().
 * @return array<int,string[]>
 */
function rastro_relatorio_pedidos_csv_linhas( array $linhas ): array {
	$colunas   = rastro_relatorio_pedidos_colunas();
	$cabecalho = array();
	foreach ( $colunas as $coluna ) {
		$cabecalho[] = rastro_relatorio_csv_celula( $coluna['rotulo'] );
	}
	$saida = array( $cabecalho );
	foreach ( $linhas as $linha ) {
		$celulas = array();
		foreach ( $colunas as $chave => $coluna ) {
			$valor = $linha[ $chave ] ?? '';
			switch ( $coluna['tipo'] ) {
				case 'moeda':
					$celulas[] = rastro_relatorio_csv_moeda( (int) $valor );
					break;
				case 'inteiro':
					$celulas[] = (string) (int) $valor;
					break;
				case 'data':
					$celulas[] = rastro_relatorio_pedidos_data_texto( $valor );
					break;
				default:
					$celulas[] = rastro_relatorio_csv_celula( $valor );
			}
		}
		$saida[] = $celulas;
	}

	return $saida;
}

/**
 * Linhas da planilha dos pedidos: valores como números (moeda em reais),
 * datas como data do Excel, cabeçalho em negrito.
 *
 * @param array $linhas Linhas de rastro_relatorio_pedido_linha().
 * @return array<int,array>
 */
function rastro_relatorio_pedidos_xlsx_linhas( array $linhas ): array {
	$colunas   = rastro_relatorio_pedidos_colunas();
	$cabecalho = array();
	foreach ( $colunas as $coluna ) {
		$cabecalho[] = array( 'valor' => (string) $coluna['rotulo'], 'negrito' => true );
	}
	$saida = array( $cabecalho );
	foreach ( $linhas as $linha ) {
		$celulas = array();
		foreach ( $colunas as $chave => $coluna ) {
			$valor = $linha[ $chave ] ?? '';
			switch ( $coluna['tipo'] ) {
				case 'moeda':
					$celulas[] = array( 'valor' => (int) $valor / 100, 'tipo' => 'moeda' );
					break;
				case 'inteiro':
					$celulas[] = array( 'valor' => (int) $valor, 'tipo' => 'inteiro' );
					break;
				case 'data':
					$serie     = rastro_relatorio_pedidos_data_excel( $valor );
					$celulas[] = null === $serie ? array( 'valor' => '' ) : array( 'valor' => $serie, 'tipo' => 'data' );
					break;
				default:
					$celulas[] = array( 'valor' => is_scalar( $valor ) ? (string) $valor : '' );
			}
		}
		$saida[] = $celulas;
	}

	return $saida;
}

/**
 * Nome do arquivo: pedidos-<período>-<modelo>.<extensão> (só caracteres
 * seguros: tudo vem de lista fechada ou de data validada).
 *
 * @param array  $filtros  Saída de rastro_relatorios_filtros().
 * @param string $extensao csv ou xlsx.
 * @return string
 */
function rastro_relatorio_pedidos_nome( array $filtros, string $extensao ): string {
	$periodo = $filtros['inicio'] === $filtros['fim'] ? $filtros['inicio'] : $filtros['inicio'] . '-a-' . $filtros['fim'];

	return 'pedidos-' . $periodo . '-' . $filtros['modelo'] . '.' . ( 'xlsx' === $extensao ? 'xlsx' : 'csv' );
}

/**
 * Prepara o arquivo de uma requisição já autorizada.
 *
 * @param array  $fonte    Entrada ($_GET, já sem barras).
 * @param string $extensao csv ou xlsx.
 * @param int    $quando   Data dos arquivos dentro do pacote .xlsx (testes).
 * @return array{nome:string,bytes:string}|null null para filtro inválido.
 */
function rastro_relatorio_pedidos_preparar( array $fonte, string $extensao, int $quando = 0 ): ?array {
	$filtros = rastro_relatorios_filtros( $fonte );
	if ( null === $filtros ) {
		return null;
	}
	$detalhe = rastro_relatorio_pedidos_detalhe( rastro_relatorios_args_dados( $filtros ) );

	if ( 'xlsx' === $extensao ) {
		$larguras = array();
		foreach ( rastro_relatorio_pedidos_colunas() as $coluna ) {
			$larguras[] = $coluna['largura'];
		}
		$bytes = rastro_xlsx( rastro_relatorio_pedidos_xlsx_linhas( $detalhe['linhas'] ), __( 'Pedidos', 'rastro' ), $larguras, $quando );
	} else {
		$bytes = rastro_relatorio_csv_texto( rastro_relatorio_pedidos_csv_linhas( $detalhe['linhas'] ) );
	}

	return array(
		'nome'  => rastro_relatorio_pedidos_nome( $filtros, $extensao ),
		'bytes' => $bytes,
	);
}

/* Downloads ---------------------------------------------------------------------- */

/**
 * Download dos pedidos (CSV ou Excel): capacidade, nonce da ação e filtros.
 *
 * @param string $extensao csv ou xlsx.
 * @return void
 */
function rastro_relatorio_pedidos_baixar( string $extensao ): void {
	$acao = 'xlsx' === $extensao ? RASTRO_RELATORIO_ACAO_PEDIDOS_XLSX : RASTRO_RELATORIO_ACAO_PEDIDOS_CSV;
	if ( ! current_user_can( RASTRO_RELATORIO_CAPACIDADE ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'rastro' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( $acao );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce conferido acima.
	$entrada = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada filtro passa por lista fechada ou pela validação de data.
	$arquivo = rastro_relatorio_pedidos_preparar( is_array( $entrada ) ? $entrada : array(), $extensao );
	if ( null === $arquivo ) {
		wp_die( esc_html__( 'Filtro inválido. O período personalizado vai até 366 dias, com datas válidas.', 'rastro' ), '', array( 'response' => 400 ) );
	}

	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}
	if ( function_exists( 'nocache_headers' ) ) {
		nocache_headers();
	}
	header( 'Content-Type: ' . ( 'xlsx' === $extensao ? RASTRO_XLSX_MIME : 'text/csv; charset=utf-8' ) );
	header( 'Content-Disposition: attachment; filename="' . $arquivo['nome'] . '"' );
	header( 'Content-Length: ' . strlen( $arquivo['bytes'] ) );
	header( 'X-Content-Type-Options: nosniff' );
	echo $arquivo['bytes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- arquivo baixado: células tratadas em rastro_relatorio_csv_celula() e rastro_xlsx_xml().
	exit;
}

/** Download do CSV dos pedidos (AJAX e admin-post `rastro_relatorio_pedidos_csv`). */
function rastro_relatorio_pedidos_csv(): void {
	rastro_relatorio_pedidos_baixar( 'csv' );
}
add_action( 'wp_ajax_' . RASTRO_RELATORIO_ACAO_PEDIDOS_CSV, 'rastro_relatorio_pedidos_csv' );
add_action( 'admin_post_' . RASTRO_RELATORIO_ACAO_PEDIDOS_CSV, 'rastro_relatorio_pedidos_csv' );

/** Download do Excel dos pedidos (AJAX e admin-post `rastro_relatorio_pedidos_xlsx`). */
function rastro_relatorio_pedidos_xlsx(): void {
	rastro_relatorio_pedidos_baixar( 'xlsx' );
}
add_action( 'wp_ajax_' . RASTRO_RELATORIO_ACAO_PEDIDOS_XLSX, 'rastro_relatorio_pedidos_xlsx' );
add_action( 'admin_post_' . RASTRO_RELATORIO_ACAO_PEDIDOS_XLSX, 'rastro_relatorio_pedidos_xlsx' );

/**
 * Endereço de um download dos pedidos para os filtros dados (com nonce).
 *
 * @param array  $filtros  Saída de rastro_relatorios_filtros().
 * @param string $extensao csv ou xlsx.
 * @return string
 */
function rastro_relatorio_pedidos_url( array $filtros, string $extensao ): string {
	$acao = 'xlsx' === $extensao ? RASTRO_RELATORIO_ACAO_PEDIDOS_XLSX : RASTRO_RELATORIO_ACAO_PEDIDOS_CSV;

	return add_query_arg( rastro_relatorio_baixar_parametros( $filtros, $acao ), admin_url( 'admin-post.php' ) );
}
