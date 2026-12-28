<?php
/**
 * Fonte: usuários do site.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Acessos;

/**
 * Uma linha por usuário, com papel, cadastro, último login e os dados que o perfil do site acrescenta
 * (cargo, vínculos com instituições, contato), pelo filtro cedu_wpa_usuario_extras.
 */
final class Usuarios {

	/**
	 * Situações de acesso.
	 */
	const ATIVO_90  = 'ativo_90';
	const ATIVO_12M = 'ativo_12m';
	const INATIVO   = 'inativo';
	const SEM_DATA  = 'sem_registro';
	const NUNCA     = 'nunca';

	/**
	 * Linhas carregadas nesta requisição.
	 *
	 * @var array<int,array>|null
	 */
	private static ?array $linhas = null;

	/**
	 * Rótulos das situações.
	 *
	 * @return array<string,string>
	 */
	public static function situacoes(): array {
		$desde = Acessos::desde();
		return array(
			self::ATIVO_90  => __( 'Entrou nos últimos 90 dias', 'cedu-wp-analytics' ),
			self::ATIVO_12M => __( 'Entrou nos últimos 12 meses', 'cedu-wp-analytics' ),
			self::INATIVO   => __( 'Sem entrar há mais de 12 meses', 'cedu-wp-analytics' ),
			/* translators: %s: data em que o registro de login começou. */
			self::SEM_DATA  => $desde ? sprintf( __( 'Sem login registrado desde %s', 'cedu-wp-analytics' ), wp_date( 'd/m/Y', $desde ) ) : __( 'Sem login registrado', 'cedu-wp-analytics' ),
			self::NUNCA     => __( 'Nunca entrou (aproximado)', 'cedu-wp-analytics' ),
		);
	}

	/**
	 * Nome legível de um papel.
	 *
	 * @param string $papel Papel.
	 * @return string
	 */
	public static function rotulo_papel( string $papel ): string {
		$nomes = wp_roles()->role_names;
		return isset( $nomes[ $papel ] ) ? translate_user_role( $nomes[ $papel ] ) : $papel;
	}

	/**
	 * Selo de quem tem matrícula em algum curso.
	 *
	 * @param array $usuario Linha de linhas().
	 * @return string "Matriculado", "Certificado" ou vazio.
	 */
	public static function selo_curso( array $usuario ): string {
		if ( ! $usuario['cursos'] ) {
			return '';
		}
		return $usuario['certificados'] ? __( 'Certificado', 'cedu-wp-analytics' ) : __( 'Matriculado', 'cedu-wp-analytics' );
	}

	/**
	 * Opções de filtro do selo.
	 *
	 * @return array<string,string>
	 */
	public static function opcoes_curso(): array {
		return array(
			__( 'Matriculado', 'cedu-wp-analytics' ) => __( 'Matriculado, sem certificado', 'cedu-wp-analytics' ),
			__( 'Certificado', 'cedu-wp-analytics' ) => __( 'Com certificado', 'cedu-wp-analytics' ),
		);
	}

	/**
	 * Todos os usuários.
	 *
	 * @return array<int,array>
	 */
	public static function linhas(): array {
		if ( null !== self::$linhas ) {
			return self::$linhas;
		}

		$agora    = time();
		$usuarios = get_users(
			array(
				'fields'  => 'all_with_meta',
				'orderby' => 'ID',
			)
		);

		self::$linhas = array();
		foreach ( $usuarios as $u ) {
			$ultimo = (int) get_user_meta( $u->ID, Acessos::META, true );
			$sessao = '' !== get_user_meta( $u->ID, 'session_tokens', true );

			if ( $ultimo ) {
				$dias     = ( $agora - $ultimo ) / DAY_IN_SECONDS;
				$situacao = $dias <= 90 ? self::ATIVO_90 : ( $dias <= 365 ? self::ATIVO_12M : self::INATIVO );
			} else {
				$situacao = $sessao ? self::SEM_DATA : self::NUNCA;
			}

			$papeis = array_map( array( self::class, 'rotulo_papel' ), (array) $u->roles );

			$linha = array(
				'id'           => (int) $u->ID,
				'papel'        => $papeis ? implode( ' | ', $papeis ) : __( '(sem papel)', 'cedu-wp-analytics' ),
				'admin'        => in_array( 'administrator', (array) $u->roles, true ),
				'cadastro'     => $u->user_registered,
				'ultimo_login' => $ultimo ? wp_date( 'Y-m-d H:i:s', $ultimo ) : null,
				'situacao'     => $situacao,
				'login'        => $u->user_login,
				'nome'         => $u->display_name,
				'email'        => $u->user_email,
				'cargo'        => '',
				'cargo_grupo'  => '',
				'telefone'     => '',
				'cpf'          => '',
				'vinculos'     => array(),
				'cursos'       => array(),
				'certificados' => 0,
			);

			/**
			 * Dados do usuário que dependem do site (cargo, contato, instituições).
			 *
			 * @param array    $extras  Chaves: cargo, cargo_grupo, telefone, cpf, vinculos (lista de
			 *                          array( nome, tipo, uf, municipio, ibge, regiao )), cursos (nomes) e
			 *                          certificados (quantidade).
			 * @param \WP_User $usuario Usuário.
			 */
			$extras = (array) apply_filters( 'cedu_wpa_usuario_extras', array(), $u );

			self::$linhas[ $linha['id'] ] = array_merge( $linha, array_intersect_key( $extras, $linha ) );
		}

		return self::$linhas;
	}

	/**
	 * Quantos administradores têm o segundo fator do Wordfence ativo.
	 *
	 * @return int[] Ids com 2FA (vazio se o Wordfence Login Security não existir).
	 */
	public static function com_2fa(): array {
		global $wpdb;
		$tabela = $wpdb->prefix . 'wfls_2fa_secrets';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela de outro plugin, só leitura.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tabela ) ) ) !== $tabela ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela de outro plugin, só leitura; só os ids.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i', $tabela ) ) );
	}
}
