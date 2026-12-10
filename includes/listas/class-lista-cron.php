<?php
/**
 * Lista: eventos do WP-Cron.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Cron;

/**
 * Fila do WP-Cron.
 */
final class Lista_Cron extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'cron';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Eventos do WP-Cron', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( '"Sem função" quer dizer que nenhum código registrou o gancho nesta requisição. Pode ser resto de plugin removido, mas alguns plugins só registram a função durante a execução do cron.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'gancho'      => array(
				'rotulo' => __( 'Gancho', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'proxima'     => array(
				'rotulo' => __( 'Próxima execução', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'recorrencia' => array(
				'rotulo' => __( 'Recorrência', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'intervalo_h' => array(
				'rotulo'  => __( 'Intervalo (horas)', 'cedu-wp-analytics' ),
				'tipo'    => 'decimal',
				'visivel' => false,
			),
			'atrasado'    => array(
				'rotulo' => __( 'Atrasado', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'atraso_min'  => array(
				'rotulo' => __( 'Atraso (min)', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'tem_funcao'  => array(
				'rotulo' => __( 'Tem função', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'argumentos'  => array(
				'rotulo'  => __( 'Argumentos', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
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
			'busca'      => array(
				'rotulo'  => __( 'Buscar gancho', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'gancho' ),
			),
			'atrasado'   => array(
				'rotulo' => __( 'Atrasado', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'tem_funcao' => array(
				'rotulo' => __( 'Tem função', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'proxima', 'asc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return Cron::eventos();
	}
}
