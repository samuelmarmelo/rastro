<?php
/**
 * Chaves públicas que assinam as versões publicadas do Rastro (Ed25519, 32
 * bytes em hex minúsculo). Só versão assinada por uma destas chaves é
 * instalada pelo atualizador (atualizacao/atualizador.php).
 *
 * Troca de chave (docs/RELEASE.md, seção 3): uma versão assinada pela chave
 * antiga traz a nova nesta lista; a seguinte já sai assinada pela nova e
 * tira a antiga. Sem filtro de propósito: nenhum código de fora acrescenta
 * chave.
 *
 * @package Rastro
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'rastro_atualizador_chaves' ) ) {

	/**
	 * Chaves públicas confiáveis.
	 *
	 * @return string[] Hex minúsculo, 64 caracteres cada.
	 */
	function rastro_atualizador_chaves(): array {
		return array(
			// Chave 3, criada em 2026-12-23 no PC que publica agora.
			'13a48d94a33b2a90040cb5e228b712df0d87cc768fd7bf5a1acb6ace60b0891e',
			// Chave 2, criada em 2026-12-04, guardada noutro PC. A chave 1
			// (2026-11-16) saiu da lista e não volta.
			'b0d79930661b464f4c0629a7220d4b49509112ac67cca2c73fd5b8450cc41dd9',
		);
	}
}
