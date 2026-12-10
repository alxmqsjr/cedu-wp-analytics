<?php
/**
 * Menu, telas e carregamento de scripts do painel.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Admin;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Relatorios;
use CeduWPA\Exportacao\Exportador;
use CeduWPA\Modulos\Registro;
use CeduWPA\Plugin;
use CeduWPA\Rest;

use const CeduWPA\ARQUIVO;
use const CeduWPA\VERSAO;

/**
 * Integração com o painel do WordPress.
 */
final class Admin {

	/**
	 * Sufixos das telas do plugin (retornados por add_menu_page/add_submenu_page).
	 *
	 * @var string[]
	 */
	private static array $telas = array();

	/**
	 * Registra os ganchos do painel.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'carregar_recursos' ) );
		add_action( 'admin_post_' . Exportador::ACAO_BAIXAR, array( Exportador::class, 'baixar' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ARQUIVO ), array( self::class, 'links_do_plugin' ) );
	}

	/**
	 * Cria o menu e os submenus (um por módulo).
	 *
	 * @return void
	 */
	public static function menu(): void {
		$modulos  = Registro::modulos();
		$primeiro = reset( $modulos );
		if ( ! $primeiro ) {
			return;
		}

		self::$telas[] = add_menu_page(
			__( 'CEdu WP Analytics', 'cedu-wp-analytics' ),
			__( 'CEdu Analytics', 'cedu-wp-analytics' ),
			Plugin::CAPACIDADE,
			$primeiro->pagina(),
			array( self::class, 'renderizar' ),
			'dashicons-chart-area',
			3
		);

		foreach ( $modulos as $modulo ) {
			self::$telas[] = add_submenu_page(
				$primeiro->pagina(),
				$modulo->titulo() . ' · CEdu WP Analytics',
				$modulo->titulo_menu(),
				Plugin::CAPACIDADE,
				$modulo->pagina(),
				array( self::class, 'renderizar' )
			);
		}
	}

	/**
	 * Registra scripts e estilos, e os carrega só nas telas do plugin.
	 *
	 * @param string $sufixo Sufixo da tela atual.
	 * @return void
	 */
	public static function carregar_recursos( string $sufixo ): void {
		if ( ! in_array( $sufixo, self::$telas, true ) ) {
			return;
		}

		$url = plugin_dir_url( ARQUIVO );

		wp_register_script( 'cedu-wpa-chartjs', $url . 'assets/vendor/chartjs/chart.umd.min.js', array(), '4.6.3', true );
		// Versão + data do arquivo: um deploy pelo FTP sem trocar a versão também renova o cache do navegador.
		$dir = plugin_dir_path( ARQUIVO );
		wp_enqueue_style( 'cedu-wpa-admin', $url . 'assets/css/admin.css', array(), VERSAO . '.' . filemtime( $dir . 'assets/css/admin.css' ) );
		wp_enqueue_script( 'cedu-wpa-admin', $url . 'assets/js/admin.js', array(), VERSAO . '.' . filemtime( $dir . 'assets/js/admin.js' ), true );
	}

	/**
	 * Link "Painel" na lista de plugins.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function links_do_plugin( array $links ): array {
		$modulos  = Registro::modulos();
		$primeiro = reset( $modulos );
		if ( $primeiro ) {
			array_unshift( $links, '<a href="' . esc_url( $primeiro->url() ) . '">' . esc_html__( 'Painel', 'cedu-wp-analytics' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Imprime a tela do módulo atual.
	 *
	 * @return void
	 */
	public static function renderizar(): void {
		if ( ! Plugin::pode() ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'cedu-wp-analytics' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe a tela; nada é alterado.
		$pagina = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$slug   = preg_replace( '/^cedu-wpa-/', '', $pagina );
		$modulo = Registro::modulo( (string) $slug );
		if ( ! $modulo ) {
			$modulos = Registro::modulos();
			$modulo  = reset( $modulos );
		}

		echo '<div class="wrap cwpa">';
		echo '<header class="cwpa-cabecalho">';
		echo '<img class="cwpa-logo" src="' . esc_url( plugin_dir_url( ARQUIVO ) . 'assets/img/marca.svg' ) . '" alt="" width="56" height="56">';
		echo '<div class="cwpa-cabecalho-texto">';
		echo '<div class="cwpa-marca" aria-hidden="true">CEdu WP <strong>Analytics</strong></div>';
		echo '<h1 class="cwpa-titulo">' . esc_html( $modulo->titulo() ) . '</h1>';
		if ( $modulo->descricao() ) {
			echo '<p class="cwpa-subtitulo">' . esc_html( $modulo->descricao() ) . '</p>';
		}
		echo '</div>';
		echo '</header>';
		echo '<hr class="wp-header-end">';

		echo '<nav class="cwpa-navegacao" aria-label="' . esc_attr__( 'Páginas do painel', 'cedu-wp-analytics' ) . '"><ul>';
		foreach ( Registro::modulos() as $item ) {
			$atual = $item->slug() === $modulo->slug();
			echo '<li><a href="' . esc_url( $item->url() ) . '"' . ( $atual ? ' class="cwpa-atual" aria-current="page"' : '' ) . '>' . esc_html( $item->titulo_menu() ) . '</a></li>';
		}
		echo '</ul></nav>';

		echo '<div class="cwpa-conteudo">';
		$modulo->renderizar();
		echo '</div>';
		echo '</div>';

		self::dados_para_js();
	}

	/**
	 * Envia ao JavaScript a configuração das listas e gráficos desta tela.
	 *
	 * @return void
	 */
	private static function dados_para_js(): void {
		$listas = array();
		foreach ( Visao::listas() as $id => $lista ) {
			$listas[ $id ] = $lista->para_js();
		}

		$dados = array(
			'rest'           => esc_url_raw( rest_url( Rest::ESPACO . '/' ) ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'listas'         => $listas,
			'graficos'       => Visao::graficos(),
			'textos'         => Textos::js(),
			'relatorio'      => Relatorios::da_url(),
			'relatorios_url' => admin_url( 'admin.php?page=cedu-wpa-relatorios' ),
		);

		wp_add_inline_script( 'cedu-wpa-admin', 'window.ceduWpa = ' . wp_json_encode( $dados ) . ';', 'before' );
	}
}
