<?php
/**
 * Tabelas e options do banco.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

/**
 * Leitura de estatísticas do banco (somente leitura).
 */
final class Banco {

	/**
	 * Prefixos de tabelas de plugins conhecidos (depois do prefixo do WordPress).
	 *
	 * @var array<string,string>
	 */
	const ORIGENS = array(
		'cedu_wpa_'        => 'CEdu WP Analytics',
		'actionscheduler_' => 'Action Scheduler',
		'wsal_'            => 'WP Activity Log',
		'wfls_'            => 'Wordfence Login Security',
		'wf'               => 'Wordfence',
		'dlm_'             => 'Download Monitor',
		'download_log'     => 'Download Monitor',
		'redirection_'     => 'Redirection',
		'wpforms_'         => 'WPForms',
		'embedpress_'      => 'EmbedPress',
		'cmplz_'           => 'Complianz',
		'wpmailsmtp_'      => 'WP Mail SMTP',
		'yoast_'           => 'Yoast SEO',
		'hcaptcha_'        => 'hCaptcha',
		'e_'               => 'Elementor',
		'tec_'             => 'The Events Calendar',
		'tribe_'           => 'The Events Calendar',
		'pmxe_'            => 'WP All Export',
		'wpr_'             => 'WP Rocket',
		'frmt_'            => 'Forminator',
		'cky_'             => 'CookieYes',
		'wpie_'            => 'WP Import Export',
		'shortpixel_'      => 'ShortPixel',
		'c5_'              => 'Click5',
		'wpfm_'            => 'WP File Manager',
		'cf7apps_'         => 'CF7 Apps',
		'pods'             => 'Pods',
		'wpcode_'          => 'WPCode',
		'litespeed_'       => 'LiteSpeed Cache',
		'snippets'         => 'Code Snippets',
		'icl_'             => 'WPML',
		'gf_'              => 'Gravity Forms',
		'woocommerce_'     => 'WooCommerce',
		'wc_'              => 'WooCommerce',
	);

	/**
	 * Tabelas do núcleo do WordPress (sem prefixo), inclusive as de multisite.
	 */
	const TABELAS_CORE = array( 'posts', 'postmeta', 'comments', 'commentmeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'links', 'options', 'users', 'usermeta', 'blogs', 'blogmeta', 'signups', 'site', 'sitemeta', 'registration_log' );

	/**
	 * Tabelas do banco do WordPress, com tamanhos.
	 *
	 * @return array<int,array>
	 */
	public static function tabelas(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- estatísticas do information_schema, sem API equivalente.
		$linhas = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT TABLE_NAME AS nome, ENGINE AS motor, TABLE_ROWS AS linhas, DATA_LENGTH AS dados, INDEX_LENGTH AS indices, DATA_FREE AS livre, TABLE_COLLATION AS colacao, UPDATE_TIME AS atualizada
				FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_TYPE = %s',
				DB_NAME,
				'BASE TABLE'
			),
			ARRAY_A
		);

		// Lista fixa: alguns plugins (como o Action Scheduler) se acrescentam a $wpdb->tables.
		$core   = array_flip( self::TABELAS_CORE );
		$saida  = array();
		$prefix = $wpdb->base_prefix;

		foreach ( (array) $linhas as $linha ) {
			$nome  = (string) $linha['nome'];
			$curto = 0 === strpos( $nome, $prefix ) ? substr( $nome, strlen( $prefix ) ) : $nome;

			if ( isset( $core[ preg_replace( '/^\d+_/', '', $curto ) ] ) ) {
				$origem = 'WordPress';
			} elseif ( 0 !== strpos( $nome, $prefix ) ) {
				$origem = __( 'Fora do prefixo do WordPress', 'cedu-wp-analytics' );
			} else {
				$origem = __( 'Desconhecida', 'cedu-wp-analytics' );
				foreach ( self::ORIGENS as $inicio => $plugin ) {
					if ( 0 === strpos( $curto, $inicio ) ) {
						$origem = $plugin;
						break;
					}
				}
			}

			$dados   = (float) $linha['dados'];
			$indices = (float) $linha['indices'];

			$saida[] = array(
				'tabela'     => $nome,
				'origem'     => $origem,
				'linhas'     => (int) $linha['linhas'],
				'dados_mb'   => round( $dados / MB_IN_BYTES, 2 ),
				'indices_mb' => round( $indices / MB_IN_BYTES, 2 ),
				'total_mb'   => round( ( $dados + $indices ) / MB_IN_BYTES, 2 ),
				'livre_mb'   => round( (float) $linha['livre'] / MB_IN_BYTES, 2 ),
				'motor'      => (string) $linha['motor'],
				'colacao'    => (string) $linha['colacao'],
				'atualizada' => (string) $linha['atualizada'],
				'total'      => $dados + $indices,
			);
		}

		return $saida;
	}

	/**
	 * Valores da coluna autoload que significam "carregar sempre".
	 *
	 * @return string[]
	 */
	public static function valores_autoload(): array {
		return function_exists( 'wp_autoload_values_to_autoload' ) ? wp_autoload_values_to_autoload() : array( 'yes', 'on', 'auto-on', 'auto' );
	}

	/**
	 * Soma do tamanho das options em autoload.
	 *
	 * @return float
	 */
	public static function tamanho_autoload(): float {
		global $wpdb;
		$valores    = self::valores_autoload();
		$marcadores = implode( ',', array_fill( 0, count( $valores ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- marcadores gerados acima.
		return (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ($marcadores)", $valores ) );
	}

	/**
	 * Todas as options com tamanho (sem o conteúdo).
	 *
	 * @return array<int,array>
	 */
	public static function options(): array {
		global $wpdb;
		$autoload = self::valores_autoload();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lista de nomes e tamanhos, sem os valores.
		$linhas = $wpdb->get_results( "SELECT option_name, autoload, LENGTH(option_value) AS bytes FROM {$wpdb->options}", ARRAY_A );

		$saida = array();
		foreach ( (array) $linhas as $linha ) {
			$nome = (string) $linha['option_name'];
			if ( 0 === strpos( $nome, '_transient_timeout_' ) || 0 === strpos( $nome, '_site_transient_timeout_' ) ) {
				continue;
			}
			$transient = 0 === strpos( $nome, '_transient_' ) || 0 === strpos( $nome, '_site_transient_' );
			$saida[]   = array(
				'nome'      => $nome,
				'kb'        => round( (int) $linha['bytes'] / KB_IN_BYTES, 1 ),
				'autoload'  => in_array( $linha['autoload'], $autoload, true ),
				'transient' => $transient,
				'valor_bd'  => (string) $linha['autoload'],
			);
		}
		return $saida;
	}
}
