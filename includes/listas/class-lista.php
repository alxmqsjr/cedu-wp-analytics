<?php
/**
 * Base das listas: colunas, filtros, consulta paginada e exportação.
 *
 * Toda tabela do painel é uma Lista. O mesmo objeto alimenta a tabela na tela,
 * os filtros e a exportação, de modo que "o que se vê é o que se exporta".
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Lista com colunas tipadas e filtros declarativos.
 *
 * Formato de uma coluna (em colunas()):
 *   'id' => array(
 *       'rotulo'        => 'Texto do cabeçalho',
 *       'tipo'          => 'texto'|'selo'|'numero'|'decimal'|'data'|'bool'|'url',
 *       'privacidade'   => 'publico'|'pessoal'|'sensivel' (padrão: publico),
 *       'visivel'       => true|false (aparece na tabela da tela; padrão: true),
 *       'pseudonimizar' => true|false (na exportação anonimizada, vira um código estável),
 *   )
 *
 * Formato de um filtro (em filtros()):
 *   'id' => array(
 *       'rotulo'  => 'Texto do rótulo',
 *       'tipo'    => 'select'|'busca'|'data_de'|'data_ate'|'minimo',
 *       'coluna'  => 'id da coluna comparada' (select, data_*, minimo),
 *       'colunas' => array( ids ) (busca; padrão: todas as colunas de texto),
 *       'opcoes'  => array( valor => rótulo ) (select),
 *   )
 */
abstract class Lista {

	/**
	 * Linhas já carregadas nesta requisição.
	 *
	 * @var array|null
	 */
	private ?array $cache = null;

	/**
	 * Identificador único (letras minúsculas, números, hífen e sublinhado).
	 *
	 * @return string
	 */
	abstract public function id(): string;

	/**
	 * Título exibido e usado no nome do arquivo exportado.
	 *
	 * @return string
	 */
	abstract public function titulo(): string;

	/**
	 * Definição das colunas.
	 *
	 * @return array<string,array>
	 */
	abstract public function colunas(): array;

	/**
	 * Carrega todas as linhas, sem filtro. Cada linha é um array indexado pelos ids das colunas.
	 *
	 * Listas grandes (milhares de linhas) devem sobrescrever consultar() e contar() com SQL paginado.
	 *
	 * @return array<int,array>
	 */
	abstract protected function carregar(): array;

	/**
	 * Texto curto que explica a lista.
	 *
	 * @return string
	 */
	public function descricao(): string {
		return '';
	}

	/**
	 * Definição dos filtros.
	 *
	 * @return array<string,array>
	 */
	public function filtros(): array {
		return array();
	}

	/**
	 * Ordenação inicial: array( coluna, 'asc'|'desc' ).
	 *
	 * @return array{0:string,1:string}
	 */
	public function ordem_padrao(): array {
		$colunas = array_keys( $this->colunas() );
		return array( (string) reset( $colunas ), 'asc' );
	}

	/**
	 * Linhas carregadas uma vez por requisição.
	 *
	 * @return array<int,array>
	 */
	protected function linhas(): array {
		if ( null === $this->cache ) {
			$this->cache = $this->carregar();
		}
		return $this->cache;
	}

	/**
	 * Aceita só filtros conhecidos e valores válidos.
	 *
	 * @param mixed $brutos Filtros recebidos (array ou JSON decodificado).
	 * @return array<string,string>
	 */
	public function sanear_filtros( $brutos ): array {
		$saneados = array();
		if ( ! is_array( $brutos ) ) {
			return $saneados;
		}

		foreach ( $this->filtros() as $id => $filtro ) {
			if ( ! isset( $brutos[ $id ] ) || is_array( $brutos[ $id ] ) ) {
				continue;
			}
			// Os parâmetros chegam pela REST, que já remove as barras de escape.
			$valor = trim( sanitize_text_field( (string) $brutos[ $id ] ) );
			if ( '' === $valor ) {
				continue;
			}

			switch ( $filtro['tipo'] ) {
				case 'select':
					if ( array_key_exists( $valor, $filtro['opcoes'] ?? array() ) ) {
						$saneados[ $id ] = $valor;
					}
					break;
				case 'data_de':
				case 'data_ate':
					if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $valor ) ) {
						$saneados[ $id ] = $valor;
					}
					break;
				case 'minimo':
					if ( is_numeric( $valor ) ) {
						$saneados[ $id ] = (string) ( 0 + $valor );
					}
					break;
				default:
					$saneados[ $id ] = mb_substr( $valor, 0, 100 );
			}
		}

		return $saneados;
	}

	/**
	 * Aplica os filtros (já saneados) às linhas.
	 *
	 * @param array $linhas  Linhas.
	 * @param array $filtros Filtros saneados.
	 * @return array
	 */
	protected function filtrar( array $linhas, array $filtros ): array {
		$definicoes = $this->filtros();
		$colunas    = $this->colunas();

		foreach ( $filtros as $id => $valor ) {
			$filtro = $definicoes[ $id ] ?? null;
			if ( ! $filtro ) {
				continue;
			}
			$coluna = $filtro['coluna'] ?? $id;

			switch ( $filtro['tipo'] ) {
				case 'select':
					// 'modo' => 'contem': a coluna guarda vários valores separados por " | ".
					$contem = 'contem' === ( $filtro['modo'] ?? '' );
					$linhas = array_filter(
						$linhas,
						static function ( $linha ) use ( $coluna, $valor, $contem ) {
							$atual = $linha[ $coluna ] ?? '';
							if ( is_bool( $atual ) ) {
								$atual = $atual ? '1' : '0';
							}
							if ( '__vazio' === $valor ) {
								return null === $atual || '' === $atual;
							}
							if ( $contem ) {
								return in_array( $valor, explode( ' | ', (string) $atual ), true );
							}
							return (string) $atual === $valor;
						}
					);
					break;

				case 'busca':
					$alvos  = $filtro['colunas'] ?? array_keys(
						array_filter(
							$colunas,
							static function ( $c ) {
								return in_array( $c['tipo'] ?? 'texto', array( 'texto', 'selo', 'url' ), true );
							}
						)
					);
					$termo  = self::normalizar( $valor );
					$linhas = array_filter(
						$linhas,
						static function ( $linha ) use ( $alvos, $termo ) {
							foreach ( $alvos as $alvo ) {
								if ( false !== strpos( self::normalizar( (string) ( $linha[ $alvo ] ?? '' ) ), $termo ) ) {
									return true;
								}
							}
							return false;
						}
					);
					break;

				case 'data_de':
				case 'data_ate':
					$limite = 'data_de' === $filtro['tipo'] ? $valor . ' 00:00:00' : $valor . ' 23:59:59';
					$depois = 'data_de' === $filtro['tipo'];
					$linhas = array_filter(
						$linhas,
						static function ( $linha ) use ( $coluna, $limite, $depois ) {
							$data = (string) ( $linha[ $coluna ] ?? '' );
							if ( '' === $data ) {
								return false;
							}
							return $depois ? $data >= $limite : $data <= $limite;
						}
					);
					break;

				case 'minimo':
					$minimo = (float) $valor;
					$linhas = array_filter(
						$linhas,
						static function ( $linha ) use ( $coluna, $minimo ) {
							return (float) ( $linha[ $coluna ] ?? 0 ) >= $minimo;
						}
					);
					break;
			}
		}

		return array_values( $linhas );
	}

	/**
	 * Ordena as linhas por uma coluna.
	 *
	 * @param array  $linhas  Linhas.
	 * @param string $coluna  Id da coluna.
	 * @param string $direcao 'asc' ou 'desc'.
	 * @return array
	 */
	protected function ordenar( array $linhas, string $coluna, string $direcao ): array {
		$tipo     = $this->colunas()[ $coluna ]['tipo'] ?? 'texto';
		$numerico = in_array( $tipo, array( 'numero', 'decimal', 'bool' ), true );
		$sinal    = 'desc' === $direcao ? -1 : 1;

		usort(
			$linhas,
			static function ( $a, $b ) use ( $coluna, $numerico, $sinal ) {
				$va = $a[ $coluna ] ?? null;
				$vb = $b[ $coluna ] ?? null;
				// Vazios sempre no fim, nos dois sentidos.
				if ( null === $va || '' === $va ) {
					return ( null === $vb || '' === $vb ) ? 0 : 1;
				}
				if ( null === $vb || '' === $vb ) {
					return -1;
				}
				if ( $numerico ) {
					return $sinal * ( (float) $va <=> (float) $vb );
				}
				return $sinal * strnatcasecmp( self::normalizar( (string) $va ), self::normalizar( (string) $vb ) );
			}
		);

		return $linhas;
	}

	/**
	 * Valida a coluna e a direção de ordenação.
	 *
	 * @param string $ordem   Coluna pedida.
	 * @param string $direcao Direção pedida.
	 * @return array{0:string,1:string}
	 */
	public function sanear_ordem( string $ordem, string $direcao ): array {
		$padrao = $this->ordem_padrao();
		if ( ! array_key_exists( $ordem, $this->colunas() ) ) {
			return $padrao;
		}
		return array( $ordem, 'desc' === $direcao ? 'desc' : 'asc' );
	}

	/**
	 * Coluna que vira link para o item no painel do WordPress: a primeira entre título, nome e material,
	 * quando a lista tem a coluna "link". Vazio se não houver.
	 *
	 * @return string
	 */
	public function coluna_principal(): string {
		$colunas = $this->colunas();
		if ( ! isset( $colunas['link'] ) ) {
			return '';
		}
		foreach ( array( 'titulo', 'nome', 'material' ) as $id ) {
			if ( isset( $colunas[ $id ] ) ) {
				return $id;
			}
		}
		return '';
	}

	/**
	 * Consulta paginada.
	 *
	 * @param array  $filtros      Filtros saneados.
	 * @param string $ordem        Coluna (saneada).
	 * @param string $direcao      Direção (saneada).
	 * @param int    $deslocamento Primeira linha.
	 * @param int    $limite       Quantidade de linhas.
	 * @param bool   $completo     Também preenche as colunas que não aparecem na tela (exportação).
	 * @return array{total:int,linhas:array}
	 */
	public function consultar( array $filtros, string $ordem, string $direcao, int $deslocamento, int $limite, bool $completo = false ): array {
		$linhas = $this->ordenar( $this->filtrar( $this->linhas(), $filtros ), $ordem, $direcao );
		$pagina = array_slice( $linhas, max( 0, $deslocamento ), max( 1, $limite ) );

		return array(
			'total'  => count( $linhas ),
			'linhas' => $this->completar( $pagina, $completo ),
		);
	}

	/**
	 * Acrescenta às linhas de uma página os dados lidos sob demanda (por exemplo, dados pessoais na origem).
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação (todas as colunas) ou tela (só as visíveis).
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		return $linhas;
	}

	/**
	 * Quantidade de linhas depois dos filtros.
	 *
	 * @param array $filtros Filtros saneados.
	 * @return int
	 */
	public function contar( array $filtros ): int {
		return count( $this->filtrar( $this->linhas(), $filtros ) );
	}

	/**
	 * Filtros em texto legível, para a aba de metadados e o registro de exportações.
	 *
	 * @param array $filtros Filtros saneados.
	 * @return array<string,string> Rótulo => valor.
	 */
	public function descrever_filtros( array $filtros ): array {
		$texto = array();
		foreach ( $this->filtros() as $id => $filtro ) {
			if ( ! isset( $filtros[ $id ] ) ) {
				continue;
			}
			$valor = $filtros[ $id ];
			if ( 'select' === $filtro['tipo'] ) {
				$valor = (string) ( $filtro['opcoes'][ $valor ] ?? $valor );
			}
			$texto[ $filtro['rotulo'] ] = $valor;
		}
		return $texto;
	}

	/**
	 * Configuração enviada ao JavaScript da tela.
	 *
	 * @return array
	 */
	public function para_js(): array {
		$colunas   = array();
		$principal = $this->coluna_principal();
		foreach ( $this->colunas() as $id => $coluna ) {
			$colunas[] = array(
				'link'        => $principal === $id ? 'link' : '',
				'id'          => $id,
				'rotulo'      => $coluna['rotulo'],
				'tipo'        => $coluna['tipo'] ?? 'texto',
				'privacidade' => $coluna['privacidade'] ?? 'publico',
				'visivel'     => $coluna['visivel'] ?? true,
			);
		}

		$filtros = array();
		foreach ( $this->filtros() as $id => $filtro ) {
			$opcoes = array();
			foreach ( $filtro['opcoes'] ?? array() as $valor => $rotulo ) {
				$opcoes[] = array(
					'valor'  => (string) $valor,
					'rotulo' => (string) $rotulo,
				);
			}
			$filtros[] = array(
				'id'     => $id,
				'rotulo' => $filtro['rotulo'],
				'tipo'   => $filtro['tipo'],
				'opcoes' => $opcoes,
			);
		}

		list( $ordem, $direcao ) = $this->ordem_padrao();

		return array(
			'id'        => $this->id(),
			'titulo'    => $this->titulo(),
			'descricao' => $this->descricao(),
			'colunas'   => $colunas,
			'filtros'   => $filtros,
			'ordem'     => $ordem,
			'direcao'   => $direcao,
		);
	}

	/**
	 * Normaliza texto para busca e ordenação: sem acentos e em minúsculas.
	 *
	 * @param string $texto Texto.
	 * @return string
	 */
	protected static function normalizar( string $texto ): string {
		return strtolower( remove_accents( $texto ) );
	}
}
