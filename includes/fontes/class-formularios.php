<?php
/**
 * Fonte: mensagens de formulários (Flamingo/Contact Form 7 e banco do WPForms) e falhas de e-mail (WP Mail SMTP).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

/**
 * Só leitura. O Flamingo guarda cada mensagem do Contact Form 7 como post (flamingo_inbound), com o
 * formulário no termo do canal; o complemento de banco do WPForms grava na tabela wpforms_db.
 */
final class Formularios {

	/** Dias sem mensagem para um formulário ser considerado parado. */
	const DIAS_PARADO = 90;

	/**
	 * Tabela do complemento de banco do WPForms.
	 *
	 * @return string
	 */
	public static function tabela_wpforms(): string {
		global $wpdb;
		return $wpdb->prefix . 'wpforms_db';
	}

	/**
	 * Tabela de eventos de depuração do WP Mail SMTP.
	 *
	 * @return string
	 */
	public static function tabela_smtp(): string {
		global $wpdb;
		return $wpdb->prefix . 'wpmailsmtp_debug_events';
	}

	/**
	 * Se há mensagens do Flamingo no banco (mesmo com o plugin desativado).
	 *
	 * @return bool
	 */
	public static function flamingo(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- existência de registros.
		return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->posts} WHERE post_type = 'flamingo_inbound' LIMIT 1" );
	}

	/**
	 * Se o complemento de banco do WPForms existe.
	 *
	 * @return bool
	 */
	public static function wpforms(): bool {
		return Downloads::existe( self::tabela_wpforms() );
	}

	/**
	 * Se o WP Mail SMTP tem registro de eventos.
	 *
	 * @return bool
	 */
	public static function smtp(): bool {
		return Downloads::existe( self::tabela_smtp() );
	}

	/**
	 * Se há alguma fonte de formulários.
	 *
	 * @return bool
	 */
	public static function disponivel(): bool {
		return self::flamingo() || self::wpforms() || post_type_exists( 'wpcf7_contact_form' );
	}

	/**
	 * Situações do envio no Flamingo, legíveis.
	 *
	 * @return array<string,string>
	 */
	public static function situacoes(): array {
		return array(
			'mail_sent'   => __( 'E-mail enviado', 'cedu-wp-analytics' ),
			'mail_failed' => __( 'E-mail falhou', 'cedu-wp-analytics' ),
			'spam'        => __( 'Spam', 'cedu-wp-analytics' ),
			''            => __( 'Sem registro', 'cedu-wp-analytics' ),
		);
	}

	/**
	 * Todas as mensagens, das duas fontes, já normalizadas.
	 *
	 * @return array<int,array{id:string,data:string,origem:string,formulario:string,situacao:string,assunto:string,nome:string,email:string,link:string}>
	 */
	public static function mensagens(): array {
		global $wpdb;
		$linhas     = array();
		$situacoes  = self::situacoes();
		$decodifica = static function ( $texto ): string {
			return html_entity_decode( (string) $texto, ENT_QUOTES, 'UTF-8' );
		};

		if ( self::flamingo() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- metas de muitos posts de uma vez.
			$flamingo = (array) $wpdb->get_results(
				"SELECT p.ID id, p.post_date data, p.post_status status,
				(SELECT t.name FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id AND x.taxonomy = 'flamingo_inbound_channel' JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE r.object_id = p.ID LIMIT 1) formulario,
				(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_submission_status' LIMIT 1) situacao,
				(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_subject' LIMIT 1) assunto,
				(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_from_name' LIMIT 1) nome,
				(SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = p.ID AND meta_key = '_from_email' LIMIT 1) email
				FROM {$wpdb->posts} p WHERE p.post_type = 'flamingo_inbound' AND p.post_status IN ('publish','flamingo-spam')",
				ARRAY_A
			);
			foreach ( $flamingo as $m ) {
				$situacao = 'flamingo-spam' === $m['status'] ? 'spam' : (string) $m['situacao'];
				$linhas[] = array(
					'id'         => 'f' . $m['id'],
					'data'       => (string) $m['data'],
					'origem'     => 'Contact Form 7',
					'formulario' => '' !== (string) $m['formulario'] ? $decodifica( $m['formulario'] ) : __( '(sem formulário)', 'cedu-wp-analytics' ),
					'situacao'   => $situacoes[ $situacao ] ?? $situacao,
					'assunto'    => $decodifica( $m['assunto'] ),
					'nome'       => $decodifica( $m['nome'] ),
					'email'      => (string) $m['email'],
					'link'       => admin_url( 'admin.php?page=flamingo_inbound&post=' . (int) $m['id'] . '&action=edit' ),
				);
			}
		}

		if ( self::wpforms() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela de outro plugin.
			$wpforms = (array) $wpdb->get_results( $wpdb->prepare( "SELECT d.form_id id, d.form_post_id form, d.form_value valor, d.form_date data, p.post_title titulo FROM %i d LEFT JOIN {$wpdb->posts} p ON p.ID = d.form_post_id", self::tabela_wpforms() ), ARRAY_A );
			foreach ( $wpforms as $m ) {
				$campos               = maybe_unserialize( (string) $m['valor'] );
				list( $nome, $email ) = self::nome_email( is_array( $campos ) ? $campos : array() );
				$linhas[]             = array(
					'id'         => 'w' . $m['id'],
					'data'       => (string) $m['data'],
					'origem'     => 'WPForms',
					'formulario' => '' !== (string) $m['titulo'] ? $decodifica( $m['titulo'] ) : sprintf( /* translators: %d: id do formulário. */ __( 'Formulário removido (#%d)', 'cedu-wp-analytics' ), (int) $m['form'] ),
					'situacao'   => $situacoes[''],
					'assunto'    => '',
					'nome'       => $nome,
					'email'      => $email,
					'link'       => '',
				);
			}
		}

		return $linhas;
	}

	/**
	 * Nome e e-mail de uma resposta do WPForms: o primeiro campo com cara de e-mail e o primeiro "nome".
	 *
	 * @param array $campos Rótulo => valor.
	 * @return array{0:string,1:string}
	 */
	private static function nome_email( array $campos ): array {
		$nome  = '';
		$email = '';
		foreach ( $campos as $rotulo => $valor ) {
			if ( ! is_scalar( $valor ) ) {
				continue;
			}
			$valor = trim( (string) $valor );
			if ( '' === $email && is_email( $valor ) ) {
				$email = $valor;
			} elseif ( '' === $nome && preg_match( '/\b(nome|name)\b/iu', (string) $rotulo ) ) {
				$nome = $valor;
			}
		}
		return array( $nome, $email );
	}

	/**
	 * Formulários existentes (Contact Form 7 e WPForms) com total de mensagens e a última.
	 *
	 * @param array $mensagens Mensagens de self::mensagens().
	 * @return array<int,array{nome:string,origem:string,total:int,ultima:string,link:string}>
	 */
	public static function formularios( array $mensagens ): array {
		$por_nome = array();
		foreach ( $mensagens as $m ) {
			$chave = $m['origem'] . '|' . $m['formulario'];
			if ( ! isset( $por_nome[ $chave ] ) ) {
				$por_nome[ $chave ] = array(
					'total'  => 0,
					'ultima' => '',
				);
			}
			++$por_nome[ $chave ]['total'];
			$por_nome[ $chave ]['ultima'] = max( $por_nome[ $chave ]['ultima'], $m['data'] );
		}

		$saida = array();
		$tipos = array(
			'wpcf7_contact_form' => array( 'Contact Form 7', 'admin.php?page=wpcf7&post=%d&action=edit' ),
			'wpforms'            => array( 'WPForms', 'admin.php?page=wpforms-builder&view=fields&form_id=%d' ),
		);
		foreach ( $tipos as $tipo => $info ) {
			foreach ( get_posts(
				array(
					'post_type'      => $tipo,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'no_found_rows'  => true,
				)
			) as $form ) {
				$nome    = html_entity_decode( $form->post_title, ENT_QUOTES, 'UTF-8' );
				$dados   = $por_nome[ $info[0] . '|' . $nome ] ?? array(
					'total'  => 0,
					'ultima' => '',
				);
				$saida[] = array(
					'nome'   => $nome,
					'origem' => $info[0],
					'total'  => $dados['total'],
					'ultima' => $dados['ultima'],
					'link'   => admin_url( sprintf( $info[1], $form->ID ) ),
				);
			}
		}
		return $saida;
	}

	/**
	 * Falhas de envio registradas pelo WP Mail SMTP.
	 *
	 * @param int $dias   Dias.
	 * @param int $limite Quantas trazer.
	 * @return array{total:int,ultimas:array<int,array{data:string,texto:string}>}
	 */
	public static function falhas_email( int $dias, int $limite = 5 ): array {
		global $wpdb;
		if ( ! self::smtp() ) {
			return array(
				'total'   => 0,
				'ultimas' => array(),
			);
		}
		// Tipo 0 = erro de envio no WP Mail SMTP.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela de outro plugin.
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE event_type = 0 AND created_at >= NOW() - INTERVAL %d DAY', self::tabela_smtp(), $dias ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- idem.
		$linhas  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT created_at data, content texto FROM %i WHERE event_type = 0 ORDER BY id DESC LIMIT %d', self::tabela_smtp(), $limite ), ARRAY_A );
		$ultimas = array();
		foreach ( $linhas as $l ) {
			$ultimas[] = array(
				'data'  => (string) $l['data'],
				'texto' => wp_html_excerpt( wp_strip_all_tags( (string) $l['texto'] ), 180, '…' ),
			);
		}
		return compact( 'total', 'ultimas' );
	}
}
