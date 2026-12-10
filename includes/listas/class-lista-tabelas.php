<?php
/**
 * Lista: tabelas do banco.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Banco;

/**
 * Tabelas do banco com tamanho e origem provável.
 */
final class Lista_Tabelas extends Lista {

	/**
	 * Origens presentes, para o filtro.
	 *
	 * @var array|null
	 */
	private ?array $origens = null;

	/** {@inheritDoc} */
	public function id(): string {
		return 'tabelas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Tabelas do banco', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Tamanho de cada tabela e o plugin que provavelmente a criou (pelo prefixo do nome). O número de linhas é uma estimativa do próprio banco.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'tabela'     => array(
				'rotulo' => __( 'Tabela', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'origem'     => array(
				'rotulo' => __( 'Origem provável', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'linhas'     => array(
				'rotulo' => __( 'Linhas (aprox.)', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'total_mb'   => array(
				'rotulo' => __( 'Total (MB)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'dados_mb'   => array(
				'rotulo' => __( 'Dados (MB)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'indices_mb' => array(
				'rotulo' => __( 'Índices (MB)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'livre_mb'   => array(
				'rotulo'  => __( 'Espaço livre (MB)', 'cedu-wp-analytics' ),
				'tipo'    => 'decimal',
				'visivel' => false,
			),
			'motor'      => array(
				'rotulo' => __( 'Motor', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'colacao'    => array(
				'rotulo' => __( 'Colação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'atualizada' => array(
				'rotulo'  => __( 'Última alteração', 'cedu-wp-analytics' ),
				'tipo'    => 'data',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		if ( null === $this->origens ) {
			$this->origens = array_unique( array_column( $this->linhas(), 'origem' ) );
			sort( $this->origens );
		}
		return array(
			'busca'  => array(
				'rotulo'  => __( 'Buscar', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'tabela', 'origem' ),
			),
			'origem' => array(
				'rotulo' => __( 'Origem', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( $this->origens, $this->origens ),
			),
			'minimo' => array(
				'rotulo' => __( 'Tamanho mínimo (MB)', 'cedu-wp-analytics' ),
				'tipo'   => 'minimo',
				'coluna' => 'total_mb',
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'total_mb', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return Banco::tabelas();
	}
}
