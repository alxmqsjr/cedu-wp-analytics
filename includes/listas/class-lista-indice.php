<?php
/**
 * Base das listas que leem o índice de campanhas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Fonte;
use CeduWPA\Campanhas\Indice;

/**
 * Colunas e filtros comuns, rótulo da fonte, link para o registro e dados pessoais lidos na origem.
 */
abstract class Lista_Indice extends Lista_Sql {

	/**
	 * Colunas pessoais e seu nível de privacidade.
	 */
	const PESSOAIS = array(
		'responsavel' => 'pessoal',
		'email'       => 'pessoal',
		'telefone'    => 'pessoal',
		'cpf'         => 'sensivel',
		'cargo'       => 'pessoal',
		'genero'      => 'sensivel',
		'raca_cor'    => 'sensivel',
	);

	/** {@inheritDoc} */
	protected function tabela(): string {
		return Indice::tabela();
	}

	/**
	 * Definição das colunas pessoais (lidas na origem, nunca no índice).
	 *
	 * @param string[] $quais Ids das colunas pessoais desta lista.
	 * @return array
	 */
	protected function colunas_pessoais( array $quais ): array {
		$rotulos = array(
			'responsavel' => __( 'Responsável', 'cedu-wp-analytics' ),
			'email'       => __( 'E-mail', 'cedu-wp-analytics' ),
			'telefone'    => __( 'Telefone', 'cedu-wp-analytics' ),
			'cpf'         => __( 'CPF', 'cedu-wp-analytics' ),
			'cargo'       => __( 'Cargo ou função', 'cedu-wp-analytics' ),
			'genero'      => __( 'Identidade de gênero', 'cedu-wp-analytics' ),
			'raca_cor'    => __( 'Raça/cor', 'cedu-wp-analytics' ),
		);
		$saida   = array();
		foreach ( $quais as $id ) {
			$saida[ $id ] = array(
				'rotulo'        => $rotulos[ $id ],
				'tipo'          => 'texto',
				'privacidade'   => self::PESSOAIS[ $id ],
				// Nome e e-mail aparecem na tela (só administradores); os demais, só na exportação.
				'visivel'       => in_array( $id, array( 'responsavel', 'email' ), true ),
				'pseudonimizar' => in_array( $id, array( 'responsavel', 'email' ), true ),
			);
		}
		return $saida;
	}

	/**
	 * Opções do filtro de fonte (só as que existem neste site).
	 *
	 * @param string $tipo Tipo de registro.
	 * @return array<string,string>
	 */
	protected function opcoes_fonte( string $tipo ): array {
		$opcoes = array();
		foreach ( $this->distintos( 'fonte' ) as $id ) {
			$fonte = Indice::fonte( $id );
			if ( $fonte ) {
				$opcoes[ $id ] = $fonte->rotulo();
			}
		}
		unset( $tipo );
		return $opcoes;
	}

	/**
	 * Opções de sim e não.
	 *
	 * @return array<string,string>
	 */
	protected static function sim_nao(): array {
		return array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);
	}

	/**
	 * Acrescenta aos registros da página os dados lidos sob demanda.
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação (todas as colunas) ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		if ( ! $linhas || ! array_key_exists( 'fonte', $linhas[0] ) ) {
			return $linhas; // Listas agrupadas não têm registro de origem.
		}
		$colunas  = $this->colunas();
		$pessoais = array_intersect_key( $colunas, self::PESSOAIS );
		$ler      = $pessoais && ( $completo || array_filter( wp_list_pluck( $pessoais, 'visivel' ) ) );

		// Ids por fonte, para buscar os dados pessoais de uma vez.
		$por_fonte = array();
		foreach ( $linhas as $linha ) {
			$por_fonte[ $linha['fonte'] ][] = (int) $linha['fonte_id'];
		}
		$dados = array();
		if ( $ler ) {
			foreach ( $por_fonte as $fonte_id => $ids ) {
				$fonte = Indice::fonte( (string) $fonte_id );
				if ( $fonte instanceof Fonte ) {
					$dados[ $fonte_id ] = $fonte->pessoais( $ids );
				}
			}
		}

		foreach ( $linhas as &$linha ) {
			$fonte = Indice::fonte( (string) $linha['fonte'] );
			if ( isset( $colunas['link'] ) ) {
				$linha['link'] = $fonte ? $fonte->link( (int) $linha['fonte_id'] ) : '';
			}
			if ( $ler ) {
				foreach ( array_keys( $pessoais ) as $campo ) {
					$linha[ $campo ] = (string) ( $dados[ $linha['fonte'] ][ (int) $linha['fonte_id'] ][ $campo ] ?? '' );
				}
			}
			$linha['fonte'] = $fonte ? $fonte->rotulo() : $linha['fonte'];
		}
		unset( $linha );

		return $linhas;
	}

	/**
	 * Colunas técnicas comuns (fim da lista, ocultas na tela).
	 *
	 * @return array
	 */
	protected function colunas_tecnicas(): array {
		return array(
			'fonte'    => array(
				'rotulo'  => __( 'Fonte', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'fonte_id' => array(
				'rotulo'  => __( 'Id na fonte', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'link'     => array(
				'rotulo'  => __( 'Link', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}
}
