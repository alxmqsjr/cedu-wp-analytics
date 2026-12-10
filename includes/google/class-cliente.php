<?php
/**
 * Cliente mínimo das APIs do Google com conta de serviço (sem SDK, sem Composer).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Google;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * Configuração só no wp-config.php, fora do código e do banco.
 *
 * Exemplo:
 *     define( 'CEDU_WPA_GOOGLE_KEY_FILE', '/caminho/fora/do/site/conta-de-servico.json' );
 *     define( 'CEDU_WPA_GA4_PROPERTY', '123456789' );                 // id numérico da propriedade GA4
 *     define( 'CEDU_WPA_GSC_SITE', 'sc-domain:exemplo.gov.br' );     // ou 'https://exemplo.gov.br/'
 *
 * A chave privada é lida do arquivo a cada uso e nunca vai para o banco, para o navegador ou para mensagens de erro.
 * O token de acesso (1 hora, só leitura) fica só na memória da requisição.
 */
final class Cliente {

	const ESCOPOS = 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly';
	const TOKEN   = 'https://oauth2.googleapis.com/token';

	/**
	 * Token da requisição atual.
	 *
	 * @var array{token:string,expira:int}|null
	 */
	private static ?array $token = null;

	/**
	 * Requisição falsa para testes (substitui wp_remote_post).
	 *
	 * @var callable|null
	 */
	public static $simulador = null;

	/**
	 * Caminho do arquivo da chave (constante), ou vazio.
	 *
	 * @return string
	 */
	public static function arquivo(): string {
		return defined( 'CEDU_WPA_GOOGLE_KEY_FILE' ) ? (string) CEDU_WPA_GOOGLE_KEY_FILE : '';
	}

	/**
	 * Id da propriedade GA4, ou vazio.
	 *
	 * @return string
	 */
	public static function propriedade(): string {
		$id = defined( 'CEDU_WPA_GA4_PROPERTY' ) ? (string) CEDU_WPA_GA4_PROPERTY : '';
		return preg_match( '/^\d{5,15}$/', $id ) ? $id : '';
	}

	/**
	 * Site do Search Console, ou vazio.
	 *
	 * @return string
	 */
	public static function site_gsc(): string {
		$site = defined( 'CEDU_WPA_GSC_SITE' ) ? trim( (string) CEDU_WPA_GSC_SITE ) : '';
		return preg_match( '#^(sc-domain:[a-z0-9.\-]+|https?://[^\s]+/)$#i', $site ) ? $site : '';
	}

	/**
	 * Diagnóstico da configuração, item a item (nada secreto).
	 *
	 * @return array<int,array{rotulo:string,ok:bool,texto:string}>
	 */
	public static function diagnostico(): array {
		$itens   = array();
		$arquivo = self::arquivo();
		$real    = '' !== $arquivo ? realpath( $arquivo ) : false;
		$raiz    = realpath( ABSPATH );

		$itens[] = array(
			'rotulo' => __( 'Extensão OpenSSL do PHP', 'cedu-wp-analytics' ),
			'ok'     => function_exists( 'openssl_sign' ),
			'texto'  => function_exists( 'openssl_sign' ) ? __( 'disponível', 'cedu-wp-analytics' ) : __( 'ausente: peça ao servidor para ativar', 'cedu-wp-analytics' ),
		);
		$itens[] = array(
			'rotulo' => 'CEDU_WPA_GOOGLE_KEY_FILE',
			'ok'     => false !== $real && is_readable( $real ),
			'texto'  => '' === $arquivo ? __( 'constante não definida', 'cedu-wp-analytics' ) : ( false === $real ? __( 'arquivo não encontrado', 'cedu-wp-analytics' ) : ( is_readable( $real ) ? __( 'arquivo encontrado', 'cedu-wp-analytics' ) : __( 'o PHP não consegue ler o arquivo', 'cedu-wp-analytics' ) ) ),
		);
		if ( false !== $real && false !== $raiz ) {
			$dentro  = 0 === strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $raiz ) ) );
			$itens[] = array(
				'rotulo' => __( 'Chave fora da pasta pública', 'cedu-wp-analytics' ),
				'ok'     => ! $dentro,
				'texto'  => $dentro ? __( 'a chave está dentro da pasta do WordPress e pode ser baixada pela web: mova-a para fora. O painel não a usa enquanto estiver ali.', 'cedu-wp-analytics' ) : __( 'sim', 'cedu-wp-analytics' ),
			);
			$chave   = self::ler_chave();
			$itens[] = array(
				'rotulo' => __( 'Conteúdo da chave', 'cedu-wp-analytics' ),
				'ok'     => ! is_wp_error( $chave ),
				/* translators: %s: e-mail da conta de serviço. */
				'texto'  => is_wp_error( $chave ) ? $chave->get_error_message() : sprintf( __( 'conta de serviço %s', 'cedu-wp-analytics' ), $chave['client_email'] ),
			);
		}
		$itens[] = array(
			'rotulo' => 'CEDU_WPA_GA4_PROPERTY',
			'ok'     => '' !== self::propriedade(),
			/* translators: %s: id da propriedade. */
			'texto'  => '' !== self::propriedade() ? sprintf( __( 'propriedade %s', 'cedu-wp-analytics' ), self::propriedade() ) : __( 'não definida ou inválida (só números)', 'cedu-wp-analytics' ),
		);
		$itens[] = array(
			'rotulo' => 'CEDU_WPA_GSC_SITE',
			'ok'     => '' !== self::site_gsc(),
			'texto'  => '' !== self::site_gsc() ? self::site_gsc() : __( 'não definida ou inválida (sc-domain:dominio ou URL terminada em /)', 'cedu-wp-analytics' ),
		);
		return $itens;
	}

	/**
	 * Se a chave e pelo menos uma das fontes estão configuradas.
	 *
	 * @return bool
	 */
	public static function configurado(): bool {
		return ! is_wp_error( self::ler_chave() ) && ( '' !== self::propriedade() || '' !== self::site_gsc() );
	}

	/**
	 * Lê e valida a chave JSON da conta de serviço.
	 *
	 * @return array{client_email:string,private_key:string,token_uri:string}|WP_Error
	 */
	private static function ler_chave() {
		$arquivo = self::arquivo();
		$real    = '' !== $arquivo ? realpath( $arquivo ) : false;
		if ( false === $real || ! is_readable( $real ) ) {
			return new WP_Error( 'cedu_wpa_google_chave', __( 'Chave da conta de serviço não encontrada.', 'cedu-wp-analytics' ) );
		}
		$raiz = realpath( ABSPATH );
		if ( false !== $raiz && 0 === strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $raiz ) ) ) ) {
			return new WP_Error( 'cedu_wpa_google_chave', __( 'A chave está dentro da pasta pública do site.', 'cedu-wp-analytics' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- arquivo local, fora da pasta pública.
		$json = json_decode( (string) file_get_contents( $real ), true );
		if ( ! is_array( $json ) || 'service_account' !== ( $json['type'] ?? '' ) || empty( $json['client_email'] ) || empty( $json['private_key'] ) ) {
			return new WP_Error( 'cedu_wpa_google_chave', __( 'O arquivo não é uma chave JSON de conta de serviço.', 'cedu-wp-analytics' ) );
		}
		return array(
			'client_email' => sanitize_email( $json['client_email'] ),
			'private_key'  => (string) $json['private_key'],
			'token_uri'    => self::TOKEN,
		);
	}

	/**
	 * Base64 próprio de URL, sem "=".
	 *
	 * @param string $dados Dados.
	 * @return string
	 */
	private static function b64( string $dados ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- codificação exigida pelo formato JWT.
		return rtrim( strtr( base64_encode( $dados ), '+/', '-_' ), '=' );
	}

	/**
	 * Token de acesso (pede um novo se não houver ou se estiver para expirar).
	 *
	 * @return string|WP_Error
	 */
	private static function token() {
		if ( null !== self::$token && self::$token['expira'] > time() + 60 ) {
			return self::$token['token'];
		}
		$chave = self::ler_chave();
		if ( is_wp_error( $chave ) ) {
			return $chave;
		}
		$agora      = time();
		$cabeca     = self::b64(
			(string) wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		);
		$corpo      = self::b64(
			(string) wp_json_encode(
				array(
					'iss'   => $chave['client_email'],
					'scope' => self::ESCOPOS,
					'aud'   => $chave['token_uri'],
					'iat'   => $agora,
					'exp'   => $agora + HOUR_IN_SECONDS,
				)
			)
		);
		$privada    = openssl_pkey_get_private( $chave['private_key'] );
		$assinatura = '';
		if ( false === $privada || ! openssl_sign( $cabeca . '.' . $corpo, $assinatura, $privada, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'cedu_wpa_google_assinatura', __( 'Não foi possível assinar o pedido com a chave da conta de serviço.', 'cedu-wp-analytics' ) );
		}
		unset( $chave );

		$resposta = self::enviar(
			self::TOKEN,
			array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $cabeca . '.' . $corpo . '.' . self::b64( $assinatura ),
			),
			''
		);
		if ( is_wp_error( $resposta ) ) {
			return $resposta;
		}
		if ( empty( $resposta['access_token'] ) ) {
			return new WP_Error( 'cedu_wpa_google_token', __( 'O Google não devolveu um token de acesso.', 'cedu-wp-analytics' ) );
		}
		self::$token = array(
			'token'  => (string) $resposta['access_token'],
			'expira' => $agora + (int) ( $resposta['expires_in'] ?? 3600 ),
		);
		return self::$token['token'];
	}

	/**
	 * Envia um POST e devolve o JSON da resposta.
	 *
	 * @param string $url   Endereço (só do Google).
	 * @param array  $dados Corpo.
	 * @param string $token Token Bearer; vazio = formulário (pedido de token).
	 * @return array|WP_Error
	 */
	private static function enviar( string $url, array $dados, string $token ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( ! preg_match( '/(^|\.)googleapis\.com$/', $host ) ) {
			return new WP_Error( 'cedu_wpa_google_url', __( 'Endereço fora das APIs do Google.', 'cedu-wp-analytics' ) );
		}
		$args     = array(
			'timeout' => 30,
			'headers' => '' === $token
				? array( 'Content-Type' => 'application/x-www-form-urlencoded' )
				: array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
			'body'    => '' === $token ? $dados : wp_json_encode( $dados ),
		);
		$resposta = is_callable( self::$simulador ) ? call_user_func( self::$simulador, $url, $args ) : wp_remote_post( $url, $args );
		if ( is_wp_error( $resposta ) ) {
			return new WP_Error( 'cedu_wpa_google_rede', __( 'Falha de rede ao falar com o Google:', 'cedu-wp-analytics' ) . ' ' . $resposta->get_error_message() );
		}
		$codigo = (int) wp_remote_retrieve_response_code( $resposta );
		$json   = json_decode( (string) wp_remote_retrieve_body( $resposta ), true );
		if ( $codigo < 200 || $codigo >= 300 ) {
			$msg = is_array( $json ) ? (string) ( $json['error']['message'] ?? $json['error_description'] ?? $json['error'] ?? '' ) : '';
			/* translators: 1: código HTTP, 2: mensagem do Google. */
			return new WP_Error( 'cedu_wpa_google_http', sprintf( __( 'O Google respondeu %1$d: %2$s', 'cedu-wp-analytics' ), $codigo, mb_substr( wp_strip_all_tags( $msg ), 0, 300 ) ) );
		}
		return is_array( $json ) ? $json : array();
	}

	/**
	 * POST autenticado numa API do Google.
	 *
	 * @param string $url   Endereço.
	 * @param array  $dados Corpo JSON.
	 * @return array|WP_Error
	 */
	public static function post( string $url, array $dados ) {
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		return self::enviar( $url, $dados, $token );
	}

	/**
	 * Esquece o token (testes).
	 *
	 * @return void
	 */
	public static function esquecer(): void {
		self::$token = null;
	}
}
