<?php
/**
 * Lista: temas instalados.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Temas, com o ativo, o pai e as atualizações.
 */
final class Lista_Temas extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'temas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Temas', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'nome'        => array(
				'rotulo' => __( 'Tema', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'pasta'       => array(
				'rotulo' => __( 'Pasta', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'papel'       => array(
				'rotulo' => __( 'Uso', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'versao'      => array(
				'rotulo' => __( 'Versão', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'nova_versao' => array(
				'rotulo' => __( 'Atualização disponível', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'autor'       => array(
				'rotulo' => __( 'Autor', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
		);
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$atual        = get_stylesheet();
		$pai          = get_template();
		$atualizacoes = get_site_transient( 'update_themes' );
		$respostas    = is_object( $atualizacoes ) && isset( $atualizacoes->response ) ? (array) $atualizacoes->response : array();
		$saida        = array();

		foreach ( wp_get_themes() as $pasta => $tema ) {
			if ( $pasta === $atual ) {
				$papel = __( 'Ativo', 'cedu-wp-analytics' );
			} elseif ( $pasta === $pai ) {
				$papel = __( 'Tema pai do ativo', 'cedu-wp-analytics' );
			} else {
				$papel = __( 'Inativo', 'cedu-wp-analytics' );
			}

			$saida[] = array(
				'nome'        => wp_strip_all_tags( (string) $tema->get( 'Name' ) ),
				'pasta'       => (string) $pasta,
				'papel'       => $papel,
				'versao'      => (string) $tema->get( 'Version' ),
				'nova_versao' => (string) ( $respostas[ $pasta ]['new_version'] ?? '' ),
				'autor'       => wp_strip_all_tags( (string) $tema->get( 'Author' ) ),
			);
		}
		return $saida;
	}
}
