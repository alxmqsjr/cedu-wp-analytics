<?php
/**
 * Ativação, desativação e atualização do esquema do banco.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Cria e atualiza as tabelas próprias e agenda os eventos do WP-Cron.
 */
final class Instalador {

	const OPCAO_VERSAO_BD = 'cedu_wpa_versao_bd';
	const EVENTO_LIMPEZA  = 'cedu_wpa_limpeza';
	const EVENTO_DIARIO   = 'cedu_wpa_diario';

	/**
	 * Tarefas pesadas do dia, cada uma numa execução própria do cron (a mais importante primeiro).
	 * Juntas passavam de um minuto e meio: um corte por tempo limite deixava as seguintes sem rodar.
	 */
	const TAREFAS = array(
		'cedu_wpa_tarefa_google',
		'cedu_wpa_tarefa_indice',
		'cedu_wpa_tarefa_wporg',
		'cedu_wpa_tarefa_midia',
		'cedu_wpa_tarefa_integridade',
		'cedu_wpa_tarefa_moodle',
	);

	/**
	 * Nome completo de uma tabela própria.
	 *
	 * @param string $nome Nome sem prefixo, por exemplo "exportacoes".
	 * @return string
	 */
	public static function tabela( string $nome ): string {
		global $wpdb;
		return $wpdb->prefix . 'cedu_wpa_' . $nome;
	}

	/**
	 * Gancho de ativação.
	 *
	 * @return void
	 */
	public static function ativar(): void {
		self::criar_tabelas();
		self::agendar();
	}

	/**
	 * Gancho de desativação: só tira os eventos agendados. Os dados ficam até a desinstalação.
	 *
	 * @return void
	 */
	public static function desativar(): void {
		wp_clear_scheduled_hook( self::EVENTO_LIMPEZA );
		wp_clear_scheduled_hook( self::EVENTO_DIARIO );
		wp_clear_scheduled_hook( Campanhas\Indice::EVENTO );
		wp_clear_scheduled_hook( Fontes\Midia::EVENTO );
		wp_clear_scheduled_hook( Google\Coleta::EVENTO_CARGA );
		foreach ( self::TAREFAS as $tarefa ) {
			wp_clear_scheduled_hook( $tarefa );
		}
	}

	/**
	 * Evento diário: agenda as tarefas pesadas com três minutos entre elas.
	 *
	 * @return void
	 */
	public static function distribuir(): void {
		foreach ( self::TAREFAS as $n => $tarefa ) {
			if ( ! wp_next_scheduled( $tarefa ) ) {
				wp_schedule_single_event( time() + $n * 3 * MINUTE_IN_SECONDS, $tarefa );
			}
		}
	}

	/**
	 * Recria o esquema quando a versão do banco muda (atualização por cópia de arquivos).
	 *
	 * @return void
	 */
	public static function atualizar_se_preciso(): void {
		if ( get_option( self::OPCAO_VERSAO_BD ) !== VERSAO_BD ) {
			self::criar_tabelas();
		}
		self::agendar();
	}

	/**
	 * Agenda os eventos do WP-Cron que ainda não existirem.
	 *
	 * @return void
	 */
	private static function agendar(): void {
		if ( ! wp_next_scheduled( self::EVENTO_LIMPEZA ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::EVENTO_LIMPEZA );
		}
		if ( ! wp_next_scheduled( self::EVENTO_DIARIO ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'daily', self::EVENTO_DIARIO );
		}
	}

	/**
	 * Cria ou atualiza as tabelas com dbDelta.
	 *
	 * @return void
	 */
	private static function criar_tabelas(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset     = $wpdb->get_charset_collate();
		$exportacoes = self::tabela( 'exportacoes' );
		$partes      = self::tabela( 'exportacao_partes' );

		dbDelta(
			"CREATE TABLE {$exportacoes} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				usuario_id bigint(20) unsigned NOT NULL DEFAULT 0,
				lista varchar(64) NOT NULL DEFAULT '',
				formato varchar(8) NOT NULL DEFAULT '',
				filtros longtext NOT NULL,
				colunas longtext NOT NULL,
				anonimizada tinyint(1) NOT NULL DEFAULT 0,
				dados_pessoais tinyint(1) NOT NULL DEFAULT 0,
				status varchar(16) NOT NULL DEFAULT 'gerando',
				total int(10) unsigned NOT NULL DEFAULT 0,
				processadas int(10) unsigned NOT NULL DEFAULT 0,
				criada_em datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				concluida_em datetime DEFAULT NULL,
				baixada_em datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY usuario_id (usuario_id),
				KEY criada_em (criada_em)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$partes} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				exportacao_id bigint(20) unsigned NOT NULL DEFAULT 0,
				ordem int(10) unsigned NOT NULL DEFAULT 0,
				linhas longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY exportacao_ordem (exportacao_id,ordem)
			) {$charset};"
		);

		dbDelta( Campanhas\Indice::esquema( $charset ) );
		dbDelta( Fotos::esquema( $charset ) );
		dbDelta( Fontes\Midia::esquema( $charset ) );
		dbDelta( Relatorios::esquema( $charset ) );

		// O esquema do índice pode ter mudado: força a reconstrução na próxima abertura do painel.
		delete_option( Campanhas\Indice::OPCAO_DATA );
		delete_option( Fontes\Midia::OPCAO_DATA );
		delete_option( Fontes\Midia::OPCAO_CURSOR );

		// Banco 6 (1.0.0): sem fotos dos contadores e sem agregados do WP Activity Log, que saíram do painel na 0.7.1.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE tipo IN ('visualizacoes','wsal_mes')", self::tabela( 'fotos' ) ) );

		// Último login: semente do Wordfence, só para quem ainda não tem registro próprio.
		Acessos::semear();

		update_option( self::OPCAO_VERSAO_BD, VERSAO_BD, false );
	}
}
