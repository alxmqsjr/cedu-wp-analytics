<?php
/**
 * Fotos de contadores: valores guardados por dia, para ter histórico.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Tabela cedu_wpa_fotos: (tipo, chave, dia) => valor. Uma foto por dia; a do mesmo dia é substituída.
 */
final class Fotos {

	/**
	 * Nome completo da tabela.
	 *
	 * @return string
	 */
	public static function tabela(): string {
		return Instalador::tabela( 'fotos' );
	}

	/**
	 * Esquema (usado pelo Instalador).
	 *
	 * @param string $charset Charset e collation.
	 * @return string
	 */
	public static function esquema( string $charset ): string {
		$tabela = self::tabela();
		return "CREATE TABLE {$tabela} (
			tipo varchar(40) NOT NULL DEFAULT '',
			chave varchar(100) NOT NULL DEFAULT '',
			dia date NOT NULL,
			valor bigint(20) NOT NULL DEFAULT 0,
			PRIMARY KEY  (tipo,chave,dia),
			KEY tipo_dia (tipo,dia)
		) {$charset};";
	}

	/**
	 * Grava uma foto de vários valores de um tipo, com a data de hoje.
	 *
	 * @param string            $tipo    Tipo (ex.: visualizacoes_post_views_count).
	 * @param array<string,int> $valores Chave => valor.
	 * @param string            $dia     Dia (Y-m-d); vazio = hoje.
	 * @return int Linhas gravadas.
	 */
	public static function gravar( string $tipo, array $valores, string $dia = '' ): int {
		global $wpdb;
		$dia    = '' !== $dia ? $dia : wp_date( 'Y-m-d' );
		$total  = 0;
		$tabela = self::tabela();
		foreach ( array_chunk( self::unir( $valores ), 300, true ) as $lote ) {
			$marcadores = array();
			$dados      = array( $tabela );
			foreach ( $lote as $chave => $valor ) {
				$marcadores[] = '(%s,%s,%s,%d)';
				array_push( $dados, $tipo, (string) $chave, $dia, (int) $valor );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- tabela própria; marcadores fixos.
			$total += (int) $wpdb->query( $wpdb->prepare( 'REPLACE INTO %i (tipo,chave,dia,valor) VALUES ' . implode( ',', $marcadores ), $dados ) );
		}
		return $total;
	}

	/**
	 * Soma as chaves que o banco considera iguais (a coluna ignora maiúsculas, acentos e espaços no fim).
	 *
	 * Sem isso, "previsão" e "Previsao" no mesmo dia viram uma linha só e o REPLACE guarda só o último valor.
	 *
	 * @param array<string,int> $valores Chave => valor.
	 * @return array<string,int>
	 */
	private static function unir( array $valores ): array {
		$unidos = array();
		$nomes  = array();
		foreach ( $valores as $chave => $valor ) {
			$chave = mb_substr( (string) $chave, 0, 100 );
			$id    = mb_strtolower( remove_accents( rtrim( $chave ) ) );
			if ( ! isset( $nomes[ $id ] ) ) {
				$nomes[ $id ]  = $chave;
				$unidos[ $id ] = 0;
			}
			$unidos[ $id ] += (int) $valor;
		}
		return array_combine( array_values( $nomes ), array_values( $unidos ) );
	}

	/**
	 * Soma 1 (ou n) ao valor de hoje de uma chave. Usado pelos registros próprios (login, busca, 404).
	 *
	 * @param string $tipo  Tipo.
	 * @param string $chave Chave (até 100 caracteres).
	 * @param int    $n     Quanto somar.
	 * @return void
	 */
	public static function somar( string $tipo, string $chave = '', int $n = 1 ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria; contador.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (tipo,chave,dia,valor) VALUES (%s,%s,%s,%d) ON DUPLICATE KEY UPDATE valor = valor + VALUES(valor)', self::tabela(), $tipo, mb_substr( $chave, 0, 100 ), wp_date( 'Y-m-d' ), $n ) );
	}

	/**
	 * Quantas chaves distintas um tipo já tem hoje.
	 *
	 * @param string $tipo Tipo.
	 * @return int
	 */
	public static function chaves_hoje( string $tipo ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE tipo = %s AND dia = %s', self::tabela(), $tipo, wp_date( 'Y-m-d' ) ) );
	}

	/**
	 * Soma por chave de um tipo num período.
	 *
	 * @param string $tipo   Tipo.
	 * @param int    $dias   Últimos N dias.
	 * @param int    $limite Máximo de chaves.
	 * @return array<int,array{chave:string,total:int}>
	 */
	public static function ranking( string $tipo, int $dias, int $limite = 15 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT chave, SUM(valor) total FROM %i WHERE tipo = %s AND dia >= %s GROUP BY chave ORDER BY total DESC LIMIT %d', self::tabela(), $tipo, wp_date( 'Y-m-d', time() - $dias * DAY_IN_SECONDS ), $limite ), ARRAY_A );
	}

	/**
	 * Soma por mês de vários tipos (para gráficos), nos últimos N meses.
	 *
	 * @param string[] $tipos Tipos.
	 * @param int      $meses Meses.
	 * @return array<string,array<string,int>> Tipo => (Y-m => total).
	 */
	public static function por_mes( array $tipos, int $meses = 12 ): array {
		global $wpdb;
		$saida = array_fill_keys( $tipos, array() );
		if ( ! $tipos ) {
			return $saida;
		}
		$in = implode( ',', array_fill( 0, count( $tipos ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- marcadores montados acima.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT tipo, DATE_FORMAT(dia, '%%Y-%%m') mes, SUM(valor) total FROM %i WHERE tipo IN ({$in}) AND dia >= %s GROUP BY tipo, mes", array_merge( array( self::tabela() ), $tipos, array( gmdate( 'Y-m-01', strtotime( '-' . ( $meses - 1 ) . ' months' ) ) ) ) ), ARRAY_A );
		foreach ( $linhas as $l ) {
			$saida[ $l['tipo'] ][ $l['mes'] ] = (int) $l['total'];
		}
		return $saida;
	}

	/**
	 * Apaga valores antigos de tipos de registro (busca e 404), para não guardar mais que o necessário.
	 *
	 * @param string[] $tipos Tipos.
	 * @param int      $dias  Manter os últimos N dias.
	 * @return void
	 */
	public static function podar( array $tipos, int $dias ): void {
		global $wpdb;
		foreach ( $tipos as $tipo ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE tipo = %s AND dia < %s', self::tabela(), $tipo, wp_date( 'Y-m-d', time() - $dias * DAY_IN_SECONDS ) ) );
		}
	}

	/**
	 * Apaga os valores de vários tipos num intervalo de dias (antes de gravar uma coleta refeita).
	 *
	 * @param string[] $tipos Tipos.
	 * @param string   $de    Dia inicial (Y-m-d).
	 * @param string   $ate   Dia final (Y-m-d).
	 * @return void
	 */
	public static function apagar_periodo( array $tipos, string $de, string $ate ): void {
		global $wpdb;
		foreach ( $tipos as $tipo ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE tipo = %s AND dia BETWEEN %s AND %s', self::tabela(), $tipo, $de, $ate ) );
		}
	}

	/**
	 * Dias com foto de um tipo, do mais recente ao mais antigo, com a soma dos valores.
	 *
	 * @param string $tipo Tipo.
	 * @return array<int,array{dia:string,itens:int,soma:int}>
	 */
	public static function dias( string $tipo ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT dia, COUNT(*) itens, SUM(valor) soma FROM %i WHERE tipo = %s GROUP BY dia ORDER BY dia DESC', self::tabela(), $tipo ), ARRAY_A );
	}
}
