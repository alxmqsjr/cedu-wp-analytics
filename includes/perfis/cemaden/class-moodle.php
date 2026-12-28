<?php
/**
 * Cliente do Moodle (EAD): lê cursos e estudantes do CEdu Moodle Analytics.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/**
 * Configuração só no wp-config.php, fora do código e do banco, numa linha que o Moodle gera pronta:
 *     define( 'CEDU_WPA_MOODLE', '...' ); // Moodle: CEdu Analytics › Configurações › Portal › Mostrar código
 *
 * O código junta o endereço do Moodle, o token do serviço web e a chave compartilhada.
 *
 * E-mail e CPF chegam só como códigos HMAC. Para reconhecer uma pessoa, o painel calcula os mesmos códigos com os
 * dados das inscrições: codigo_email() e codigo_cpf() precisam ser iguais às funções de local/portal.php do Moodle.
 */
final class Moodle {

	const CONSTANTE    = 'CEDU_WPA_MOODLE';
	const FUNCAO       = 'local_ceduanalytics_portal_export';
	const FUNCAO_ENVIO = 'local_ceduanalytics_portal_totals';
	const FORMATO      = 1;
	const VERSAO       = 1;
	const CHAVE_MINIMA = 32;

	/**
	 * Lê um código de conexão.
	 *
	 * @param string $codigo Código gerado pelo Moodle.
	 * @return array{url:string,token:string,chave:string}|null Null se ele não for válido.
	 */
	public static function decodificar( string $codigo ): ?array {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- formato do código, não ofuscação.
		$d = json_decode( (string) base64_decode( strtr( trim( $codigo ), '-_', '+/' ), true ), true );
		if ( ! is_array( $d ) || self::VERSAO !== ( $d['v'] ?? 0 ) ) {
			return null;
		}
		foreach ( array( 'url', 'token', 'key' ) as $campo ) {
			if ( ! is_string( $d[ $campo ] ?? null ) ) {
				return null;
			}
		}
		// Sem HTTPS só vale para o próprio computador.
		$partes  = wp_parse_url( $d['url'] );
		$host    = $partes['host'] ?? '';
		$esquema = $partes['scheme'] ?? '';
		$seguro  = 'https' === $esquema || ( 'http' === $esquema && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) );
		if ( '' === $host || ! $seguro || ! preg_match( '/^[a-z0-9]{32,}$/i', $d['token'] ) || strlen( $d['key'] ) < self::CHAVE_MINIMA ) {
			return null;
		}
		return array(
			'url'   => untrailingslashit( $d['url'] ),
			'token' => $d['token'],
			'chave' => $d['key'],
		);
	}

	/**
	 * Conexão definida no wp-config.php.
	 *
	 * @return array{url:string,token:string,chave:string}|null
	 */
	private static function conexao(): ?array {
		return defined( self::CONSTANTE ) ? self::decodificar( (string) constant( self::CONSTANTE ) ) : null;
	}

	/**
	 * Chave compartilhada, ou vazio.
	 *
	 * @return string
	 */
	public static function chave(): string {
		return self::conexao()['chave'] ?? '';
	}

	/**
	 * Se há uma conexão válida.
	 *
	 * @return bool
	 */
	public static function configurado(): bool {
		return null !== self::conexao();
	}

	/**
	 * Diagnóstico da configuração (nada secreto).
	 *
	 * @return array<int,array{rotulo:string,valor:string,estado:string}>
	 */
	public static function diagnostico(): array {
		$conexao = self::conexao();
		if ( $conexao ) {
			return array(
				array(
					'rotulo' => __( 'Moodle', 'cedu-wp-analytics' ),
					'valor'  => $conexao['url'],
					'estado' => 'ok',
				),
			);
		}
		$definida = defined( self::CONSTANTE );
		return array(
			array(
				'rotulo' => self::CONSTANTE,
				'valor'  => $definida ? __( 'código inválido: gere outro no Moodle e cole a linha inteira. O endereço precisa começar com https://.', 'cedu-wp-analytics' ) : __( 'não definida', 'cedu-wp-analytics' ),
				'estado' => $definida ? 'alerta' : 'info',
			),
		);
	}

	/**
	 * Código de um e-mail.
	 *
	 * @param string $email E-mail.
	 * @param string $chave Chave compartilhada.
	 * @return string Vazio se não for um e-mail.
	 */
	public static function codigo_email( string $email, string $chave ): string {
		$email = mb_strtolower( trim( $email ), 'UTF-8' );
		return strpos( $email, '@' ) ? hash_hmac( 'sha256', 'email:' . $email, $chave ) : '';
	}

	/**
	 * Código de um CPF.
	 *
	 * @param string $cpf   CPF, com ou sem pontuação.
	 * @param string $chave Chave compartilhada.
	 * @return string Vazio se o CPF não for válido.
	 */
	public static function codigo_cpf( string $cpf, string $chave ): string {
		$cpf = (string) preg_replace( '/\D/', '', $cpf );
		if ( 11 !== strlen( $cpf ) || preg_match( '/^(\d)\1+$/', $cpf ) ) {
			return '';
		}
		foreach ( array( 9, 10 ) as $n ) {
			$soma = 0;
			for ( $i = 0; $i < $n; $i++ ) {
				$soma += (int) $cpf[ $i ] * ( $n + 1 - $i );
			}
			if ( (int) $cpf[ $n ] !== $soma * 10 % 11 % 10 ) {
				return '';
			}
		}
		return hash_hmac( 'sha256', 'cpf:' . $cpf, $chave );
	}

	/**
	 * Chama uma função do serviço web.
	 *
	 * @param string $funcao     Nome da função.
	 * @param array  $parametros Parâmetros.
	 * @return mixed|WP_Error Resposta decodificada.
	 */
	private static function chamar( string $funcao, array $parametros = array() ) {
		$conexao = self::conexao();
		if ( ! $conexao ) {
			return new WP_Error( 'cedu_wpa_moodle_config', __( 'A conexão com o Moodle não está configurada.', 'cedu-wp-analytics' ) );
		}
		// O token vai no corpo, não no endereço, para não ficar nos logs do servidor.
		$resposta = wp_remote_post(
			$conexao['url'] . '/webservice/rest/server.php',
			array(
				'timeout'     => 60,
				'redirection' => 0,
				'body'        => array(
					'wstoken'            => $conexao['token'],
					'wsfunction'         => $funcao,
					'moodlewsrestformat' => 'json',
				) + $parametros,
			)
		);
		if ( is_wp_error( $resposta ) ) {
			return new WP_Error( 'cedu_wpa_moodle_rede', __( 'Falha de rede ao falar com o Moodle:', 'cedu-wp-analytics' ) . ' ' . $resposta->get_error_message() );
		}
		$codigo = (int) wp_remote_retrieve_response_code( $resposta );
		$json   = json_decode( (string) wp_remote_retrieve_body( $resposta ), true );
		// O Moodle devolve os próprios erros com código 200.
		if ( isset( $json['exception'] ) ) {
			return new WP_Error( 'cedu_wpa_moodle_recusa', __( 'O Moodle recusou o pedido:', 'cedu-wp-analytics' ) . ' ' . mb_substr( wp_strip_all_tags( (string) ( $json['message'] ?? '' ) ), 0, 300 ) );
		}
		if ( 200 !== $codigo || null === $json ) {
			/* translators: %d: código HTTP. */
			return new WP_Error( 'cedu_wpa_moodle_http', sprintf( __( 'O Moodle não respondeu como esperado (código HTTP %d).', 'cedu-wp-analytics' ), $codigo ) );
		}
		return $json;
	}

	/**
	 * Lê os cursos e os estudantes.
	 *
	 * @return array{courses:array,students:array}|WP_Error
	 */
	public static function ler() {
		$json = self::chamar( self::FUNCAO );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		if ( self::FORMATO !== (int) ( $json['format'] ?? 0 ) || ! is_array( $json['courses'] ?? null ) || ! is_array( $json['students'] ?? null ) ) {
			return new WP_Error( 'cedu_wpa_moodle_formato', __( 'O formato dos dados do Moodle não é o esperado: as versões dos dois plugins não combinam.', 'cedu-wp-analytics' ) );
		}
		// Uma lista vazia quase sempre é um problema do lado do Moodle, e apagaria os números guardados.
		if ( ! $json['students'] ) {
			return new WP_Error( 'cedu_wpa_moodle_vazio', __( 'O Moodle não devolveu nenhum estudante.', 'cedu-wp-analytics' ) );
		}
		return $json;
	}

	/**
	 * Envia os totais das campanhas e as inscrições dos estudantes, que o CEdu Moodle Analytics mostra na página
	 * Campanhas e no perfil de cada um. As inscrições de quem não é estudante não saem daqui.
	 *
	 * @param array $dados   Resultado do cruzamento (ver Formacao::cruzar()).
	 * @param array $pessoas Inscrições dos estudantes, com o id deles no Moodle.
	 * @return true|WP_Error
	 */
	public static function enviar( array $dados, array $pessoas ) {
		if ( ! $dados['edicoes'] ) {
			return true;
		}
		// Da mais recente para a mais antiga, como estão guardadas.
		$edicoes = array();
		foreach ( $dados['edicoes'] as $edicao => $e ) {
			$edicoes[] = array(
				'edition'       => (string) $edicao,
				'registrations' => $e['total'],
				'fromstudents'  => $e['pessoa'],
				'certified'     => $e['certificado'],
			);
		}
		$cursos = array();
		foreach ( $dados['turmas'] as $t ) {
			$cursos[] = array(
				'id'         => $t['id'],
				'students'   => $t['alunos'],
				'registered' => $t['inscritos'],
			);
		}
		// Um só campo com JSON: o tamanho não depende do max_input_vars do PHP do Moodle.
		$resposta = self::chamar(
			self::FUNCAO_ENVIO,
			array(
				'data' => (string) wp_json_encode(
					array(
						'format'        => self::FORMATO,
						'editions'      => $edicoes,
						'courses'       => $cursos,
						'registrations' => $pessoas,
					),
					JSON_INVALID_UTF8_SUBSTITUTE
				),
			)
		);
		return is_wp_error( $resposta ) ? $resposta : true;
	}
}
