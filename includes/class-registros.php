<?php
/**
 * Registros próprios, só contadores diários: logins, buscas internas e páginas não encontradas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Nenhum registro guarda IP, navegador, usuário ou senha: só a contagem por dia.
 *
 * - login_ok / login_falha: quantos logins deram certo ou errado no dia;
 * - busca / busca_vazia: termo buscado (normalizado) e se voltou sem resultado;
 * - 404 / 404_origem / 404_robo: caminho não encontrado, de onde veio a visita (só o domínio) e quantos eram robôs.
 *
 * Termos que parecem e-mail, CPF ou telefone são trocados por um marcador. Buscas e 404 ficam guardados por 730 dias (24 meses).
 */
final class Registros {

	const DIAS_GUARDADOS = 730;

	/**
	 * Limite de chaves distintas por dia em cada tipo (contra quem tenta encher a tabela com endereços inventados).
	 */
	const LIMITE_DIA = 1000;

	const OUTROS = '(outros)';

	/**
	 * Liga os ganchos.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_action( 'wp_login', array( self::class, 'login_ok' ), 20, 0 );
		add_action( 'wp_login_failed', array( self::class, 'login_falha' ), 20, 0 );
		add_action( 'template_redirect', array( self::class, 'pagina' ), 99 );
	}

	/**
	 * Login bem-sucedido.
	 *
	 * @return void
	 */
	public static function login_ok(): void {
		Fotos::somar( 'login_ok' );
	}

	/**
	 * Login com falha.
	 *
	 * @return void
	 */
	public static function login_falha(): void {
		Fotos::somar( 'login_falha' );
	}

	/**
	 * Se o navegador informado é de robô.
	 *
	 * @return bool
	 */
	public static function robo(): bool {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
		return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternal|preview|python|curl|wget|headless|scrapy|httpclient|java\//', $ua );
	}

	/**
	 * Troca dados pessoais evidentes por um marcador.
	 *
	 * @param string $texto   Texto.
	 * @param bool   $numeros Também troca sequências longas de dígitos (buscas; endereços têm datas).
	 * @return string
	 */
	public static function sem_dados_pessoais( string $texto, bool $numeros = true ): string {
		if ( preg_match( '/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $texto ) ) {
			return __( '(termo com e-mail)', 'cedu-wp-analytics' );
		}
		$digitos = preg_replace( '/\D/', '', $texto );
		if ( $numeros && strlen( (string) $digitos ) >= 8 ) {
			return __( '(termo com número de documento ou telefone)', 'cedu-wp-analytics' );
		}
		return $texto;
	}

	/**
	 * Soma uma chave respeitando o limite diário de chaves novas.
	 *
	 * @param string $tipo  Tipo.
	 * @param string $chave Chave.
	 * @return void
	 */
	private static function somar_limitado( string $tipo, string $chave ): void {
		if ( Fotos::chaves_hoje( $tipo ) >= self::LIMITE_DIA ) {
			$chave = self::OUTROS;
		}
		Fotos::somar( $tipo, $chave );
	}

	/**
	 * Registra buscas e páginas não encontradas no site público.
	 *
	 * @return void
	 */
	public static function pagina(): void {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( is_search() && ! is_paged() ) {
			if ( self::robo() ) {
				return;
			}
			$termo = mb_strtolower( trim( preg_replace( '/\s+/', ' ', (string) get_search_query( false ) ) ) );
			if ( '' === $termo ) {
				return;
			}
			$termo = self::sem_dados_pessoais( mb_substr( $termo, 0, 100 ) );
			self::somar_limitado( 'busca', $termo );
			global $wp_query;
			if ( 0 === (int) $wp_query->found_posts ) {
				self::somar_limitado( 'busca_vazia', $termo );
			}
			return;
		}

		if ( is_404() ) {
			if ( self::robo() ) {
				Fotos::somar( '404_robo' );
				return;
			}
			$uri     = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$caminho = (string) wp_parse_url( $uri, PHP_URL_PATH );
			$caminho = self::sem_dados_pessoais( mb_substr( wp_check_invalid_utf8( rawurldecode( '' !== $caminho ? $caminho : '/' ), true ), 0, 100 ), false );
			self::somar_limitado( '404', $caminho );

			$ref    = wp_get_raw_referer();
			$origem = __( '(acesso direto)', 'cedu-wp-analytics' );
			if ( $ref ) {
				$host   = (string) wp_parse_url( $ref, PHP_URL_HOST );
				$origem = wp_parse_url( home_url(), PHP_URL_HOST ) === $host ? __( '(link do próprio site)', 'cedu-wp-analytics' ) : strtolower( $host );
			}
			self::somar_limitado( '404_origem', $origem );
		}
	}

	/**
	 * Limpeza diária: apaga buscas e 404 mais antigos que DIAS_GUARDADOS.
	 *
	 * @return void
	 */
	public static function podar(): void {
		Fotos::podar( array( 'busca', 'busca_vazia', '404', '404_origem', '404_robo' ), self::DIAS_GUARDADOS );
	}
}
