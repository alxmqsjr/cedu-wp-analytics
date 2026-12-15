<?php
/**
 * Coleta diária e carga histórica do GA4 e do Search Console.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Google;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fotos;
use CeduWPA\Registros;
use WP_Error;

/**
 * Busca relatórios agregados (nada por pessoa) e guarda por dia em cedu_wpa_fotos. O painel só lê dessa tabela.
 *
 * Tipos gravados: ga4_total, ga4_mes, ga4_pagina, ga4_canal, ga4_origem, ga4_dispositivo, ga4_estado, ga4_pais,
 * ga4_cidade; gsc_total, gsc_consulta(_imp, _pos), gsc_pagina(_imp), gsc_dispositivo.
 */
final class Coleta {

	const OPCAO        = 'cedu_wpa_google_estado';
	const EVENTO_CARGA = 'cedu_wpa_google_carga';
	const MESES_GA4    = 14;
	const MESES_GSC    = 16;
	const TOPO         = 300;
	const OUTROS       = '(outros)';

	/**
	 * Relatórios do GA4: tipo => (dimensão, métricas, quantas chaves por dia).
	 */
	const GA4 = array(
		'ga4_total'       => array( '', array( 'activeUsers', 'newUsers', 'sessions', 'engagedSessions', 'screenPageViews' ), 0 ),
		'ga4_pagina'      => array( 'pagePath', array( 'screenPageViews' ), self::TOPO ),
		'ga4_canal'       => array( 'sessionDefaultChannelGroup', array( 'sessions' ), 30 ),
		'ga4_origem'      => array( 'sessionSource', array( 'sessions' ), 50 ),
		'ga4_dispositivo' => array( 'deviceCategory', array( 'sessions' ), 10 ),
		'ga4_estado'      => array( 'region', array( 'sessions' ), 40 ),
		'ga4_pais'        => array( 'country', array( 'sessions' ), 30 ),
		'ga4_cidade'      => array( 'city', array( 'sessions' ), 100 ),
	);

	/**
	 * Nomes curtos das métricas de total.
	 */
	const METRICAS = array(
		'activeUsers'     => 'usuarios',
		'newUsers'        => 'novos',
		'sessions'        => 'sessoes',
		'engagedSessions' => 'engajadas',
		'screenPageViews' => 'visualizacoes',
	);

	/**
	 * Estado da coleta.
	 *
	 * @return array{ultima:int,erros:array,carga:string,carga_feita:bool,teste:array}
	 */
	public static function estado(): array {
		$e = get_option( self::OPCAO, array() );
		return wp_parse_args(
			is_array( $e ) ? $e : array(),
			array(
				'ultima'      => 0,
				'erros'       => array(),
				'carga'       => '',
				'carga_feita' => false,
				'teste'       => array(),
			)
		);
	}

	/**
	 * Grava o estado.
	 *
	 * @param array $estado Estado.
	 * @return void
	 */
	private static function salvar( array $estado ): void {
		update_option( self::OPCAO, $estado, false );
	}

	/**
	 * Fica só com as N maiores chaves de cada dia; o resto vira "(outros)".
	 *
	 * @param array<string,array<string,int>> $por_dia Dia => (chave => valor).
	 * @param int                             $n       Quantas chaves.
	 * @return array<string,array<string,int>>
	 */
	private static function topo( array $por_dia, int $n ): array {
		foreach ( $por_dia as $dia => $valores ) {
			arsort( $valores );
			if ( $n > 0 && count( $valores ) > $n ) {
				$resto                   = array_sum( array_slice( $valores, $n ) );
				$valores                 = array_slice( $valores, 0, $n, true );
				$valores[ self::OUTROS ] = ( $valores[ self::OUTROS ] ?? 0 ) + $resto;
			}
			$por_dia[ $dia ] = $valores;
		}
		return $por_dia;
	}

	/**
	 * Data do GA4 (YYYYMMDD) ou do Search Console (YYYY-MM-DD) para Y-m-d.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function dia( string $data ): string {
		return 8 === strlen( $data ) ? substr( $data, 0, 4 ) . '-' . substr( $data, 4, 2 ) . '-' . substr( $data, 6, 2 ) : substr( $data, 0, 10 );
	}

	/**
	 * Chave limpa (até 100 caracteres, sem dados pessoais evidentes).
	 *
	 * @param string $valor   Valor.
	 * @param bool   $numeros Também troca números longos.
	 * @return string
	 */
	private static function chave( string $valor, bool $numeros ): string {
		$valor = trim( $valor );
		if ( '' === $valor || '(not set)' === $valor ) {
			return __( '(não informado)', 'cedu-wp-analytics' );
		}
		return Registros::sem_dados_pessoais( mb_substr( $valor, 0, 100 ), $numeros );
	}

	/**
	 * Um relatório do GA4 num intervalo, com paginação.
	 *
	 * @param string $de        Y-m-d.
	 * @param string $ate       Y-m-d.
	 * @param string $dimensao  Dimensão além de "date" (vazio = só totais).
	 * @param array  $metricas  Métricas.
	 * @return array|WP_Error Linhas do GA4.
	 */
	private static function ga4( string $de, string $ate, string $dimensao, array $metricas ) {
		$url    = 'https://analyticsdata.googleapis.com/v1beta/properties/' . Cliente::propriedade() . ':runReport';
		$linhas = array();
		$offset = 0;
		do {
			$dims = array( array( 'name' => 'date' ) );
			if ( '' !== $dimensao ) {
				$dims[] = array( 'name' => $dimensao );
			}
			$r = Cliente::post(
				$url,
				array(
					'dateRanges'    => array(
						array(
							'startDate' => $de,
							'endDate'   => $ate,
						),
					),
					'dimensions'    => $dims,
					'metrics'       => array_map(
						static function ( $m ) {
							return array( 'name' => $m );
						},
						$metricas
					),
					'limit'         => 100000,
					'offset'        => $offset,
					'keepEmptyRows' => false,
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$pagina  = (array) ( $r['rows'] ?? array() );
			$linhas  = array_merge( $linhas, $pagina );
			$offset += count( $pagina );
			$total   = (int) ( $r['rowCount'] ?? 0 );
		} while ( $pagina && $offset < $total );
		return $linhas;
	}

	/**
	 * Coleta o GA4 de um intervalo e grava.
	 *
	 * @param string $de  Y-m-d.
	 * @param string $ate Y-m-d.
	 * @return true|WP_Error
	 */
	public static function coletar_ga4( string $de, string $ate ) {
		if ( '' === Cliente::propriedade() || $de > $ate ) {
			return true;
		}
		foreach ( self::GA4 as $tipo => list( $dimensao, $metricas, $n ) ) {
			$linhas = self::ga4( $de, $ate, $dimensao, $metricas );
			if ( is_wp_error( $linhas ) ) {
				return $linhas;
			}
			$por_dia = array();
			foreach ( $linhas as $l ) {
				$dia = self::dia( (string) ( $l['dimensionValues'][0]['value'] ?? '' ) );
				if ( '' === $dimensao ) {
					foreach ( $metricas as $i => $m ) {
						$por_dia[ $dia ][ self::METRICAS[ $m ] ] = (int) round( (float) ( $l['metricValues'][ $i ]['value'] ?? 0 ) );
					}
				} else {
					$chave                     = self::chave( (string) ( $l['dimensionValues'][1]['value'] ?? '' ), 'ga4_pagina' !== $tipo );
					$por_dia[ $dia ][ $chave ] = ( $por_dia[ $dia ][ $chave ] ?? 0 ) + (int) ( $l['metricValues'][0]['value'] ?? 0 );
				}
			}
			Fotos::apagar_periodo( array( $tipo ), $de, $ate );
			foreach ( self::topo( $por_dia, $n ) as $dia => $valores ) {
				Fotos::gravar( $tipo, $valores, $dia );
			}
		}

		// Usuários do mês (não dá para somar usuários de dias diferentes).
		$linhas = self::ga4_meses( $de, $ate );
		if ( is_wp_error( $linhas ) ) {
			return $linhas;
		}
		return true;
	}

	/**
	 * Usuários e sessões por mês (dimensão yearMonth), gravados no dia 1 de cada mês.
	 *
	 * @param string $de  Y-m-d.
	 * @param string $ate Y-m-d.
	 * @return true|WP_Error
	 */
	private static function ga4_meses( string $de, string $ate ) {
		$inicio = gmdate( 'Y-m-01', strtotime( $de ) );
		$fim    = gmdate( 'Y-m-t', strtotime( $ate ) );
		$fim    = min( $fim, gmdate( 'Y-m-d', strtotime( '-1 day' ) ) );
		$r      = Cliente::post(
			'https://analyticsdata.googleapis.com/v1beta/properties/' . Cliente::propriedade() . ':runReport',
			array(
				'dateRanges' => array(
					array(
						'startDate' => $inicio,
						'endDate'   => $fim,
					),
				),
				'dimensions' => array( array( 'name' => 'yearMonth' ) ),
				'metrics'    => array( array( 'name' => 'activeUsers' ), array( 'name' => 'sessions' ) ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		foreach ( (array) ( $r['rows'] ?? array() ) as $l ) {
			$ym = (string) ( $l['dimensionValues'][0]['value'] ?? '' );
			if ( 6 !== strlen( $ym ) ) {
				continue;
			}
			Fotos::gravar(
				'ga4_mes',
				array(
					'usuarios' => (int) ( $l['metricValues'][0]['value'] ?? 0 ),
					'sessoes'  => (int) ( $l['metricValues'][1]['value'] ?? 0 ),
				),
				substr( $ym, 0, 4 ) . '-' . substr( $ym, 4, 2 ) . '-01'
			);
		}
		return true;
	}

	/**
	 * Uma consulta do Search Console, com paginação.
	 *
	 * @param string $de    Y-m-d.
	 * @param string $ate   Y-m-d.
	 * @param array  $dims  Dimensões.
	 * @return array|WP_Error
	 */
	private static function gsc( string $de, string $ate, array $dims ) {
		$url    = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( Cliente::site_gsc() ) . '/searchAnalytics/query';
		$linhas = array();
		$inicio = 0;
		do {
			$r = Cliente::post(
				$url,
				array(
					'startDate'  => $de,
					'endDate'    => $ate,
					'dimensions' => $dims,
					'rowLimit'   => 25000,
					'startRow'   => $inicio,
					'dataState'  => 'all',
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$pagina    = (array) ( $r['rows'] ?? array() );
			$linhas    = array_merge( $linhas, $pagina );
			$recebidas = count( $pagina );
			$inicio   += $recebidas;
		} while ( 25000 === $recebidas );
		return $linhas;
	}

	/**
	 * Coleta o Search Console de um intervalo e grava.
	 *
	 * @param string $de  Y-m-d.
	 * @param string $ate Y-m-d.
	 * @return true|WP_Error
	 */
	public static function coletar_gsc( string $de, string $ate ) {
		if ( '' === Cliente::site_gsc() || $de > $ate ) { // No dia 1, o mês corrente ainda não tem dia completo.
			return true;
		}

		// Totais.
		$linhas = self::gsc( $de, $ate, array( 'date' ) );
		if ( is_wp_error( $linhas ) ) {
			return $linhas;
		}
		Fotos::apagar_periodo( array( 'gsc_total' ), $de, $ate );
		foreach ( $linhas as $l ) {
			Fotos::gravar(
				'gsc_total',
				array(
					'cliques'       => (int) $l['clicks'],
					'impressoes'    => (int) $l['impressions'],
					'posicao_x_imp' => (int) round( (float) $l['position'] * (int) $l['impressions'] * 100 ),
				),
				self::dia( (string) $l['keys'][0] )
			);
		}

		// Consultas e páginas: cliques, impressões e posição ponderada (para a média).
		$host = preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( array(
			'gsc_consulta' => 'query',
			'gsc_pagina'   => 'page',
		) as $tipo => $dimensao ) {
			$linhas = self::gsc( $de, $ate, array( 'date', $dimensao ) );
			if ( is_wp_error( $linhas ) ) {
				return $linhas;
			}
			$imp = array();
			$cli = array();
			$pos = array();
			foreach ( $linhas as $l ) {
				$dia   = self::dia( (string) $l['keys'][0] );
				$valor = (string) $l['keys'][1];
				if ( 'page' === $dimensao ) {
					$caminho = (string) wp_parse_url( $valor, PHP_URL_PATH );
					$valor   = preg_replace( '/^www\./', '', (string) wp_parse_url( $valor, PHP_URL_HOST ) ) === $host ? ( '' !== $caminho ? $caminho : '/' ) : $valor;
				}
				$chave                 = self::chave( $valor, 'page' !== $dimensao );
				$imp[ $dia ][ $chave ] = ( $imp[ $dia ][ $chave ] ?? 0 ) + (int) $l['impressions'];
				$cli[ $dia ][ $chave ] = ( $cli[ $dia ][ $chave ] ?? 0 ) + (int) $l['clicks'];
				$pos[ $dia ][ $chave ] = ( $pos[ $dia ][ $chave ] ?? 0 ) + (int) round( (float) $l['position'] * (int) $l['impressions'] * 100 );
			}
			Fotos::apagar_periodo( array( $tipo, $tipo . '_imp', $tipo . '_pos' ), $de, $ate );
			foreach ( self::topo( $imp, self::TOPO ) as $dia => $valores ) {
				$chaves = array_keys( $valores );
				Fotos::gravar( $tipo . '_imp', $valores, $dia );
				$cliques = array();
				$posicao = array();
				foreach ( $chaves as $c ) {
					$cliques[ $c ] = self::OUTROS === $c ? 0 : (int) ( $cli[ $dia ][ $c ] ?? 0 );
					$posicao[ $c ] = self::OUTROS === $c ? 0 : (int) ( $pos[ $dia ][ $c ] ?? 0 );
				}
				Fotos::gravar( $tipo, $cliques, $dia );
				Fotos::gravar( $tipo . '_pos', $posicao, $dia );
			}
		}

		// Dispositivo.
		$linhas = self::gsc( $de, $ate, array( 'date', 'device' ) );
		if ( is_wp_error( $linhas ) ) {
			return $linhas;
		}
		$por_dia = array();
		foreach ( $linhas as $l ) {
			$por_dia[ self::dia( (string) $l['keys'][0] ) ][ strtolower( (string) $l['keys'][1] ) ] = (int) $l['clicks'];
		}
		Fotos::apagar_periodo( array( 'gsc_dispositivo' ), $de, $ate );
		foreach ( $por_dia as $dia => $valores ) {
			Fotos::gravar( 'gsc_dispositivo', $valores, $dia );
		}
		return true;
	}

	/**
	 * Coleta diária: os últimos 3 dias do GA4 (os números ainda se ajustam) e do Search Console (que chega com 2 a 3 dias de atraso).
	 *
	 * @return array Erros (texto).
	 */
	public static function diaria(): array {
		if ( ! Cliente::configurado() ) {
			return array();
		}
		$erros = array();
		$r     = self::coletar_ga4( gmdate( 'Y-m-d', strtotime( '-3 days' ) ), gmdate( 'Y-m-d', strtotime( '-1 day' ) ) );
		if ( is_wp_error( $r ) ) {
			$erros[] = 'GA4: ' . $r->get_error_message();
		}
		$r = self::coletar_gsc( gmdate( 'Y-m-d', strtotime( '-6 days' ) ), gmdate( 'Y-m-d', strtotime( '-2 days' ) ) );
		if ( is_wp_error( $r ) ) {
			$erros[] = 'Search Console: ' . $r->get_error_message();
		}
		$estado           = self::estado();
		$estado['ultima'] = time();
		$estado['erros']  = $erros;
		self::salvar( $estado );

		if ( ! $estado['carga_feita'] ) {
			self::agendar_carga();
		}
		return $erros;
	}

	/**
	 * Agenda a próxima etapa da carga histórica.
	 *
	 * @return void
	 */
	public static function agendar_carga(): void {
		if ( ! wp_next_scheduled( self::EVENTO_CARGA ) ) {
			wp_schedule_single_event( time() + 10, self::EVENTO_CARGA );
		}
	}

	/**
	 * Carga histórica, um mês por vez, do mais recente para o mais antigo, por até 40 segundos.
	 *
	 * @return bool Se a carga terminou.
	 */
	public static function carga(): bool {
		if ( ! Cliente::configurado() ) {
			return false;
		}
		$estado = self::estado();
		if ( $estado['carga_feita'] ) {
			return true;
		}
		$inicio = time();
		$mes    = '' !== $estado['carga'] ? $estado['carga'] : gmdate( 'Y-m' );
		$limite = gmdate( 'Y-m', strtotime( '-' . self::MESES_GSC . ' months' ) );
		while ( $mes >= $limite && time() - $inicio < 40 ) {
			$de  = $mes . '-01';
			$ate = min( gmdate( 'Y-m-t', strtotime( $de ) ), gmdate( 'Y-m-d', strtotime( '-1 day' ) ) );
			if ( $mes >= gmdate( 'Y-m', strtotime( '-' . self::MESES_GA4 . ' months' ) ) ) {
				$r = self::coletar_ga4( $de, $ate );
				if ( is_wp_error( $r ) ) {
					$estado['erros'] = array( 'GA4: ' . $r->get_error_message() );
					self::salvar( $estado );
					return false;
				}
			}
			$r = self::coletar_gsc( $de, $ate );
			if ( is_wp_error( $r ) ) {
				$estado['erros'] = array( 'Search Console: ' . $r->get_error_message() );
				self::salvar( $estado );
				return false;
			}
			$mes             = gmdate( 'Y-m', strtotime( $de . ' -1 month' ) );
			$estado['carga'] = $mes;
			self::salvar( $estado );
		}
		if ( $mes < $limite ) {
			$estado['carga_feita'] = true;
			$estado['erros']       = array();
			self::salvar( $estado );
			return true;
		}
		self::agendar_carga();
		return false;
	}

	/**
	 * Testa a conexão com um pedido mínimo a cada API.
	 *
	 * @return array<string,string> Fonte => resultado (texto).
	 */
	public static function testar(): array {
		$saida = array();
		Cliente::esquecer();
		if ( '' !== Cliente::propriedade() ) {
			$r            = self::ga4( gmdate( 'Y-m-d', strtotime( '-7 days' ) ), gmdate( 'Y-m-d', strtotime( '-1 day' ) ), '', array( 'sessions' ) );
			$saida['GA4'] = is_wp_error( $r ) ? $r->get_error_message() : __( 'conexão funcionando', 'cedu-wp-analytics' );
		}
		if ( '' !== Cliente::site_gsc() ) {
			$r                       = self::gsc( gmdate( 'Y-m-d', strtotime( '-10 days' ) ), gmdate( 'Y-m-d', strtotime( '-3 days' ) ), array( 'date' ) );
			$saida['Search Console'] = is_wp_error( $r ) ? $r->get_error_message() : __( 'conexão funcionando', 'cedu-wp-analytics' );
		}
		$estado          = self::estado();
		$estado['teste'] = array(
			'quando'    => time(),
			'resultado' => $saida,
		);
		self::salvar( $estado );
		return $saida;
	}
}
