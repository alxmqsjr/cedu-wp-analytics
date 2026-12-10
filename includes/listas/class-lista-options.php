<?php
/**
 * Lista: options do WordPress.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Banco;

/**
 * Options com tamanho e autoload. O conteúdo das options nunca é lido nem exportado.
 */
final class Lista_Options extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'options';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Options do WordPress', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Nome e tamanho de cada option (o conteúdo não é exibido). As carregadas em toda página (autoload) pesam no tempo de resposta.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'nome'      => array(
				'rotulo' => __( 'Option', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'kb'        => array(
				'rotulo' => __( 'Tamanho (KB)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'autoload'  => array(
				'rotulo' => __( 'Autoload', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'transient' => array(
				'rotulo' => __( 'Transient', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'valor_bd'  => array(
				'rotulo'  => __( 'Valor da coluna autoload', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$sim_nao = array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);
		return array(
			'busca'     => array(
				'rotulo'  => __( 'Buscar no nome', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'nome' ),
			),
			'autoload'  => array(
				'rotulo' => __( 'Autoload', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'transient' => array(
				'rotulo' => __( 'Transient', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'minimo'    => array(
				'rotulo' => __( 'Tamanho mínimo (KB)', 'cedu-wp-analytics' ),
				'tipo'   => 'minimo',
				'coluna' => 'kb',
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'kb', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return Banco::options();
	}
}
