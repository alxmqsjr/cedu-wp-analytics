<?php
/**
 * Leitura do Download Monitor e do EmbedPress (só leitura, nunca IP).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

/**
 * Tabelas e expressões comuns aos downloads.
 *
 * O registro do Download Monitor guarda IP e user-agent completos. O painel não seleciona o IP em
 * nenhuma consulta; o user-agent só é usado dentro do SQL para separar robôs.
 */
final class Downloads {

	const MESES_IP  = 12;
	const OPCAO_IPS = 'cedu_wpa_ips_encurtados';

	/**
	 * Padrão de user-agent de robôs e pré-visualizadores de link.
	 */
	const ROBOS = 'bot|crawl|spider|slurp|facebookexternal|preview|python|curl|wget|headless|scrapy|httpclient|java/';

	/**
	 * Tabela do registro detalhado.
	 *
	 * @return string
	 */
	public static function tabela_log(): string {
		global $wpdb;
		return $wpdb->prefix . 'download_log';
	}

	/**
	 * Tabela do contador por material.
	 *
	 * @return string
	 */
	public static function tabela_contador(): string {
		global $wpdb;
		return $wpdb->prefix . 'dlm_downloads';
	}

	/**
	 * Tabela de conteúdos do EmbedPress.
	 *
	 * @return string
	 */
	public static function tabela_embedpress(): string {
		global $wpdb;
		return $wpdb->prefix . 'embedpress_analytics_content';
	}

	/**
	 * Tabela de navegadores do EmbedPress.
	 *
	 * @return string
	 */
	public static function tabela_embedpress_navegadores(): string {
		global $wpdb;
		return $wpdb->prefix . 'embedpress_analytics_browser_info';
	}

	/**
	 * Se uma tabela existe (com cache por requisição).
	 *
	 * @param string $tabela Nome completo.
	 * @return bool
	 */
	public static function existe( string $tabela ): bool {
		static $cache = array();
		if ( ! isset( $cache[ $tabela ] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- verificação de esquema.
			$cache[ $tabela ] = $tabela === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tabela ) ) );
		}
		return $cache[ $tabela ];
	}

	/**
	 * Se o Download Monitor tem registro detalhado.
	 *
	 * @return bool
	 */
	public static function disponivel(): bool {
		return post_type_exists( 'dlm_download' ) && self::existe( self::tabela_log() );
	}

	/**
	 * Se o EmbedPress tem dados de leitura.
	 *
	 * @return bool
	 */
	public static function embedpress(): bool {
		return self::existe( self::tabela_embedpress() );
	}

	/**
	 * Expressão SQL que vale 1 para robô (usa a coluna user_agent da tabela do registro).
	 *
	 * @param string $coluna Coluna do user-agent.
	 * @return string
	 */
	public static function sql_robo( string $coluna = 'user_agent' ): string {
		return "(LOWER({$coluna}) REGEXP '" . self::ROBOS . "' OR {$coluna} = '')";
	}

	/**
	 * Condição dos registros antigos com IP ainda completo (IPv4 sem o último número zerado, IPv6 sem "::" no fim).
	 *
	 * @return string SQL fixo.
	 */
	private static function sql_ip_completo(): string {
		return 'download_date < NOW() - INTERVAL ' . self::MESES_IP . " MONTH AND user_ip <> '' AND user_ip NOT LIKE '%.0' AND user_ip NOT LIKE '%::'";
	}

	/**
	 * Quantos registros com mais de 12 meses ainda têm o IP completo.
	 *
	 * @return int
	 */
	public static function ips_antigos(): int {
		global $wpdb;
		if ( ! self::existe( self::tabela_log() ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- condição fixa do código.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . self::sql_ip_completo(), self::tabela_log() ) );
	}

	/**
	 * IP encurtado: IPv4 vira a.b.c.0 (rede /24); IPv6 fica com os 48 primeiros bits. Texto que não é IP volta vazio.
	 *
	 * @param string $ip IP.
	 * @return string
	 */
	public static function encurtar_ip( string $ip ): string {
		$ip  = preg_replace( '/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', '$1', trim( $ip ) );
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- texto inválido devolve false com aviso.
		if ( false === $bin ) {
			return '';
		}
		$bin = 4 === strlen( $bin ) ? substr( $bin, 0, 3 ) . "\0" : substr( $bin, 0, 6 ) . str_repeat( "\0", 10 );
		return (string) inet_ntop( $bin );
	}

	/**
	 * Encurta o IP dos registros com mais de 12 meses, em lotes, por até 20 segundos.
	 * Altera a tabela do Download Monitor: só por ação explícita de um administrador, nunca por cron.
	 *
	 * @return array{encurtados:int,restantes:int}
	 */
	public static function encurtar_ips_antigos(): array {
		global $wpdb;
		$tabela = self::tabela_log();
		$inicio = time();
		$feitos = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- condição fixa do código.
			$linhas = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ID, user_ip FROM %i WHERE ' . self::sql_ip_completo() . ' LIMIT 500', $tabela ), ARRAY_A );
			foreach ( $linhas as $l ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela do Download Monitor, ação explícita.
				$wpdb->update( $tabela, array( 'user_ip' => self::encurtar_ip( (string) $l['user_ip'] ) ), array( 'ID' => (int) $l['ID'] ), array( '%s' ), array( '%d' ) );
				++$feitos;
			}
		} while ( $linhas && time() - $inicio < 20 );

		$historico   = (array) get_option( self::OPCAO_IPS, array() );
		$historico[] = array(
			'quando'  => time(),
			'usuario' => get_current_user_id(),
			'n'       => $feitos,
		);
		update_option( self::OPCAO_IPS, array_slice( $historico, -50 ), false );
		return array(
			'encurtados' => $feitos,
			'restantes'  => self::ips_antigos(),
		);
	}

	/**
	 * Materiais (id => título), publicados ou não.
	 *
	 * @return array<int,string>
	 */
	public static function materiais(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'dlm_download',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$saida = array();
		foreach ( $posts as $p ) {
			$saida[ $p->ID ] = html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' );
		}
		return $saida;
	}
}
