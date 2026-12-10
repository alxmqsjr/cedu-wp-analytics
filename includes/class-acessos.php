<?php
/**
 * Registro do último login de cada usuário.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Guarda só a data do último login (usermeta cedu_wpa_ultimo_login), sem IP nem histórico.
 *
 * Na instalação, a data é copiada do Wordfence Login Security (wfls-last-login), quando existe,
 * para o painel já ter dados desde o início desse registro.
 */
final class Acessos {

	const META         = 'cedu_wpa_ultimo_login';
	const OPCAO_DESDE  = 'cedu_wpa_logins_desde';
	const META_SEMENTE = 'wfls-last-login';

	/**
	 * Liga o registro.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_action( 'wp_login', array( self::class, 'ao_logar' ), 10, 2 );
	}

	/**
	 * Grava a data do login.
	 *
	 * @param string   $login   Login.
	 * @param \WP_User $usuario Usuário.
	 * @return void
	 */
	public static function ao_logar( $login, $usuario = null ): void {
		unset( $login );
		if ( $usuario instanceof \WP_User ) {
			update_user_meta( $usuario->ID, self::META, time() );
		}
	}

	/**
	 * Copia as datas do Wordfence para quem ainda não tem registro próprio (uma vez, na instalação).
	 *
	 * @return int Usuários com a data copiada.
	 */
	public static function semear(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- leitura única na instalação.
		$linhas = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT w.user_id, w.meta_value FROM {$wpdb->usermeta} w
				LEFT JOIN {$wpdb->usermeta} p ON p.user_id = w.user_id AND p.meta_key = %s
				WHERE w.meta_key = %s AND p.umeta_id IS NULL",
				self::META,
				self::META_SEMENTE
			)
		);

		$total = 0;
		$menor = 0;
		foreach ( (array) $linhas as $linha ) {
			$quando = (int) $linha->meta_value;
			if ( $quando > 0 ) {
				update_user_meta( (int) $linha->user_id, self::META, $quando );
				$menor = $menor ? min( $menor, $quando ) : $quando;
				++$total;
			}
		}

		if ( ! get_option( self::OPCAO_DESDE ) ) {
			update_option( self::OPCAO_DESDE, $menor ? $menor : time(), false );
		}
		return $total;
	}

	/**
	 * Desde quando há registro de login (timestamp).
	 *
	 * @return int
	 */
	public static function desde(): int {
		return (int) get_option( self::OPCAO_DESDE, 0 );
	}
}
