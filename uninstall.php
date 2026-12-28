<?php
/**
 * Desinstalação: apaga as tabelas, as options e os eventos agendados do plugin.
 *
 * Não toca em dados de outros plugins nem em conteúdo do site.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'cedu_wpa_limpeza', 'cedu_wpa_diario', 'cedu_wpa_reindexar', 'cedu_wpa_varrer_midia', 'cedu_wpa_google_carga', 'cedu_wpa_tarefa_google', 'cedu_wpa_tarefa_indice', 'cedu_wpa_tarefa_wporg', 'cedu_wpa_tarefa_midia', 'cedu_wpa_tarefa_integridade', 'cedu_wpa_tarefa_moodle' ) as $cedu_wpa_evento ) {
	wp_clear_scheduled_hook( $cedu_wpa_evento );
}

foreach ( array( 'cedu_wpa_exportacao_partes', 'cedu_wpa_exportacoes', 'cedu_wpa_campanhas', 'cedu_wpa_fotos', 'cedu_wpa_midia', 'cedu_wpa_relatorios' ) as $cedu_wpa_tabela ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabela do próprio plugin.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $cedu_wpa_tabela ) );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- nomes das options do próprio plugin.
$cedu_wpa_opcoes = $wpdb->get_col(
	$wpdb->prepare(
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( 'cedu_wpa_' ) . '%',
		$wpdb->esc_like( '_transient_cedu_wpa_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_cedu_wpa_' ) . '%'
	)
);
foreach ( $cedu_wpa_opcoes as $cedu_wpa_opcao ) {
	delete_option( $cedu_wpa_opcao );
}

// Versão e notas do GitHub guardadas pelo atualizador.
delete_site_transient( 'cedu_wpa_atualizacao' );
delete_site_transient( 'cedu_wpa_atualizacao_notas' );

// Data do último login guardada pelo plugin.
delete_metadata( 'user', 0, 'cedu_wpa_ultimo_login', '', true );
