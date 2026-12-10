<?php
/**
 * Lista: materiais do Download Monitor.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Downloads;

/**
 * Um material por linha, com os downloads do registro (sem robôs) e o contador do plugin.
 */
final class Lista_Materiais extends Lista_Sql {

	/** {@inheritDoc} */
	public function id(): string {
		return 'materiais';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Materiais para download', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( '"Contador do plugin" é o total que o Download Monitor mostra, com robôs. As outras colunas vêm do registro detalhado, sem robôs.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function tabela(): string {
		global $wpdb;
		return $wpdb->posts;
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		return array( "post_type = 'dlm_download' AND post_status IN ('publish','draft','private','pending')", array() );
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		global $wpdb;
		$p      = $wpdb->posts;
		$log    = esc_sql( Downloads::tabela_log() );
		$cont   = esc_sql( Downloads::tabela_contador() );
		$humano = 'NOT ' . Downloads::sql_robo( 'l.user_agent' );
		$base   = "FROM `{$log}` l WHERE l.download_id = {$p}.ID AND {$humano}";
		return array(
			'id'        => "{$p}.ID",
			'titulo'    => 'post_title',
			'status'    => 'post_status',
			'publicado' => 'post_date',
			'contador'  => Downloads::existe( Downloads::tabela_contador() ) ? "(SELECT MAX(c.download_count) FROM `{$cont}` c WHERE c.download_id = {$p}.ID)" : 'NULL',
			'total'     => "(SELECT COUNT(*) {$base})",
			'dias_30'   => "(SELECT COUNT(*) {$base} AND l.download_date >= NOW() - INTERVAL 30 DAY)",
			'meses_12'  => "(SELECT COUNT(*) {$base} AND l.download_date >= NOW() - INTERVAL 12 MONTH)",
			'logados'   => "(SELECT COUNT(*) {$base} AND l.user_id > 0)",
			'ultimo'    => "(SELECT MAX(l.download_date) {$base})",
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'id'        => array(
				'rotulo' => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'titulo'    => array(
				'rotulo' => __( 'Material', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'status'    => array(
				'rotulo' => __( 'Status', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'publicado' => array(
				'rotulo'  => __( 'Criado em', 'cedu-wp-analytics' ),
				'tipo'    => 'data',
				'visivel' => false,
			),
			'contador'  => array(
				'rotulo' => __( 'Contador do plugin', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'total'     => array(
				'rotulo' => __( 'Downloads (sem robôs)', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'dias_30'   => array(
				'rotulo' => __( 'Últimos 30 dias', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'meses_12'  => array(
				'rotulo' => __( 'Últimos 12 meses', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'logados'   => array(
				'rotulo'  => __( 'Por usuários logados', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'ultimo'    => array(
				'rotulo' => __( 'Último download', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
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
		return array(
			'status' => array(
				'rotulo' => __( 'Status', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => Lista_Conteudos::rotulos_status(),
			),
			'busca'  => array(
				'rotulo'  => __( 'Buscar material', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'total', 'desc' );
	}

	/**
	 * Troca o status pelo nome e acrescenta o link.
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		$status = Lista_Conteudos::rotulos_status();
		foreach ( $linhas as &$linha ) {
			$linha['status'] = $status[ $linha['status'] ] ?? $linha['status'];
			$linha['titulo'] = html_entity_decode( (string) $linha['titulo'], ENT_QUOTES, 'UTF-8' );
			$linha['link']   = (string) get_edit_post_link( (int) $linha['id'], 'raw' );
		}
		unset( $linha );
		return $linhas;
	}
}
