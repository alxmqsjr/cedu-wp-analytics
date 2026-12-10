<?php
/**
 * Leitura do Wordfence (só leitura; o IP nunca é selecionado).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fotos;

/**
 * Logins e bloqueios do Wordfence, com agregados diários guardados em cedu_wpa_fotos.
 *
 * O Wordfence guarda os logins por poucos dias e os bloqueios por 30; o agregado (só contagens) fica para o histórico.
 */
final class Wordfence {

	/**
	 * Tabela com prefixo.
	 *
	 * @param string $nome Nome sem prefixo.
	 * @return string
	 */
	private static function tabela( string $nome ): string {
		global $wpdb;
		return $wpdb->prefix . $nome;
	}

	/**
	 * Se as tabelas de login do Wordfence existem.
	 *
	 * @return bool
	 */
	public static function disponivel(): bool {
		return Downloads::existe( self::tabela( 'wflogins' ) );
	}

	/**
	 * Se o plugin está ativo (as tabelas podem ter ficado de uma instalação antiga).
	 *
	 * @return bool
	 */
	public static function ativo(): bool {
		return defined( 'WORDFENCE_VERSION' );
	}

	/**
	 * Logins por dia, do registro do Wordfence.
	 *
	 * @return array<int,array{dia:string,ok:int,falha:int,usuario_valido:int}>
	 */
	public static function logins_por_dia(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela do Wordfence, só leitura.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE(FROM_UNIXTIME(ctime)) dia, SUM(action = 'loginOK') ok, SUM(fail = 1) falha, SUM(action = 'loginFailValidUsername') usuario_valido FROM %i GROUP BY dia ORDER BY dia", self::tabela( 'wflogins' ) ), ARRAY_A );
	}

	/**
	 * Nomes de usuário mais tentados em logins com falha, e se existem no site.
	 *
	 * @param int $limite Máximo.
	 * @return array<int,array{nome:string,tentativas:int,existe:bool}>
	 */
	public static function mais_tentados( int $limite = 10 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela do Wordfence, só leitura.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT username nome, COUNT(*) tentativas FROM %i WHERE fail = 1 GROUP BY username ORDER BY tentativas DESC LIMIT %d', self::tabela( 'wflogins' ), $limite ), ARRAY_A );
		foreach ( $linhas as &$l ) {
			$l['tentativas'] = (int) $l['tentativas'];
			$usuario         = get_user_by( 'login', $l['nome'] );
			$l['existe']     = false !== $usuario || false !== get_user_by( 'email', $l['nome'] );
			// Robôs descobrem o apelido público (slug de autor) pelos arquivos de autor e pela REST /wp/v2/users.
			$l['apelido'] = ! $l['existe'] && (bool) get_user_by( 'slug', $l['nome'] );
		}
		unset( $l );
		return $linhas;
	}

	/**
	 * Bloqueios por tipo e por país (até 30 dias).
	 *
	 * @return array{tipos:array,paises:array,total:int}
	 */
	public static function bloqueios(): array {
		global $wpdb;
		$tabela = self::tabela( 'wfblockediplog' );
		if ( ! Downloads::existe( $tabela ) ) {
			return array(
				'tipos'  => array(),
				'paises' => array(),
				'total'  => 0,
			);
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela do Wordfence, só leitura.
		$tipos  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT blockType chave, SUM(blockCount) n FROM %i GROUP BY blockType ORDER BY n DESC', $tabela ), ARRAY_A );
		$paises = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT countryCode chave, SUM(blockCount) n FROM %i GROUP BY countryCode ORDER BY n DESC LIMIT 10', $tabela ), ARRAY_A );
		// phpcs:enable
		return array(
			'tipos'  => $tipos,
			'paises' => $paises,
			'total'  => (int) array_sum( array_column( $tipos, 'n' ) ),
		);
	}

	/**
	 * Alertas abertos da varredura do Wordfence, por tipo (sem o detalhe, que pode citar usuários).
	 *
	 * @return array<int,array{chave:string,n:int,gravidade:int}>
	 */
	public static function alertas_abertos(): array {
		global $wpdb;
		$tabela = self::tabela( 'wfissues' );
		if ( ! Downloads::existe( $tabela ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela do Wordfence, só leitura.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT type chave, COUNT(*) n, MAX(severity) gravidade FROM %i WHERE status = 'new' GROUP BY type ORDER BY gravidade DESC, n DESC", $tabela ), ARRAY_A );
	}

	/**
	 * Guarda o agregado diário dos logins do Wordfence (evento diário).
	 *
	 * @return void
	 */
	public static function guardar_agregados(): void {
		if ( ! self::disponivel() ) {
			return;
		}
		foreach ( self::logins_por_dia() as $d ) {
			if ( wp_date( 'Y-m-d' ) === $d['dia'] ) {
				continue; // O dia de hoje ainda não acabou.
			}
			Fotos::gravar(
				'wf_login',
				array(
					'ok'    => (int) $d['ok'],
					'falha' => (int) $d['falha'],
				),
				$d['dia']
			);
		}
		$b = self::bloqueios();
		if ( $b['total'] ) {
			$valores = array();
			foreach ( $b['tipos'] as $t ) {
				$valores[ $t['chave'] ] = (int) $t['n'];
			}
			Fotos::gravar( 'wf_bloqueios_30d', $valores );
		}
	}
}
