<?php
/**
 * Base das listas que filtram, ordenam e paginam no banco.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Para listas grandes: cada página e cada lote de exportação é uma consulta com LIMIT.
 *
 * As expressões SQL das colunas (campos_sql) são constantes do código, nunca vêm da requisição;
 * todos os valores de filtro passam por $wpdb->prepare.
 *
 * Filtros "select" aceitam também:
 *   'modo' => 'contem' (o valor aparece dentro do texto da coluna, para colunas com vários valores);
 *   o valor especial '__vazio' (coluna vazia).
 */
abstract class Lista_Sql extends Lista {

	const VAZIO = '__vazio';

	/**
	 * Tabela consultada.
	 *
	 * @return string
	 */
	abstract protected function tabela(): string;

	/**
	 * Expressão SQL de cada coluna que vem do banco (id da coluna => expressão).
	 *
	 * @return array<string,string>
	 */
	abstract protected function campos_sql(): array;

	/**
	 * Expressões usadas pelos filtros (por padrão, as mesmas das colunas).
	 * Listas agrupadas filtram pelas colunas brutas, antes do agrupamento.
	 *
	 * @return array<string,string>
	 */
	protected function campos_filtro(): array {
		return $this->campos_sql();
	}

	/**
	 * GROUP BY da lista (vazio: uma linha por registro).
	 *
	 * @return string
	 */
	protected function agrupamento(): string {
		return '';
	}

	/**
	 * Condição fixa da lista.
	 *
	 * @return array{0:string,1:array} SQL com marcadores e valores.
	 */
	protected function condicao_base(): array {
		return array( '1=1', array() );
	}

	/**
	 * Monta o WHERE a partir dos filtros saneados.
	 *
	 * @param array $filtros Filtros saneados.
	 * @return array{0:string,1:array}
	 */
	protected function where( array $filtros ): array {
		global $wpdb;

		list( $sql, $valores ) = $this->condicao_base();
		$partes                = array( '(' . $sql . ')' );
		$campos                = $this->campos_filtro();
		$definicoes            = $this->filtros();

		foreach ( $filtros as $id => $valor ) {
			$filtro = $definicoes[ $id ] ?? null;
			if ( ! $filtro ) {
				continue;
			}
			$coluna = $filtro['coluna'] ?? $id;
			$expr   = $campos[ $coluna ] ?? null;

			switch ( $filtro['tipo'] ) {
				case 'select':
					if ( null === $expr ) {
						break;
					}
					if ( self::VAZIO === $valor ) {
						$partes[] = "({$expr} IS NULL OR {$expr} = '')";
					} elseif ( 'contem' === ( $filtro['modo'] ?? '' ) ) {
						$partes[]  = "{$expr} LIKE %s";
						$valores[] = '%' . $wpdb->esc_like( $valor ) . '%';
					} else {
						$partes[]  = "{$expr} = %s";
						$valores[] = $valor;
					}
					break;

				case 'busca':
					$ou = array();
					foreach ( (array) ( $filtro['colunas'] ?? array() ) as $alvo ) {
						if ( isset( $campos[ $alvo ] ) ) {
							$ou[]      = "{$campos[ $alvo ]} LIKE %s";
							$valores[] = '%' . $wpdb->esc_like( $valor ) . '%';
						}
					}
					if ( $ou ) {
						$partes[] = '(' . implode( ' OR ', $ou ) . ')';
					}
					break;

				case 'data_de':
				case 'data_ate':
					if ( null !== $expr ) {
						$partes[]  = $expr . ( 'data_de' === $filtro['tipo'] ? ' >= %s' : ' <= %s' );
						$valores[] = $valor . ( 'data_de' === $filtro['tipo'] ? ' 00:00:00' : ' 23:59:59' );
					}
					break;

				case 'minimo':
					if ( null !== $expr ) {
						$partes[]  = "{$expr} >= %f";
						$valores[] = (float) $valor;
					}
					break;
			}
		}

		return array( implode( ' AND ', $partes ), $valores );
	}

	/**
	 * Consulta paginada no banco.
	 *
	 * @param array  $filtros      Filtros saneados.
	 * @param string $ordem        Coluna (saneada).
	 * @param string $direcao      Direção (saneada).
	 * @param int    $deslocamento Primeira linha.
	 * @param int    $limite       Quantidade de linhas.
	 * @param bool   $completo     Também preenche as colunas lidas sob demanda.
	 * @return array{total:int,linhas:array}
	 */
	public function consultar( array $filtros, string $ordem, string $direcao, int $deslocamento, int $limite, bool $completo = false ): array {
		global $wpdb;

		list( $where, $valores ) = $this->where( $filtros );
		$campos                  = $this->campos_sql();
		$selecao                 = array();
		foreach ( $campos as $id => $expr ) {
			$selecao[] = $expr . ' AS ' . $id;
		}
		$expr_ordem = $campos[ $ordem ] ?? reset( $campos );
		$sentido    = 'desc' === $direcao ? 'DESC' : 'ASC';
		$tabela     = $this->tabela();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- expressões fixas do código; valores em prepare.
		$grupo = $this->agrupamento();
		if ( '' === $grupo ) {
			$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $tabela ), $valores ) ) );
			$grupo     = '';
			$desempate = 'id ASC';
		} else {
			$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM (SELECT 1 FROM %i WHERE {$where} GROUP BY {$grupo}) t", array_merge( array( $tabela ), $valores ) ) );
			$desempate = $grupo;
			$grupo     = " GROUP BY {$grupo}";
		}

		$linhas = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT ' . implode( ', ', $selecao ) . " FROM %i WHERE {$where}{$grupo} ORDER BY ({$expr_ordem} IS NULL), {$expr_ordem} {$sentido}, {$desempate} LIMIT %d OFFSET %d",
				array_merge( array( $tabela ), $valores, array( max( 1, $limite ), max( 0, $deslocamento ) ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'total'  => $total,
			'linhas' => $this->completar( $this->tipar( (array) $linhas ), $completo ),
		);
	}

	/**
	 * Total de linhas com os filtros.
	 *
	 * @param array $filtros Filtros saneados.
	 * @return int
	 */
	public function contar( array $filtros ): int {
		return $this->consultar( $filtros, '', 'asc', 0, 1 )['total'];
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return $this->consultar( array(), '', 'asc', 0, 100000 )['linhas'];
	}

	/**
	 * Converte os valores do banco para o tipo da coluna.
	 *
	 * @param array $linhas Linhas.
	 * @return array
	 */
	protected function tipar( array $linhas ): array {
		$tipos = array_map(
			static function ( $c ) {
				return $c['tipo'] ?? 'texto';
			},
			$this->colunas()
		);
		foreach ( $linhas as &$linha ) {
			foreach ( $linha as $id => $valor ) {
				if ( null === $valor ) {
					continue;
				}
				switch ( $tipos[ $id ] ?? 'texto' ) {
					case 'numero':
						$linha[ $id ] = (int) $valor;
						break;
					case 'decimal':
						$linha[ $id ] = (float) $valor;
						break;
					case 'bool':
						$linha[ $id ] = (bool) (int) $valor;
						break;
				}
			}
		}
		unset( $linha );
		return $linhas;
	}

	/**
	 * Valores distintos de uma coluna (para as opções dos filtros).
	 *
	 * @param string $coluna   Id da coluna (em campos_sql).
	 * @param string $separador Se a coluna guarda vários valores, o separador entre eles.
	 * @return array<string,string> Valor => rótulo.
	 */
	protected function distintos( string $coluna, string $separador = '' ): array {
		global $wpdb;
		static $cache = array();

		$expr = $this->campos_filtro()[ $coluna ] ?? null;
		if ( null === $expr ) {
			return array();
		}
		$chave = static::class . '|' . $coluna . '|' . $separador;
		if ( isset( $cache[ $chave ] ) ) {
			return $cache[ $chave ];
		}

		list( $sql, $valores ) = $this->condicao_base();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- expressões fixas do código.
		$brutos = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$expr} FROM %i WHERE ({$sql}) AND {$expr} IS NOT NULL AND {$expr} <> ''", array_merge( array( $this->tabela() ), $valores ) ) );

		$opcoes = array();
		foreach ( (array) $brutos as $bruto ) {
			$itens = '' !== $separador ? explode( $separador, (string) $bruto ) : array( (string) $bruto );
			foreach ( $itens as $item ) {
				$item = trim( $item );
				if ( '' !== $item ) {
					$opcoes[ $item ] = $item;
				}
			}
		}
		uksort( $opcoes, 'strnatcasecmp' );

		$cache[ $chave ] = $opcoes;
		return $opcoes;
	}
}
