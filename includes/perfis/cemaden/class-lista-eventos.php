<?php
/**
 * Lista: eventos históricos (The Events Calendar, plugin removido).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Listas\Lista;

/**
 * Os eventos ficaram no banco depois que o plugin saiu: as datas estão nas metas _EventStartDate e _EventEndDate.
 */
final class Lista_Eventos extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'eventos';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Eventos (histórico)', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Eventos cadastrados no The Events Calendar, que foi removido do site. Os registros continuam no banco.', 'cedu-wp-analytics' );
	}

	/**
	 * Quantos eventos existem (para decidir se a seção aparece).
	 *
	 * @return int
	 */
	public static function total(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tipo sem registro (plugin removido): WP_Query não serve.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'tribe_events' AND post_status IN ('publish','draft','private','pending')" );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'id'       => array(
				'rotulo'  => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'titulo'   => array(
				'rotulo' => __( 'Evento', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'situacao' => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'inicio'   => array(
				'rotulo' => __( 'Início', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'fim'      => array(
				'rotulo' => __( 'Fim', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'local'    => array(
				'rotulo' => __( 'Local', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'endereco' => array(
				'rotulo'  => __( 'Link do evento', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'de'    => array(
				'rotulo' => __( 'Início de', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'inicio',
			),
			'ate'   => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'inicio',
			),
			'busca' => array(
				'rotulo'  => __( 'Buscar evento ou local', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'local' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'inicio', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tipo sem registro (plugin removido).
		$linhas = (array) $wpdb->get_results(
			"SELECT p.ID id, p.post_title titulo, p.post_status situacao,
			(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_EventStartDate' LIMIT 1) inicio,
			(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_EventEndDate' LIMIT 1) fim,
			(SELECT v.post_title FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} v ON v.ID = m.meta_value WHERE m.post_id = p.ID AND m.meta_key = '_EventVenueID' LIMIT 1) local,
			(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_EventURL' LIMIT 1) endereco
			FROM {$wpdb->posts} p WHERE p.post_type = 'tribe_events' AND p.post_status IN ('publish','draft','private','pending')",
			ARRAY_A
		);
		$nomes  = array(
			'publish' => __( 'Publicado', 'cedu-wp-analytics' ),
			'draft'   => __( 'Rascunho', 'cedu-wp-analytics' ),
			'private' => __( 'Privado', 'cedu-wp-analytics' ),
			'pending' => __( 'Pendente', 'cedu-wp-analytics' ),
		);
		foreach ( $linhas as &$l ) {
			$l['id']       = (int) $l['id'];
			$l['titulo']   = html_entity_decode( (string) $l['titulo'], ENT_QUOTES, 'UTF-8' );
			$l['local']    = html_entity_decode( (string) $l['local'], ENT_QUOTES, 'UTF-8' );
			$l['situacao'] = $nomes[ $l['situacao'] ] ?? $l['situacao'];
		}
		unset( $l );
		return $linhas;
	}
}
