<?php
/**
 * Mapa do Brasil em SVG: UFs coloridas pela contagem e pontos por município.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Geo;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Formato;

/**
 * Desenha o mapa no servidor (sem JavaScript e sem servidor de mapas).
 */
final class Mapa {

	/**
	 * Extremos do território continental (graus) que correspondem às bordas do SVG.
	 */
	const OESTE = -73.9905;
	const LESTE = -34.7929;
	const NORTE = 5.2717;
	const SUL   = -33.7507;

	/**
	 * Converte latitude e longitude em coordenadas do SVG (projeção equirretangular).
	 *
	 * @param float $lat Latitude.
	 * @param float $lng Longitude.
	 * @return array{0:float,1:float}
	 */
	public static function projetar( float $lat, float $lng ): array {
		$x = ( $lng - self::OESTE ) / ( self::LESTE - self::OESTE ) * Mapa_Dados::LARGURA;
		$y = ( self::NORTE - $lat ) / ( self::NORTE - self::SUL ) * Mapa_Dados::ALTURA;
		return array( round( $x, 1 ), round( $y, 1 ) );
	}

	/**
	 * Nível de cor (0 a 5) de um valor em relação ao máximo.
	 *
	 * @param int $valor  Valor.
	 * @param int $maximo Máximo.
	 * @return int
	 */
	private static function nivel( int $valor, int $maximo ): int {
		if ( $valor <= 0 || $maximo <= 0 ) {
			return 0;
		}
		return max( 1, min( 5, (int) ceil( 5 * $valor / $maximo ) ) );
	}

	/**
	 * Imprime o mapa.
	 *
	 * @param array<string,int> $por_uf        UF => contagem.
	 * @param array<int,array>  $por_municipio Lista de array( ibge, nome, uf, total ).
	 * @param string            $titulo        Título acessível (o que está sendo contado).
	 * @return void
	 */
	public static function desenhar( array $por_uf, array $por_municipio, string $titulo ): void {
		$maximo = $por_uf ? max( $por_uf ) : 0;
		$max_m  = $por_municipio ? max( array_column( $por_municipio, 'total' ) ) : 0;

		echo '<div class="cwpa-mapa">';
		echo '<svg viewBox="0 0 ' . esc_attr( (string) Mapa_Dados::LARGURA ) . ' ' . esc_attr( (string) Mapa_Dados::ALTURA ) . '" role="img" aria-label="' . esc_attr( $titulo ) . '" class="cwpa-mapa-svg">';
		echo '<title>' . esc_html( $titulo ) . '</title>';

		echo '<g class="cwpa-mapa-ufs">';
		foreach ( Mapa_Dados::CAMINHOS as $uf => $caminho ) {
			$valor = (int) ( $por_uf[ $uf ] ?? 0 );
			$nome  = Municipios::NOMES_UF[ $uf ] ?? $uf;
			echo '<path class="cwpa-uf cwpa-nivel-' . esc_attr( (string) self::nivel( $valor, $maximo ) ) . '" d="' . esc_attr( $caminho ) . '">';
			echo '<title>' . esc_html( $nome . ': ' . Formato::numero( $valor ) ) . '</title></path>';
		}
		echo '</g>';

		// Pontos dos municípios: área proporcional à contagem.
		echo '<g class="cwpa-mapa-pontos">';
		usort(
			$por_municipio,
			static function ( $a, $b ) {
				return $b['total'] <=> $a['total'];
			}
		);
		foreach ( $por_municipio as $m ) {
			$dados = Municipios::por_codigo( (int) $m['ibge'] );
			if ( ! $dados ) {
				continue;
			}
			list( $x, $y ) = self::projetar( $dados['lat'], $dados['lng'] );
			$raio          = round( 2 + 7 * sqrt( (int) $m['total'] / max( 1, $max_m ) ), 1 );
			echo '<circle cx="' . esc_attr( (string) $x ) . '" cy="' . esc_attr( (string) $y ) . '" r="' . esc_attr( (string) $raio ) . '">';
			echo '<title>' . esc_html( $dados['nome'] . ' (' . $dados['uf'] . '): ' . Formato::numero( (int) $m['total'] ) ) . '</title></circle>';
		}
		echo '</g>';

		echo '<g class="cwpa-mapa-rotulos" aria-hidden="true">';
		foreach ( Mapa_Dados::ROTULOS as $uf => $posicao ) {
			$escuro = self::nivel( (int) ( $por_uf[ $uf ] ?? 0 ), $maximo ) >= 4;
			echo '<text x="' . esc_attr( (string) $posicao[0] ) . '" y="' . esc_attr( (string) $posicao[1] ) . '" class="' . ( $escuro ? 'cwpa-rotulo-claro' : '' ) . '">' . esc_html( $uf ) . '</text>';
		}
		echo '</g>';
		echo '</svg>';

		echo '<div class="cwpa-mapa-legenda" aria-hidden="true"><span>0</span>';
		for ( $i = 1; $i <= 5; $i++ ) {
			echo '<i class="cwpa-nivel-' . esc_attr( (string) $i ) . '"></i>';
		}
		echo '<span>' . esc_html( Formato::numero( $maximo ) ) . '</span>';
		if ( $por_municipio ) {
			echo '<span class="cwpa-mapa-legenda-ponto">' . esc_html__( '● município (tamanho pela quantidade)', 'cedu-wp-analytics' ) . '</span>';
		}
		echo '</div>';
		echo '</div>';
	}
}
