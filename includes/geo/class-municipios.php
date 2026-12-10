<?php
/**
 * Municípios e UFs do Brasil (tabela do IBGE, sem chamadas externas).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Geo;

defined( 'ABSPATH' ) || exit;

use const CeduWPA\DIR;

/**
 * Normaliza "município + UF" em texto livre para o código IBGE, e deriva região e sede mais próxima.
 *
 * A regra de casamento é a mesma do plugin CEdu Mapa da Rede: nome inteiro, primeiro item de uma lista
 * ("Fortaleza, Pacajus") ou prefixo único com 5 letras ou mais; regiões administrativas do DF caem em Brasília.
 */
final class Municipios {

	/**
	 * UF => região.
	 */
	const REGIOES = array(
		'AC' => 'Norte',
		'AM' => 'Norte',
		'AP' => 'Norte',
		'PA' => 'Norte',
		'RO' => 'Norte',
		'RR' => 'Norte',
		'TO' => 'Norte',
		'AL' => 'Nordeste',
		'BA' => 'Nordeste',
		'CE' => 'Nordeste',
		'MA' => 'Nordeste',
		'PB' => 'Nordeste',
		'PE' => 'Nordeste',
		'PI' => 'Nordeste',
		'RN' => 'Nordeste',
		'SE' => 'Nordeste',
		'DF' => 'Centro-Oeste',
		'GO' => 'Centro-Oeste',
		'MS' => 'Centro-Oeste',
		'MT' => 'Centro-Oeste',
		'ES' => 'Sudeste',
		'MG' => 'Sudeste',
		'RJ' => 'Sudeste',
		'SP' => 'Sudeste',
		'PR' => 'Sul',
		'RS' => 'Sul',
		'SC' => 'Sul',
	);

	/**
	 * UF => nome por extenso.
	 */
	const NOMES_UF = array(
		'AC' => 'Acre',
		'AL' => 'Alagoas',
		'AM' => 'Amazonas',
		'AP' => 'Amapá',
		'BA' => 'Bahia',
		'CE' => 'Ceará',
		'DF' => 'Distrito Federal',
		'ES' => 'Espírito Santo',
		'GO' => 'Goiás',
		'MA' => 'Maranhão',
		'MG' => 'Minas Gerais',
		'MS' => 'Mato Grosso do Sul',
		'MT' => 'Mato Grosso',
		'PA' => 'Pará',
		'PB' => 'Paraíba',
		'PE' => 'Pernambuco',
		'PI' => 'Piauí',
		'PR' => 'Paraná',
		'RJ' => 'Rio de Janeiro',
		'RN' => 'Rio Grande do Norte',
		'RO' => 'Rondônia',
		'RR' => 'Roraima',
		'RS' => 'Rio Grande do Sul',
		'SC' => 'Santa Catarina',
		'SE' => 'Sergipe',
		'SP' => 'São Paulo',
		'TO' => 'Tocantins',
	);

	/**
	 * Índice UF => nome normalizado => [lat, lng, nome oficial, código IBGE].
	 *
	 * @var array<string,array<string,array>>|null
	 */
	private static ?array $indice = null;

	/**
	 * Código IBGE => [nome, UF, lat, lng].
	 *
	 * @var array<int,array>|null
	 */
	private static ?array $por_codigo = null;

	/**
	 * Sigla da UF a partir de sigla ou nome por extenso ("Pernambuco", "pe", "São Paulo").
	 *
	 * @param string $texto Texto livre.
	 * @return string Sigla ou vazio.
	 */
	public static function uf( string $texto ): string {
		$texto = trim( $texto );
		if ( '' === $texto ) {
			return '';
		}
		$sigla = strtoupper( $texto );
		if ( isset( self::REGIOES[ $sigla ] ) ) {
			return $sigla;
		}
		// Nomes das UFs normalizados uma vez por requisição.
		static $por_nome = null;
		if ( null === $por_nome ) {
			$por_nome = array();
			foreach ( self::NOMES_UF as $uf => $nome ) {
				$por_nome[ self::normalizar( $nome ) ] = $uf;
			}
		}
		return $por_nome[ self::normalizar( $texto ) ] ?? '';
	}

	/**
	 * Região da UF.
	 *
	 * @param string $uf Sigla.
	 * @return string
	 */
	public static function regiao( string $uf ): string {
		return self::REGIOES[ strtoupper( $uf ) ] ?? '';
	}

	/**
	 * Procura a sede do município.
	 *
	 * @param string $municipio Nome do município (texto livre; aceita "Cidade - UF").
	 * @param string $uf        Sigla ou nome da UF.
	 * @return array{lat:float,lng:float,nome:string,uf:string,ibge:int}|null
	 */
	public static function localizar( string $municipio, string $uf ): ?array {
		// Muitos cadastros repetem a mesma cidade: o resultado é guardado por requisição.
		static $feitos = array();
		$memo          = $municipio . '|' . $uf;
		if ( array_key_exists( $memo, $feitos ) ) {
			return $feitos[ $memo ];
		}
		if ( count( $feitos ) > 20000 ) {
			$feitos = array();
		}
		$feitos[ $memo ] = self::localizar_sem_memo( $municipio, $uf );
		return $feitos[ $memo ];
	}

	/**
	 * Procura a sede do município, sem memória.
	 *
	 * @param string $municipio Nome como digitado.
	 * @param string $uf        UF (sigla ou nome).
	 * @return array|null
	 */
	private static function localizar_sem_memo( string $municipio, string $uf ): ?array {
		// Nomes de município têm até ~35 letras; cortar antes das regex limita o custo com entradas enormes.
		$municipio = trim( wp_strip_all_tags( mb_substr( $municipio, 0, 120 ) ) );
		$uf        = self::uf( mb_substr( $uf, 0, 30 ) );

		// "Recife - PE", "Recife/PE", "Recife (PE)": separa a UF do nome.
		if ( preg_match( '/^(.+?)\s*(?:[-\/,]|\()\s*([A-Za-z]{2})\)?\s*$/u', $municipio, $m ) ) {
			$sigla = strtoupper( $m[2] );
			if ( isset( self::REGIOES[ $sigla ] ) ) {
				$municipio = $m[1];
				$uf        = '' === $uf ? $sigla : $uf;
			}
		}

		$indice = self::indice();
		if ( '' === $municipio || ! isset( $indice[ $uf ] ) ) {
			return null;
		}

		$chave = self::encontrar( $municipio, $indice[ $uf ] );

		// O DF tem um único município; regiões administrativas (Ceilândia etc.) ficam em Brasília.
		if ( null === $chave && 'DF' === $uf && 1 === count( $indice['DF'] ) ) {
			$chave = array_key_first( $indice['DF'] );
		}

		if ( null === $chave ) {
			return null;
		}

		list( $lat, $lng, $nome, $ibge ) = $indice[ $uf ][ $chave ];

		return array(
			'lat'  => (float) $lat,
			'lng'  => (float) $lng,
			'nome' => $nome,
			'uf'   => $uf,
			'ibge' => (int) $ibge,
		);
	}

	/**
	 * Sede municipal mais próxima de uma coordenada (para registros que só têm latitude e longitude).
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return array{lat:float,lng:float,nome:string,uf:string,ibge:int}|null Null se estiver fora do Brasil.
	 */
	public static function mais_proximo( float $lat, float $lng ): ?array {
		if ( $lat > 6 || $lat < -34.5 || $lng < -74.5 || $lng > -28 ) {
			return null;
		}
		$cos   = cos( deg2rad( $lat ) );
		$col   = (int) floor( $lat );
		$lin   = (int) floor( $lng );
		$grade = self::grade();

		// Primeiro, as 9 células de 1° em volta do ponto. Se o achado estiver a menos de "meia célula" na
		// métrica usada, nenhum município fora delas pode estar mais perto; senão, procura no país todo.
		$vizinhos = array();
		for ( $i = -1; $i <= 1; $i++ ) {
			for ( $j = -1; $j <= 1; $j++ ) {
				foreach ( $grade[ ( $col + $i ) . ':' . ( $lin + $j ) ] ?? array() as $item ) {
					$vizinhos[] = $item;
				}
			}
		}
		list( $melhor, $distancia ) = self::mais_perto( $vizinhos, $lat, $lng, $cos );
		$alcance                    = min( $lat - $col, $col + 1 - $lat, ( $lng - $lin ) * $cos, ( $lin + 1 - $lng ) * $cos ) + $cos;
		if ( null === $melhor || $distancia > $alcance * $alcance ) {
			list( $melhor ) = self::mais_perto( array_merge( ...array_values( $grade ) ), $lat, $lng, $cos );
		}
		return $melhor;
	}

	/**
	 * O mais perto de um ponto numa lista de municípios.
	 *
	 * @param array $itens Itens array( uf, dados ).
	 * @param float $lat   Latitude.
	 * @param float $lng   Longitude.
	 * @param float $cos   Cosseno da latitude.
	 * @return array{0:array|null,1:float}
	 */
	private static function mais_perto( array $itens, float $lat, float $lng, float $cos ): array {
		$melhor    = null;
		$distancia = PHP_FLOAT_MAX;
		foreach ( $itens as list( $uf, $dados ) ) {
			$dy = $dados[0] - $lat;
			$dx = ( $dados[1] - $lng ) * $cos;
			$d  = $dx * $dx + $dy * $dy;
			if ( $d < $distancia ) {
				$distancia = $d;
				$melhor    = array(
					'lat'  => (float) $dados[0],
					'lng'  => (float) $dados[1],
					'nome' => $dados[2],
					'uf'   => $uf,
					'ibge' => (int) $dados[3],
				);
			}
		}
		return array( $melhor, $distancia );
	}

	/**
	 * Municípios agrupados em células de 1° (latitude:longitude), montada uma vez por requisição.
	 *
	 * @return array<string,array>
	 */
	private static function grade(): array {
		static $grade = null;
		if ( null === $grade ) {
			$grade = array();
			foreach ( self::indice() as $uf => $municipios ) {
				foreach ( $municipios as $dados ) {
					$grade[ (int) floor( $dados[0] ) . ':' . (int) floor( $dados[1] ) ][] = array( $uf, $dados );
				}
			}
		}
		return $grade;
	}

	/**
	 * Dados de um município pelo código IBGE.
	 *
	 * @param int $codigo Código IBGE.
	 * @return array{nome:string,uf:string,lat:float,lng:float}|null
	 */
	public static function por_codigo( int $codigo ): ?array {
		if ( null === self::$por_codigo ) {
			self::$por_codigo = array();
			foreach ( self::indice() as $uf => $municipios ) {
				foreach ( $municipios as $dados ) {
					self::$por_codigo[ (int) $dados[3] ] = array(
						'nome' => $dados[2],
						'uf'   => $uf,
						'lat'  => (float) $dados[0],
						'lng'  => (float) $dados[1],
					);
				}
			}
		}
		return self::$por_codigo[ $codigo ] ?? null;
	}

	/**
	 * Casa o texto com um município da UF.
	 *
	 * @param string $municipio Texto livre.
	 * @param array  $da_uf     Índice da UF (nome normalizado => dados).
	 * @return string|null Chave no índice.
	 */
	private static function encontrar( string $municipio, array $da_uf ): ?string {
		$candidatos = array_unique(
			array(
				self::normalizar( $municipio ),
				self::normalizar( (string) preg_split( '/\s*(?:[,;\/]|\s+e\s+)\s*/u', $municipio )[0] ),
			)
		);

		foreach ( $candidatos as $chave ) {
			if ( isset( $da_uf[ $chave ] ) ) {
				return $chave;
			}
		}

		foreach ( $candidatos as $chave ) {
			if ( strlen( $chave ) < 5 ) {
				continue;
			}
			$achados = array_filter(
				array_keys( $da_uf ),
				static function ( $nome ) use ( $chave ) {
					return 0 === strpos( (string) $nome, $chave );
				}
			);
			if ( 1 === count( $achados ) ) {
				return (string) reset( $achados );
			}
		}

		return null;
	}

	/**
	 * Normaliza nomes para comparação: sem acentos, caixa, pontuação e espaços.
	 *
	 * @param string $texto Texto livre.
	 * @return string
	 */
	public static function normalizar( string $texto ): string {
		$texto = remove_accents( html_entity_decode( $texto, ENT_QUOTES, 'UTF-8' ) );
		return (string) preg_replace( '/[^a-z0-9]+/', '', strtolower( $texto ) );
	}

	/**
	 * Carrega o índice uma vez por requisição.
	 *
	 * @return array<string,array<string,array>>
	 */
	private static function indice(): array {
		if ( null === self::$indice ) {
			$dados        = require DIR . '/includes/geo/data/municipios.php';
			self::$indice = array();
			foreach ( $dados as $uf => $lista ) {
				foreach ( $lista as $linha ) {
					self::$indice[ $uf ][ self::normalizar( $linha[0] ) ] = array( $linha[1], $linha[2], $linha[0], $linha[3] );
				}
			}
		}
		return self::$indice;
	}
}
