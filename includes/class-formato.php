<?php
/**
 * Formatação de valores para a tela.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Funções de formatação.
 */
final class Formato {

	/**
	 * Número com separadores brasileiros.
	 *
	 * @param float|int $numero  Número.
	 * @param int       $decimais Casas decimais.
	 * @return string
	 */
	public static function numero( $numero, int $decimais = 0 ): string {
		return number_format_i18n( (float) $numero, $decimais );
	}

	/**
	 * Tamanho em bytes, legível (KB, MB, GB).
	 *
	 * @param float|int $bytes Bytes.
	 * @return string
	 */
	public static function bytes( $bytes ): string {
		$texto = size_format( (float) $bytes, (float) $bytes >= MB_IN_BYTES ? 1 : 0 );
		return $texto ? $texto : '0 B';
	}

	/**
	 * Data e hora local a partir de um timestamp.
	 *
	 * @param int $timestamp Timestamp Unix.
	 * @return string AAAA-MM-DD HH:MM:SS (ordenável e reconhecido pelas planilhas).
	 */
	public static function data( int $timestamp ): string {
		return wp_date( 'Y-m-d H:i:s', $timestamp );
	}

	/**
	 * Link de um post para as tabelas: a página pública (single) quando o post está publicado
	 * e o tipo tem página própria; senão, a edição no painel.
	 *
	 * @param int $id Id do post.
	 * @return string
	 */
	public static function link_post( int $id ): string {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		if ( 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
			return (string) get_permalink( $post );
		}
		return (string) get_edit_post_link( $post, 'raw' );
	}

	/**
	 * Converte "128M", "1G" etc. em bytes.
	 *
	 * @param string $valor Valor de configuração do PHP.
	 * @return int
	 */
	public static function ini_bytes( string $valor ): int {
		return (int) wp_convert_hr_to_bytes( $valor );
	}
}
