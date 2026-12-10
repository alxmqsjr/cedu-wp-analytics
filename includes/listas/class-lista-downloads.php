<?php
/**
 * Lista: registro de downloads (sem IP nem user-agent).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Downloads;

/**
 * Um download por linha. O IP e o user-agent nunca são selecionados: só a classificação "robô".
 */
final class Lista_Downloads extends Lista_Sql {

	/** {@inheritDoc} */
	public function id(): string {
		return 'downloads';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Registro de downloads', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Cada download registrado pelo Download Monitor. O IP e o navegador não aparecem nem na exportação; "Robô" é deduzido do navegador informado.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function tabela(): string {
		return Downloads::tabela_log();
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		global $wpdb;
		$log = esc_sql( Downloads::tabela_log() );
		return array(
			'id'       => "`{$log}`.ID",
			'data'     => 'download_date',
			'material' => "(SELECT p.post_title FROM {$wpdb->posts} p WHERE p.ID = `{$log}`.download_id)",
			'mid'      => 'download_id',
			'versao'   => 'version',
			'logado'   => '(user_id > 0)',
			'robo'     => Downloads::sql_robo(),
			'situacao' => 'download_status',
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'id'       => array(
				'rotulo'  => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'data'     => array(
				'rotulo' => __( 'Data', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'material' => array(
				'rotulo' => __( 'Material', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'mid'      => array(
				'rotulo'  => __( 'Id do material', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'versao'   => array(
				'rotulo' => __( 'Versão', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'logado'   => array(
				'rotulo' => __( 'Usuário logado', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'robo'     => array(
				'rotulo' => __( 'Robô', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'situacao' => array(
				'rotulo'  => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$sim_nao   = array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);
		$materiais = array();
		foreach ( Downloads::materiais() as $id => $titulo ) {
			$materiais[ (string) $id ] = $titulo;
		}
		return array(
			'mid'    => array(
				'rotulo' => __( 'Material', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $materiais,
			),
			'robo'   => array(
				'rotulo' => __( 'Robô', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'logado' => array(
				'rotulo' => __( 'Usuário logado', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'de'     => array(
				'rotulo' => __( 'Data de', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'data',
			),
			'ate'    => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'data',
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'data', 'desc' );
	}

	/**
	 * Decodifica o título do material.
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		foreach ( $linhas as &$linha ) {
			$linha['material'] = html_entity_decode( (string) $linha['material'], ENT_QUOTES, 'UTF-8' );
		}
		unset( $linha );
		return $linhas;
	}
}
