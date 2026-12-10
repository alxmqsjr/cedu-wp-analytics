<?php
/**
 * Lista: termos das taxonomias públicas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Um termo por linha, com quantos conteúdos o usam.
 */
final class Lista_Termos extends Lista {

	/**
	 * Taxonomias públicas (taxonomia => nome).
	 *
	 * @return array<string,string>
	 */
	public static function taxonomias(): array {
		$saida = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			if ( 'post_format' !== $tax->name ) {
				$saida[ $tax->name ] = $tax->labels->name . ' (' . $tax->name . ')';
			}
		}
		asort( $saida );
		return $saida;
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'termos';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Termos das taxonomias', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Categorias, tags e taxonomias próprias. Termos sem uso são candidatos à limpeza (o painel não apaga nada).', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'taxonomia' => array(
				'rotulo' => __( 'Taxonomia', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'termo'     => array(
				'rotulo' => __( 'Termo', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'slug'      => array(
				'rotulo'  => __( 'Slug', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'usos'      => array(
				'rotulo' => __( 'Usos', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'sem_uso'   => array(
				'rotulo' => __( 'Sem uso', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'link'      => array(
				'rotulo'  => __( 'Link no painel', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$taxonomias = self::taxonomias();
		return array(
			'taxonomia' => array(
				'rotulo' => __( 'Taxonomia', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( $taxonomias, $taxonomias ),
			),
			'sem_uso'   => array(
				'rotulo' => __( 'Sem uso', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
					'0' => __( 'Não', 'cedu-wp-analytics' ),
				),
			),
			'busca'     => array(
				'rotulo'  => __( 'Buscar termo', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'termo', 'slug' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'usos', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$taxonomias = self::taxonomias();
		$termos     = get_terms(
			array(
				'taxonomy'   => array_keys( $taxonomias ),
				'hide_empty' => false,
			)
		);
		$saida      = array();
		foreach ( is_array( $termos ) ? $termos : array() as $t ) {
			$saida[] = array(
				'taxonomia' => $taxonomias[ $t->taxonomy ] ?? $t->taxonomy,
				'termo'     => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				'slug'      => $t->slug,
				'usos'      => (int) $t->count,
				'sem_uso'   => 0 === (int) $t->count,
				'link'      => (string) get_edit_term_link( $t, $t->taxonomy ),
			);
		}
		return $saida;
	}
}
