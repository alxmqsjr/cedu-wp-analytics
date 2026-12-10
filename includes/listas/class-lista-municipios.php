<?php
/**
 * Lista: municípios alcançados pelas campanhas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;

/**
 * Uma linha por município (código IBGE), com campanhas, edições e instituições.
 */
final class Lista_Municipios extends Lista_Indice {

	/** {@inheritDoc} */
	public function id(): string {
		return 'municipios';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Municípios alcançados', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Municípios com pelo menos uma campanha cujo local foi reconhecido. Filtre por edição para ver o alcance de cada ano.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		return array( 'tipo_registro = %s AND municipio_ibge IS NOT NULL', array( 'campanha' ) );
	}

	/** {@inheritDoc} */
	protected function agrupamento(): string {
		return 'municipio_ibge';
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		return array(
			'uf'             => 'MAX(uf)',
			'municipio'      => 'MAX(municipio)',
			'regiao'         => 'MAX(regiao)',
			'campanhas'      => 'COUNT(*)',
			'edicoes'        => 'COUNT(DISTINCT edicao)',
			'instituicoes'   => 'COUNT(DISTINCT instituicao_id)',
			'primeira'       => 'MIN(edicao)',
			'ultima'         => 'MAX(edicao)',
			'municipio_ibge' => 'municipio_ibge',
		);
	}

	/** {@inheritDoc} */
	protected function campos_filtro(): array {
		return array(
			'edicao'    => 'edicao',
			'uf'        => 'uf',
			'regiao'    => 'regiao',
			'municipio' => 'municipio',
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$numero = static function ( string $rotulo ): array {
			return array(
				'rotulo' => $rotulo,
				'tipo'   => 'numero',
			);
		};
		$texto  = static function ( string $rotulo, bool $visivel = true ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => 'texto',
				'visivel' => $visivel,
			);
		};
		return array(
			'uf'             => $texto( __( 'UF', 'cedu-wp-analytics' ) ),
			'municipio'      => $texto( __( 'Município', 'cedu-wp-analytics' ) ),
			'regiao'         => $texto( __( 'Região', 'cedu-wp-analytics' ) ),
			'campanhas'      => $numero( __( 'Campanhas', 'cedu-wp-analytics' ) ),
			'edicoes'        => $numero( __( 'Edições', 'cedu-wp-analytics' ) ),
			'instituicoes'   => $numero( __( 'Instituições identificadas', 'cedu-wp-analytics' ) ),
			'primeira'       => $texto( __( 'Primeira edição', 'cedu-wp-analytics' ) ),
			'ultima'         => $texto( __( 'Última edição', 'cedu-wp-analytics' ) ),
			'municipio_ibge' => array(
				'rotulo'  => __( 'Código IBGE', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'edicao' => array(
				'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_reverse( $this->distintos( 'edicao' ), true ),
			),
			'regiao' => array(
				'rotulo' => __( 'Região', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $this->distintos( 'regiao' ),
			),
			'uf'     => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_intersect_key( Municipios::NOMES_UF, $this->distintos( 'uf' ) ),
			),
			'busca'  => array(
				'rotulo'  => __( 'Buscar município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'campanhas', 'desc' );
	}
}
