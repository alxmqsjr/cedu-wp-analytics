<?php
/**
 * Módulo: Rede (instituições cadastradas no portal).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Formato;
use CeduWPA\Geo\Mapa;
use CeduWPA\Modulos\Modulo;

/**
 * Instituições da Rede CEdu: onde estão, de que tipo, como cresceram e o que falta no cadastro.
 */
final class Modulo_Rede extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'rede';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Instituições', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'As instituições cadastradas na Rede: onde estão, de que tipo são, como a Rede cresceu e o que falta nos cadastros.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Instituicoes() );
	}

	/**
	 * Itens de barras a partir de uma contagem.
	 *
	 * @param array<string,int> $contagem Rótulo => total.
	 * @return array
	 */
	private static function itens( array $contagem ): array {
		arsort( $contagem );
		$itens = array();
		foreach ( $contagem as $rotulo => $total ) {
			$itens[] = array(
				'rotulo' => (string) $rotulo,
				'valor'  => $total,
			);
		}
		return $itens;
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$todas      = Instituicoes::todas();
		$publicadas = array_filter(
			$todas,
			static function ( $i ) {
				return 'publish' === $i['status'];
			}
		);
		$rascunhos  = count(
			array_filter(
				$todas,
				static function ( $i ) {
					return 'draft' === $i['status'];
				}
			)
		);

		$ufs        = array();
		$municipios = array();
		$tipos      = array();
		$regioes    = array();
		$origens    = array();
		$conta      = array(
			'app'        => 0,
			'inep'       => 0,
			'cnpj'       => 0,
			'coordenada' => 0,
			'sem_local'  => 0,
			'sem_ponto'  => 0,
		);
		$rotulos_o  = Lista_Instituicoes::origens();
		foreach ( $publicadas as $i ) {
			if ( $i['uf'] ) {
				$ufs[ $i['uf'] ] = ( $ufs[ $i['uf'] ] ?? 0 ) + 1;
			}
			if ( $i['ibge'] ) {
				$municipios[ $i['ibge'] ] = ( $municipios[ $i['ibge'] ] ?? 0 ) + 1;
			}
			$tipo               = '' !== (string) $i['tipo'] ? $i['tipo'] : __( '(não informado)', 'cedu-wp-analytics' );
			$tipos[ $tipo ]     = ( $tipos[ $tipo ] ?? 0 ) + 1;
			$regiao             = $i['regiao'] ? $i['regiao'] : __( '(sem local)', 'cedu-wp-analytics' );
			$regioes[ $regiao ] = ( $regioes[ $regiao ] ?? 0 ) + 1;
			$origem             = $rotulos_o[ $i['origem'] ] ?? $i['origem'];
			$origens[ $origem ] = ( $origens[ $origem ] ?? 0 ) + 1;

			$conta['app']        += $i['app'] ? 1 : 0;
			$conta['inep']       += $i['inep'] ? 1 : 0;
			$conta['cnpj']       += $i['cnpj'] ? 1 : 0;
			$conta['coordenada'] += 'coordenada' === $i['origem'] ? 1 : 0;
			$conta['sem_local']  += $i['uf'] ? 0 : 1;
			$conta['sem_ponto']  += $i['ponto'] ? 0 : 1;
		}
		$total = count( $publicadas );

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Instituições publicadas', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $total ),
					/* translators: %s: quantidade de rascunhos. */
					'detalhe' => sprintf( __( '%s em rascunho', 'cedu-wp-analytics' ), Formato::numero( $rascunhos ) ),
				),
				array(
					'rotulo'  => __( 'Municípios', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( count( $municipios ) ),
					/* translators: %s: quantidade de UFs. */
					'detalhe' => sprintf( __( 'em %s UFs', 'cedu-wp-analytics' ), Formato::numero( count( $ufs ) ) ),
				),
				array(
					'rotulo'  => __( 'Aderiram ao app', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $conta['app'] ),
					'detalhe' => __( 'Dados à Prova d\'Água', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Com INEP ou CNPJ', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $conta['inep'] ) . ' / ' . Formato::numero( $conta['cnpj'] ),
					'detalhe' => __( 'INEP / CNPJ válidos', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Local deduzido', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $conta['coordenada'] ),
					'detalhe' => __( 'migradas, pela coordenada', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Sem local', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $conta['sem_local'] ),
					/* translators: %s: quantidade sem coordenada. */
					'detalhe' => sprintf( __( '%s sem coordenada', 'cedu-wp-analytics' ), Formato::numero( $conta['sem_ponto'] ) ),
					'tom'     => $conta['sem_local'] > 0 ? 'aviso' : 'ok',
					'link'    => '#lista-instituicoes',
				),
			)
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Onde estão as instituições', 'cedu-wp-analytics' ), __( 'Instituições publicadas. Cor da UF pela quantidade; cada ponto é um município.', 'cedu-wp-analytics' ) );
		Mapa::desenhar(
			$ufs,
			array_map(
				static function ( $ibge, $n ) {
					return array(
						'ibge'  => (int) $ibge,
						'total' => (int) $n,
					);
				},
				array_keys( $municipios ),
				$municipios
			),
			__( 'Mapa do Brasil com a quantidade de instituições por UF e por município', 'cedu-wp-analytics' )
		);
		Visao::fechar_cartao();
		echo '<div>';
		Visao::abrir_cartao( __( 'Por tipo', 'cedu-wp-analytics' ) );
		Visao::barras( self::itens( $tipos ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por região', 'cedu-wp-analytics' ) );
		Visao::barras( self::itens( $regioes ) );
		Visao::fechar_cartao();
		echo '</div>';
		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->crescimento( $publicadas );
		Visao::abrir_cartao( __( 'Origem do local', 'cedu-wp-analytics' ), __( 'As instituições migradas do sistema antigo não têm UF nem município no cadastro: o painel usa a sede municipal mais próxima da coordenada.', 'cedu-wp-analytics' ) );
		Visao::barras( self::itens( $origens ) );
		Visao::fechar_cartao();
		echo '</div>';

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}

	/**
	 * Instituições novas por ano e o total acumulado.
	 *
	 * @param array $publicadas Instituições publicadas.
	 * @return void
	 */
	private function crescimento( array $publicadas ): void {
		$anos = array();
		foreach ( $publicadas as $i ) {
			$ano = substr( (string) $i['criada'], 0, 4 );
			if ( preg_match( '/^\d{4}$/', $ano ) ) {
				$anos[ $ano ] = ( $anos[ $ano ] ?? 0 ) + 1;
			}
		}
		ksort( $anos );
		if ( $anos ) {
			$anos = array_replace( array_fill_keys( array_map( 'strval', range( (int) array_key_first( $anos ), (int) array_key_last( $anos ) ) ), 0 ), $anos );
		}
		$acumulado = array();
		$soma      = 0;
		foreach ( $anos as $n ) {
			$soma       += $n;
			$acumulado[] = $soma;
		}

		Visao::abrir_cartao( __( 'Crescimento da Rede', 'cedu-wp-analytics' ), __( 'Instituições novas por ano e o total acumulado. Para as migradas, vale a data de criação no sistema antigo.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'rede-crescimento',
			__( 'Instituições novas por ano', 'cedu-wp-analytics' ),
			'bar',
			array_keys( $anos ),
			array(
				array(
					'rotulo'  => __( 'Novas', 'cedu-wp-analytics' ),
					'valores' => array_values( $anos ),
				),
				array(
					'rotulo'  => __( 'Total acumulado', 'cedu-wp-analytics' ),
					'valores' => $acumulado,
				),
			)
		);
		Visao::fechar_cartao();
	}
}
