<?php
/**
 * Listas dos dados do Google guardados por dia (páginas do GA4, consultas e páginas do Search Console).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fotos;

/**
 * Agrupa cedu_wpa_fotos por chave num período. As colunas somam os tipos correspondentes
 * (ex.: gsc_consulta = cliques, gsc_consulta_imp = impressões, gsc_consulta_pos = posição × impressões × 100).
 */
final class Lista_Google extends Lista_Sql {

	/**
	 * Id da lista.
	 *
	 * @var string
	 */
	private string $id;

	/**
	 * Prefixo dos tipos (ga4_pagina, gsc_consulta, gsc_pagina).
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Construtor.
	 *
	 * @param string $id   Id da lista (acessos_paginas, google_consultas ou google_paginas).
	 * @param string $base Tipo base.
	 */
	public function __construct( string $id, string $base ) {
		$this->id   = $id;
		$this->base = $base;
	}

	/**
	 * Se é do Search Console.
	 *
	 * @return bool
	 */
	private function gsc(): bool {
		return 0 === strpos( $this->base, 'gsc_' );
	}

	/** {@inheritDoc} */
	public function id(): string {
		return $this->id;
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		switch ( $this->base ) {
			case 'gsc_consulta':
				return __( 'Buscas no Google que mostraram o site', 'cedu-wp-analytics' );
			case 'gsc_pagina':
				return __( 'Páginas do site nos resultados do Google', 'cedu-wp-analytics' );
			default:
				return __( 'Páginas mais vistas (GA4)', 'cedu-wp-analytics' );
		}
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return $this->gsc()
			? __( 'Somatório do período escolhido (padrão: últimos 90 dias). Posição é a média ponderada pelas impressões. Por dia, o painel guarda as 300 chaves com mais impressões; o resto entra em "(outros)". O Google omite consultas raras.', 'cedu-wp-analytics' )
			: __( 'Visualizações somadas no período escolhido (padrão: últimos 90 dias). Por dia, o painel guarda as 300 páginas mais vistas; o resto entra em "(outros)". O GA4 só conta quem aceitou os cookies de estatística.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function tabela(): string {
		return Fotos::tabela();
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		$tipos = $this->gsc() ? array( $this->base, $this->base . '_imp', $this->base . '_pos' ) : array( $this->base );
		return array( 'tipo IN (' . implode( ',', array_fill( 0, count( $tipos ), '%s' ) ) . ')', $tipos );
	}

	/** {@inheritDoc} */
	protected function agrupamento(): string {
		return 'chave';
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		$b = esc_sql( $this->base );
		if ( ! $this->gsc() ) {
			return array(
				'chave'         => 'chave',
				'visualizacoes' => 'SUM(valor)',
				'dias'          => 'COUNT(DISTINCT dia)',
				'ultimo'        => 'MAX(dia)',
			);
		}
		return array(
			'chave'      => 'chave',
			'cliques'    => "SUM(IF(tipo = '{$b}', valor, 0))",
			'impressoes' => "SUM(IF(tipo = '{$b}_imp', valor, 0))",
			'ctr'        => "ROUND(100 * SUM(IF(tipo = '{$b}', valor, 0)) / NULLIF(SUM(IF(tipo = '{$b}_imp', valor, 0)), 0), 2)",
			'posicao'    => "ROUND(SUM(IF(tipo = '{$b}_pos', valor, 0)) / 100 / NULLIF(SUM(IF(tipo = '{$b}_imp', valor, 0)), 0), 1)",
			'ultimo'     => 'MAX(dia)',
		);
	}

	/** {@inheritDoc} */
	protected function campos_filtro(): array {
		return array(
			'dia'   => 'dia',
			'chave' => 'chave',
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$rotulo = 'gsc_consulta' === $this->base ? __( 'Consulta', 'cedu-wp-analytics' ) : __( 'Página', 'cedu-wp-analytics' );
		if ( ! $this->gsc() ) {
			return array(
				'chave'         => array(
					'rotulo' => $rotulo,
					'tipo'   => 'texto',
				),
				'visualizacoes' => array(
					'rotulo' => __( 'Visualizações', 'cedu-wp-analytics' ),
					'tipo'   => 'numero',
				),
				'dias'          => array(
					'rotulo' => __( 'Dias com visita', 'cedu-wp-analytics' ),
					'tipo'   => 'numero',
				),
				'ultimo'        => array(
					'rotulo' => __( 'Último dia', 'cedu-wp-analytics' ),
					'tipo'   => 'data',
				),
			);
		}
		return array(
			'chave'      => array(
				'rotulo' => $rotulo,
				'tipo'   => 'texto',
			),
			'cliques'    => array(
				'rotulo' => __( 'Cliques', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'impressoes' => array(
				'rotulo' => __( 'Impressões', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'ctr'        => array(
				'rotulo' => __( 'CTR (%)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'posicao'    => array(
				'rotulo' => __( 'Posição média', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'ultimo'     => array(
				'rotulo'  => __( 'Último dia', 'cedu-wp-analytics' ),
				'tipo'    => 'data',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'de'    => array(
				'rotulo' => __( 'De', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'dia',
			),
			'ate'   => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'dia',
			),
			'busca' => array(
				'rotulo'  => 'gsc_consulta' === $this->base ? __( 'Buscar consulta', 'cedu-wp-analytics' ) : __( 'Buscar endereço', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'chave' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( $this->gsc() ? 'impressoes' : 'visualizacoes', 'desc' );
	}
}
