<?php
/**
 * Instituições da Rede (CPT organizacao): localização, tipo e casamento.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;

/**
 * Índice em memória das instituições, montado uma vez por reconstrução.
 */
final class Instituicoes {

	/**
	 * Instituições por id.
	 *
	 * @var array<int,array>|null
	 */
	private static ?array $por_id = null;

	/**
	 * Mapas de casamento: inep, cnpj, nome+ibge e autor.
	 *
	 * @var array<string,array>
	 */
	private static array $mapas = array();

	/**
	 * Carrega as instituições.
	 *
	 * @return void
	 */
	private static function carregar(): void {
		if ( null !== self::$por_id ) {
			return;
		}
		self::$por_id = array();
		self::$mapas  = array(
			'inep'    => array(),
			'cnpj'    => array(),
			'nome'    => array(),
			'autor'   => array(),
			'autores' => array(),
		);

		if ( ! post_type_exists( 'organizacao' ) ) {
			return;
		}

		// Só as colunas usadas (sem o conteúdo) e as metas em lote: duas consultas para todas as instituições.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- leitura em lote; WP_Query traria o conteúdo de cada post.
		$posts = (array) $wpdb->get_results( "SELECT ID, post_title, post_status, post_author, post_date FROM {$wpdb->posts} WHERE post_type = 'organizacao' AND post_status IN ('publish','private','pending','draft') ORDER BY post_date ASC, ID ASC" );

		// Só as metas usadas (as instituições têm ~28 metas cada; aqui entram ~6). Vale a primeira, como em get_post_meta( ..., true ).
		$metas = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- leitura em lote.
		$linhas = (array) $wpdb->get_results( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = 'organizacao' AND m.meta_key IN ('estado','cidade','geolocalizacao','inep','inep_code','cnpj','institution_type','accept_project','table_name','creation_date') ORDER BY m.meta_id ASC" );
		foreach ( $linhas as $l ) {
			if ( ! isset( $metas[ (int) $l->post_id ][ $l->meta_key ] ) ) {
				$metas[ (int) $l->post_id ][ $l->meta_key ] = maybe_unserialize( $l->meta_value );
			}
		}
		unset( $linhas );

		foreach ( $posts as $post ) {
			$id     = (int) $post->ID;
			$meta   = static function ( string $chave ) use ( $metas, $id ) {
				return $metas[ $id ][ $chave ] ?? '';
			};
			$uf     = Municipios::uf( (string) $meta( 'estado' ) );
			$cidade = trim( (string) $meta( 'cidade' ) );
			$local  = null;
			$origem = '';

			if ( $uf && '' !== $cidade && ! ctype_digit( $cidade ) ) {
				$local  = Municipios::localizar( $cidade, $uf );
				$origem = 'organizacao';
			}
			if ( ! $local ) {
				$ponto = self::ponto( $meta( 'geolocalizacao' ) );
				if ( $ponto ) {
					$achado = Municipios::mais_proximo( $ponto[1], $ponto[0] );
					if ( $achado ) {
						$local  = $achado;
						$origem = 'coordenada';
					}
				}
			}

			$inep = preg_replace( '/\D+/', '', (string) ( $meta( 'inep' ) ? $meta( 'inep' ) : $meta( 'inep_code' ) ) );
			$cnpj = preg_replace( '/\D+/', '', (string) $meta( 'cnpj' ) );

			$dados = array(
				'id'        => $id,
				'nome'      => html_entity_decode( (string) $post->post_title, ENT_QUOTES, 'UTF-8' ),
				'tipo'      => Perfil::proponente( (string) $meta( 'institution_type' ) ),
				'uf'        => $local ? $local['uf'] : ( $uf ? $uf : null ),
				'municipio' => $local ? $local['nome'] : ( '' !== $cidade && ! ctype_digit( $cidade ) ? $cidade : null ),
				'ibge'      => $local ? $local['ibge'] : null,
				'origem'    => $local ? $origem : ( $uf ? 'organizacao' : '' ),
				'regiao'    => $local ? Municipios::regiao( $local['uf'] ) : ( $uf ? Municipios::regiao( $uf ) : null ),
				'status'    => (string) $post->post_status,
				'criada'    => self::data_criacao( (string) $meta( 'creation_date' ), $post ),
				'autor'     => (int) $post->post_author,
				'inep'      => strlen( $inep ) >= 6,
				'cnpj'      => strlen( $cnpj ) === 14,
				'codigos'   => self::codigos( $inep, $cnpj ),
				'app'       => 'yes' === $meta( 'accept_project' ),
				'ponto'     => null !== self::ponto( $meta( 'geolocalizacao' ) ),
				'legada'    => '' !== (string) $meta( 'table_name' ),
			);

			self::$por_id[ $id ] = $dados;

			// Os mapas guardam a instituição mais recente para cada chave (a consulta vem em ordem de data).
			if ( strlen( $inep ) >= 6 ) {
				self::$mapas['inep'][ $inep ] = $id;
			}
			if ( strlen( $cnpj ) === 14 ) {
				self::$mapas['cnpj'][ $cnpj ] = $id;
			}
			if ( $dados['ibge'] ) {
				self::$mapas['nome'][ Municipios::normalizar( $dados['nome'] ) . '|' . $dados['ibge'] ] = $id;
			}
			if ( $post->post_author ) {
				self::$mapas['autor'][ (int) $post->post_author ]     = $id;
				self::$mapas['autores'][ (int) $post->post_author ][] = $id;
			}
		}
	}

	/**
	 * Data de criação: a do sistema antigo para as instituições migradas, senão a do post.
	 *
	 * @param string $antiga Meta creation_date (sistema antigo).
	 * @param object $post   Linha do post (post_date).
	 * @return string|null Y-m-d H:i:s.
	 */
	private static function data_criacao( string $antiga, object $post ): ?string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', $antiga, $m ) ) {
			return $m[0];
		}
		return $post->post_date ? (string) $post->post_date : null;
	}

	/**
	 * INEP e CNPJ completos (8 e 14 dígitos), para comparar com os do Moodle.
	 *
	 * @param string $inep INEP como digitado.
	 * @param string $cnpj CNPJ como digitado.
	 * @return string[]
	 */
	public static function codigos( string $inep, string $cnpj ): array {
		$inep = (string) preg_replace( '/\D+/', '', $inep );
		$cnpj = (string) preg_replace( '/\D+/', '', $cnpj );
		return array_merge( 8 === strlen( $inep ) ? array( $inep ) : array(), 14 === strlen( $cnpj ) ? array( $cnpj ) : array() );
	}

	/**
	 * Todas as instituições (publicadas, privadas, pendentes e rascunhos).
	 *
	 * @return array<int,array>
	 */
	public static function todas(): array {
		self::carregar();
		return self::$por_id;
	}

	/**
	 * Todas as instituições de um autor (um usuário pode ter várias).
	 *
	 * @param int $autor Id do usuário.
	 * @return array<int,array>
	 */
	public static function do_autor_todas( int $autor ): array {
		self::carregar();
		$saida = array();
		foreach ( self::$mapas['autores'][ $autor ] ?? array() as $id ) {
			$saida[] = self::$por_id[ $id ];
		}
		return $saida;
	}

	/**
	 * Dados de uma instituição.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function get( int $id ): ?array {
		self::carregar();
		return self::$por_id[ $id ] ?? null;
	}

	/**
	 * Instituição mais recente de um autor.
	 *
	 * @param int $autor Id do usuário.
	 * @return array|null
	 */
	public static function do_autor( int $autor ): ?array {
		self::carregar();
		$id = self::$mapas['autor'][ $autor ] ?? 0;
		return $id ? self::$por_id[ $id ] : null;
	}

	/**
	 * Casa uma inscrição com uma instituição, em cascata: INEP, CNPJ, nome + município.
	 *
	 * @param string   $inep INEP.
	 * @param string   $cnpj CNPJ.
	 * @param string   $nome Nome da instituição.
	 * @param int|null $ibge Código IBGE do município.
	 * @return array{0:int,1:string}|null Id e método.
	 */
	public static function casar( string $inep, string $cnpj, string $nome, ?int $ibge ): ?array {
		self::carregar();
		$inep = preg_replace( '/\D+/', '', $inep );
		$cnpj = preg_replace( '/\D+/', '', $cnpj );
		if ( strlen( $inep ) >= 6 && isset( self::$mapas['inep'][ $inep ] ) ) {
			return array( self::$mapas['inep'][ $inep ], 'inep' );
		}
		if ( strlen( $cnpj ) === 14 && isset( self::$mapas['cnpj'][ $cnpj ] ) ) {
			return array( self::$mapas['cnpj'][ $cnpj ], 'cnpj' );
		}
		$chave = Municipios::normalizar( $nome ) . '|' . $ibge;
		if ( $ibge && '' !== trim( $nome ) && isset( self::$mapas['nome'][ $chave ] ) ) {
			return array( self::$mapas['nome'][ $chave ], 'nome_municipio' );
		}
		return null;
	}

	/**
	 * Lê um ponto GeoJSON (às vezes com barras de escape a mais).
	 *
	 * @param mixed $valor Meta geolocalizacao.
	 * @return array{0:float,1:float}|null Longitude e latitude.
	 */
	public static function ponto( $valor ): ?array {
		if ( ! is_string( $valor ) || '' === $valor ) {
			return null;
		}
		if ( preg_match( '/coordinates\W+\[\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)/', $valor, $m ) ) {
			$lng = (float) $m[1];
			// Algumas coordenadas antigas vêm em 0–360 graus (ex.: 311,2 = −48,8).
			if ( $lng > 180 ) {
				$lng -= 360;
			}
			return array( $lng, (float) $m[2] );
		}
		return null;
	}
}
