<?php
/**
 * Lista: Atividades da Rede (Cemaden Educação).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Listas\Lista;

/**
 * Uma atividade por linha, com a jornada, o público e o local da instituição.
 */
final class Lista_Atividades_Rede extends Lista {

	/**
	 * Linhas, com cache por requisição.
	 *
	 * @var array|null
	 */
	private static ?array $cache = null;

	/** {@inheritDoc} */
	public function id(): string {
		return 'atividades_rede';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Atividades da Rede', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Publicadas e em rascunho. "Ano" é o da data de início informada; sem ela, o da publicação. UF e município vêm da instituição ligada.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'id'          => array(
				'rotulo'  => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'titulo'      => array(
				'rotulo' => __( 'Atividade', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'situacao'    => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'ano'         => array(
				'rotulo' => __( 'Ano', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'jornada'     => array(
				'rotulo' => __( 'Jornada', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'publico'     => array(
				'rotulo' => __( 'Público', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'instituicao' => array(
				'rotulo' => __( 'Instituição', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'uf'          => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'municipio'   => array(
				'rotulo'  => __( 'Município', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'imagem'      => array(
				'rotulo' => __( 'Imagem destacada', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'legada'      => array(
				'rotulo'  => __( 'Migrada do sistema antigo', 'cedu-wp-analytics' ),
				'tipo'    => 'bool',
				'visivel' => false,
			),
			'link'        => array(
				'rotulo'  => __( 'Link', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$linhas = $this->carregar();
		$opcoes = static function ( string $coluna ) use ( $linhas ): array {
			$valores = array_unique( array_filter( array_map( 'strval', array_column( $linhas, $coluna ) ) ) );
			sort( $valores );
			return array_combine( $valores, $valores ) ? array_combine( $valores, $valores ) : array();
		};
		return array(
			'situacao' => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'situacao' ),
			),
			'ano'      => array(
				'rotulo' => __( 'Ano', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'ano' ),
			),
			'jornada'  => array(
				'rotulo' => __( 'Jornada', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'jornada' ),
			),
			'publico'  => array(
				'rotulo' => __( 'Público', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'publico' ),
			),
			'uf'       => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'uf' ),
			),
			'imagem'   => array(
				'rotulo' => __( 'Imagem destacada', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
					'0' => __( 'Não', 'cedu-wp-analytics' ),
				),
			),
			'busca'    => array(
				'rotulo'  => __( 'Buscar atividade ou instituição', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'instituicao', 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'ano', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$posts = get_posts(
			array(
				'post_type'      => 'atividade_da_rede',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		$nomes = array(
			'publish' => __( 'Publicada', 'cedu-wp-analytics' ),
			'draft'   => __( 'Rascunho', 'cedu-wp-analytics' ),
			'pending' => __( 'Pendente', 'cedu-wp-analytics' ),
			'private' => __( 'Privada', 'cedu-wp-analytics' ),
		);
		$saida = array();
		foreach ( $posts as $p ) {
			$inicio  = (string) get_post_meta( $p->ID, 'start_date', true );
			$ano     = preg_match( '/^(19|20)\d\d/', $inicio ) && 0 !== strpos( $inicio, '0000' ) ? (int) substr( $inicio, 0, 4 ) : (int) mysql2date( 'Y', $p->post_date );
			$jornada = (int) get_post_meta( $p->ID, 'journeys', true );
			$inst_id = (int) get_post_meta( $p->ID, 'institution', true );
			$inst_id = $inst_id ? $inst_id : (int) get_post_meta( $p->ID, 'organizacao', true );
			$inst    = $inst_id ? Instituicoes::get( $inst_id ) : null;
			$saida[] = array(
				'id'          => $p->ID,
				'titulo'      => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
				'situacao'    => $nomes[ $p->post_status ] ?? $p->post_status,
				'ano'         => $ano,
				'jornada'     => $jornada > 0 ? html_entity_decode( get_the_title( $jornada ), ENT_QUOTES, 'UTF-8' ) : '',
				'publico'     => trim( (string) get_post_meta( $p->ID, 'audience', true ) ),
				'instituicao' => $inst ? $inst['nome'] : '',
				'uf'          => $inst ? (string) $inst['uf'] : '',
				'municipio'   => $inst ? (string) $inst['municipio'] : '',
				'imagem'      => has_post_thumbnail( $p ),
				'legada'      => '' !== (string) get_post_meta( $p->ID, 'table_name', true ),
				'link'        => \CeduWPA\Formato::link_post( $p->ID ),
			);
		}
		self::$cache = $saida;
		return $saida;
	}
}
