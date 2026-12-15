<?php
/**
 * Índice normalizado de campanhas e manifestações de interesse.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Campanhas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;
use CeduWPA\Instalador;

/**
 * Tabela cedu_wpa_campanhas: uma linha por registro de cada fonte, só com campos de filtro e agregação.
 *
 * É reconstruída inteira (são poucos milhares de linhas): uma vez por dia, um minuto depois de um
 * registro de origem ser salvo, e pelo botão do painel. As tabelas de origem nunca são alteradas.
 */
final class Indice {

	const EVENTO       = 'cedu_wpa_reindexar';
	const OPCAO_DATA   = 'cedu_wpa_campanhas_indexado_em';
	const OPCAO_FONTES = 'cedu_wpa_campanhas_fontes';

	/**
	 * Colunas gravadas e seus formatos para o $wpdb.
	 */
	const COLUNAS = array(
		'fonte'              => '%s',
		'fonte_id'           => '%d',
		'tipo_registro'      => '%s',
		'edicao'             => '%s',
		'edicao_ano'         => '%d',
		'data_envio'         => '%s',
		'titulo'             => '%s',
		'status_post'        => '%s',
		'premiacao'          => '%s',
		'tipo_atividade'     => '%s',
		'categoria'          => '%s',
		'etapa'              => '%s',
		'eixos'              => '%s',
		'tipo_proponente'    => '%s',
		'instituicao_id'     => '%d',
		'instituicao_nome'   => '%s',
		'instituicao_metodo' => '%s',
		'uf'                 => '%s',
		'municipio'          => '%s',
		'municipio_ibge'     => '%d',
		'regiao'             => '%s',
		'local_origem'       => '%s',
		'rede'               => '%s',
		'pontuacao'          => '%f',
		'n_imagens'          => '%d',
		'tem_video'          => '%d',
		'autor_id'           => '%d',
		'usuario_id'         => '%d',
		'email_hash'         => '%s',
		'email2_hash'        => '%s',
		'cpf_hash'           => '%s',
		'convertido'         => '%d',
		'qualidade'          => '%s',
	);

	/**
	 * Fontes cadastradas e disponíveis neste site.
	 *
	 * @return array<string,Fonte>
	 */
	public static function fontes(): array {
		static $fontes = null;
		if ( null === $fontes ) {
			/**
			 * Fontes de campanha. Os perfis de site (por exemplo, includes/perfis/cemaden) acrescentam as suas.
			 *
			 * @param Fonte[] $lista Fontes.
			 */
			$lista  = apply_filters( 'cedu_wpa_fontes_campanha', array() );
			$fontes = array();
			foreach ( $lista as $fonte ) {
				if ( $fonte instanceof Fonte && $fonte->disponivel() ) {
					$fontes[ $fonte->id() ] = $fonte;
				}
			}
		}
		return $fontes;
	}

	/**
	 * Fonte pelo id.
	 *
	 * @param string $id Id.
	 * @return Fonte|null
	 */
	public static function fonte( string $id ): ?Fonte {
		return self::fontes()[ $id ] ?? null;
	}

	/**
	 * Nome completo da tabela.
	 *
	 * @return string
	 */
	public static function tabela(): string {
		return Instalador::tabela( 'campanhas' );
	}

	/**
	 * Agenda uma reconstrução para daqui a um minuto (vários salvamentos seguidos viram uma só).
	 *
	 * @return void
	 */
	public static function agendar(): void {
		if ( ! wp_next_scheduled( self::EVENTO ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::EVENTO );
		}
	}

	/**
	 * Reconstrói o índice se ele nunca foi montado.
	 *
	 * @return void
	 */
	public static function garantir(): void {
		if ( ! get_option( self::OPCAO_DATA ) && self::fontes() ) {
			self::reconstruir();
		}
	}

	/**
	 * Data da última reconstrução (timestamp) ou 0.
	 *
	 * @return int
	 */
	public static function indexado_em(): int {
		return (int) get_option( self::OPCAO_DATA, 0 );
	}

	/**
	 * Hash de um e-mail ou documento, para cruzar fontes sem guardar o dado no índice.
	 *
	 * @param string $valor Valor.
	 * @return string|null
	 */
	public static function hash( string $valor ): ?string {
		$valor = strtolower( trim( $valor ) );
		return '' === $valor ? null : hash_hmac( 'sha256', $valor, wp_salt( 'auth' ) );
	}

	/**
	 * Lê todas as fontes e regrava o índice.
	 *
	 * @return int Linhas gravadas.
	 */
	public static function reconstruir(): int {
		global $wpdb;

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- reconstrução eventual, em segundo plano.
		}

		$linhas    = array();
		$contagens = array();
		foreach ( self::fontes() as $fonte ) {
			$contagens[ $fonte->id() ] = 0;
			foreach ( $fonte->registros() as $registro ) {
				$linhas[] = self::normalizar( $fonte->id(), $registro );
				++$contagens[ $fonte->id() ];
			}
		}

		self::marcar_convertidos( $linhas );
		self::marcar_duplicatas( $linhas );

		$tabela = self::tabela();
		// Numa transação: quem abre o painel durante a troca continua vendo o índice anterior, e uma falha no meio não o deixa pela metade.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $tabela ) );
		// phpcs:enable

		$agora = current_time( 'mysql' );
		foreach ( array_chunk( $linhas, 200 ) as $lote ) {
			$marcadores = array();
			$valores    = array();
			foreach ( $lote as $linha ) {
				$partes = array();
				foreach ( self::COLUNAS as $coluna => $formato ) {
					if ( null === $linha[ $coluna ] ) {
						$partes[] = 'NULL';
					} else {
						$partes[]  = $formato;
						$valores[] = $linha[ $coluna ];
					}
				}
				$partes[]     = '%s';
				$valores[]    = $agora;
				$marcadores[] = '(' . implode( ',', $partes ) . ')';
			}
			$colunas = implode( ',', array_keys( self::COLUNAS ) ) . ',atualizado_em';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- colunas e marcadores fixos, montados acima.
			if ( false === $wpdb->query( $wpdb->prepare( "INSERT INTO %i ({$colunas}) VALUES " . implode( ',', $marcadores ), array_merge( array( $tabela ), $valores ) ) ) ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- desfaz a troca.
				return 0;
			}
		}
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fim da troca.

		update_option( self::OPCAO_DATA, time(), false );
		update_option( self::OPCAO_FONTES, $contagens, false );

		return count( $linhas );
	}

	/**
	 * Completa e limpa uma linha vinda de uma fonte.
	 *
	 * @param string $fonte    Id da fonte.
	 * @param array  $registro Linha da fonte.
	 * @return array
	 */
	private static function normalizar( string $fonte, array $registro ): array {
		$linha = array_fill_keys( array_keys( self::COLUNAS ), null );
		foreach ( $registro as $chave => $valor ) {
			if ( array_key_exists( $chave, $linha ) ) {
				$linha[ $chave ] = ( '' === $valor || array() === $valor ) ? null : $valor;
			}
		}
		$linha['fonte'] = $fonte;

		$emails               = array_values( array_filter( (array) ( $registro['emails'] ?? array() ) ) );
		$linha['email_hash']  = isset( $emails[0] ) ? self::hash( (string) $emails[0] ) : null;
		$linha['email2_hash'] = isset( $emails[1] ) ? self::hash( (string) $emails[1] ) : null;
		$cpf                  = preg_replace( '/\D+/', '', (string) ( $registro['cpf'] ?? '' ) );
		$linha['cpf_hash']    = strlen( $cpf ) >= 11 ? self::hash( $cpf ) : null;

		if ( $linha['uf'] ) {
			$linha['uf']     = Municipios::uf( (string) $linha['uf'] );
			$linha['regiao'] = Municipios::regiao( (string) $linha['uf'] );
			$linha['uf']     = '' === $linha['uf'] ? null : $linha['uf'];
			$linha['regiao'] = '' === $linha['regiao'] ? null : $linha['regiao'];
		}

		if ( null === $linha['edicao_ano'] && $linha['edicao'] && preg_match( '/(\d{4})(?:\/(\d{2}))?/', (string) $linha['edicao'], $m ) ) {
			$linha['edicao_ano'] = isset( $m[2] ) ? (int) ( substr( $m[1], 0, 2 ) . $m[2] ) : (int) $m[1];
		}

		$qualidade = (array) ( $registro['qualidade'] ?? array() );
		if ( 'interesse' !== $linha['tipo_registro'] ) {
			if ( ! $linha['edicao'] ) {
				$qualidade[] = 'sem_edicao';
			}
			if ( ! $linha['uf'] ) {
				$qualidade[] = 'sem_local';
			} elseif ( $linha['municipio'] && ! $linha['municipio_ibge'] ) {
				$qualidade[] = 'municipio_nao_casado';
			}
		}
		$linha['qualidade'] = $qualidade ? implode( ',', array_unique( $qualidade ) ) : null;

		foreach ( array( 'titulo', 'instituicao_nome', 'premiacao', 'tipo_atividade', 'categoria', 'etapa', 'tipo_proponente', 'municipio' ) as $texto ) {
			if ( null !== $linha[ $texto ] ) {
				$linha[ $texto ] = mb_substr( wp_strip_all_tags( html_entity_decode( (string) $linha[ $texto ], ENT_QUOTES, 'UTF-8' ) ), 0, 250 );
			}
		}

		return $linha;
	}

	/**
	 * Marca as manifestações de interesse cujo e-mail aparece numa campanha da mesma edição.
	 *
	 * @param array $linhas Linhas (por referência).
	 * @return void
	 */
	private static function marcar_convertidos( array &$linhas ): void {
		$campanhas = array();
		foreach ( $linhas as $l ) {
			if ( 'campanha' === $l['tipo_registro'] && $l['edicao'] ) {
				foreach ( array( $l['email_hash'], $l['email2_hash'] ) as $h ) {
					if ( $h ) {
						$campanhas[ $l['edicao'] ][ $h ] = true;
					}
				}
			}
		}
		foreach ( $linhas as &$l ) {
			if ( 'interesse' === $l['tipo_registro'] ) {
				$l['convertido'] = ( $l['email_hash'] && isset( $campanhas[ $l['edicao'] ][ $l['email_hash'] ] ) ) ? 1 : 0;
			}
		}
		unset( $l );
	}

	/**
	 * Marca possíveis duplicatas: mesma fonte e edição, mesmo título e mesma pessoa (CPF) ou município.
	 *
	 * @param array $linhas Linhas (por referência).
	 * @return void
	 */
	private static function marcar_duplicatas( array &$linhas ): void {
		$grupos = array();
		foreach ( $linhas as $i => $l ) {
			if ( 'campanha' !== $l['tipo_registro'] || ! $l['titulo'] ) {
				continue;
			}
			$base = $l['fonte'] . '|' . $l['edicao'] . '|' . Municipios::normalizar( (string) $l['titulo'] ) . '|';
			if ( $l['cpf_hash'] ) {
				$grupos[ $base . 'c' . $l['cpf_hash'] ][] = $i;
			}
			if ( $l['municipio_ibge'] ) {
				$grupos[ $base . 'm' . $l['municipio_ibge'] ][] = $i;
			}
		}
		foreach ( $grupos as $indices ) {
			if ( count( $indices ) < 2 ) {
				continue;
			}
			foreach ( $indices as $i ) {
				$atuais                    = $linhas[ $i ]['qualidade'] ? explode( ',', $linhas[ $i ]['qualidade'] ) : array();
				$atuais[]                  = 'possivel_duplicata';
				$linhas[ $i ]['qualidade'] = implode( ',', array_unique( $atuais ) );
			}
		}
	}

	/**
	 * Esquema da tabela (usado pelo Instalador).
	 *
	 * @param string $charset Charset e collation.
	 * @return string
	 */
	public static function esquema( string $charset ): string {
		$tabela = self::tabela();
		return "CREATE TABLE {$tabela} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			fonte varchar(20) NOT NULL DEFAULT '',
			fonte_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tipo_registro varchar(20) NOT NULL DEFAULT '',
			edicao varchar(20) DEFAULT NULL,
			edicao_ano smallint(5) unsigned DEFAULT NULL,
			data_envio datetime DEFAULT NULL,
			titulo varchar(255) DEFAULT NULL,
			status_post varchar(20) DEFAULT NULL,
			premiacao varchar(255) DEFAULT NULL,
			tipo_atividade varchar(255) DEFAULT NULL,
			categoria varchar(255) DEFAULT NULL,
			etapa varchar(255) DEFAULT NULL,
			eixos text DEFAULT NULL,
			tipo_proponente varchar(100) DEFAULT NULL,
			instituicao_id bigint(20) unsigned DEFAULT NULL,
			instituicao_nome varchar(255) DEFAULT NULL,
			instituicao_metodo varchar(20) DEFAULT NULL,
			uf char(2) DEFAULT NULL,
			municipio varchar(255) DEFAULT NULL,
			municipio_ibge int(10) unsigned DEFAULT NULL,
			regiao varchar(20) DEFAULT NULL,
			local_origem varchar(20) DEFAULT NULL,
			rede varchar(10) DEFAULT NULL,
			pontuacao decimal(8,2) DEFAULT NULL,
			n_imagens smallint(5) unsigned DEFAULT NULL,
			tem_video tinyint(1) DEFAULT NULL,
			autor_id bigint(20) unsigned DEFAULT NULL,
			usuario_id bigint(20) unsigned DEFAULT NULL,
			email_hash char(64) DEFAULT NULL,
			email2_hash char(64) DEFAULT NULL,
			cpf_hash char(64) DEFAULT NULL,
			convertido tinyint(1) DEFAULT NULL,
			qualidade varchar(255) DEFAULT NULL,
			atualizado_em datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY fonte (fonte,fonte_id),
			KEY tipo_edicao (tipo_registro,edicao),
			KEY uf (uf),
			KEY municipio_ibge (municipio_ibge),
			KEY email_hash (email_hash),
			KEY cpf_hash (cpf_hash)
		) {$charset};";
	}
}
