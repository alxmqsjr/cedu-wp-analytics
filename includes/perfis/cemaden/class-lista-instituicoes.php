<?php
/**
 * Lista: instituições da Rede.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;
use CeduWPA\Listas\Lista;

/**
 * Uma linha por instituição (CPT organizacao), com local, origem do local e cadastro.
 */
final class Lista_Instituicoes extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'instituicoes';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Instituições da Rede', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Instituições publicadas e em rascunho. "Origem do local" diz se a UF e o município vêm do cadastro ou foram deduzidos pela coordenada (instituições migradas do sistema antigo).', 'cedu-wp-analytics' );
	}

	/**
	 * Rótulos da origem do local.
	 *
	 * @return array<string,string>
	 */
	public static function origens(): array {
		return array(
			'organizacao' => __( 'Cadastro', 'cedu-wp-analytics' ),
			'coordenada'  => __( 'Deduzido pela coordenada', 'cedu-wp-analytics' ),
			''            => __( 'Sem local', 'cedu-wp-analytics' ),
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$texto = static function ( string $rotulo, bool $visivel = true ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => 'texto',
				'visivel' => $visivel,
			);
		};
		$sim   = static function ( string $rotulo, bool $visivel = true ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => 'bool',
				'visivel' => $visivel,
			);
		};
		return array(
			'id'        => array(
				'rotulo'  => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'nome'      => $texto( __( 'Instituição', 'cedu-wp-analytics' ) ),
			'tipo'      => $texto( __( 'Tipo', 'cedu-wp-analytics' ) ),
			'uf'        => $texto( __( 'UF', 'cedu-wp-analytics' ) ),
			'municipio' => $texto( __( 'Município', 'cedu-wp-analytics' ) ),
			'regiao'    => $texto( __( 'Região', 'cedu-wp-analytics' ), false ),
			'origem'    => $texto( __( 'Origem do local', 'cedu-wp-analytics' ) ),
			'ibge'      => array(
				'rotulo'  => __( 'Código IBGE', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'situacao'  => $texto( __( 'Situação', 'cedu-wp-analytics' ) ),
			'criada'    => array(
				'rotulo' => __( 'Cadastrada em', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'legada'    => $sim( __( 'Migrada do sistema antigo', 'cedu-wp-analytics' ), false ),
			'app'       => $sim( __( 'Aderiu ao app', 'cedu-wp-analytics' ) ),
			'inep'      => $sim( __( 'Tem INEP', 'cedu-wp-analytics' ), false ),
			'cnpj'      => $sim( __( 'Tem CNPJ', 'cedu-wp-analytics' ), false ),
			'ponto'     => $sim( __( 'Tem coordenada', 'cedu-wp-analytics' ), false ),
			'link'      => array(
				'rotulo'  => __( 'Link', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$tipos = array();
		foreach ( $this->linhas() as $l ) {
			if ( '' !== (string) $l['tipo'] ) {
				$tipos[ $l['tipo'] ] = $l['tipo'];
			}
		}
		ksort( $tipos );
		$origens = array_values( self::origens() );
		$sim_nao = array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);

		return array(
			'situacao' => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					__( 'Publicada', 'cedu-wp-analytics' ) => __( 'Publicada', 'cedu-wp-analytics' ),
					__( 'Rascunho', 'cedu-wp-analytics' )  => __( 'Rascunho', 'cedu-wp-analytics' ),
				),
			),
			'tipo'     => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $tipos,
			),
			'regiao'   => array(
				'rotulo' => __( 'Região', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( array_unique( Municipios::REGIOES ), array_unique( Municipios::REGIOES ) ),
			),
			'uf'       => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => Municipios::NOMES_UF,
			),
			'origem'   => array(
				'rotulo' => __( 'Origem do local', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( $origens, $origens ),
			),
			'app'      => array(
				'rotulo' => __( 'Aderiu ao app', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'ponto'    => array(
				'rotulo' => __( 'Tem coordenada', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'busca'    => array(
				'rotulo'  => __( 'Buscar instituição ou município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'nome', 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'criada', 'desc' );
	}

	/**
	 * O link é montado só para as linhas da página (evita uma consulta por instituição).
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		foreach ( $linhas as &$linha ) {
			$linha['link'] = \CeduWPA\Formato::link_post( (int) $linha['id'] );
		}
		unset( $linha );
		return $linhas;
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$origens = self::origens();
		$saida   = array();
		foreach ( Instituicoes::todas() as $i ) {
			if ( ! in_array( $i['status'], array( 'publish', 'draft' ), true ) ) {
				continue;
			}
			$saida[] = array(
				'id'        => $i['id'],
				'nome'      => $i['nome'],
				'tipo'      => $i['tipo'],
				'uf'        => $i['uf'],
				'municipio' => $i['municipio'],
				'regiao'    => $i['regiao'],
				'origem'    => $origens[ $i['origem'] ] ?? $i['origem'],
				'ibge'      => $i['ibge'],
				'situacao'  => 'publish' === $i['status'] ? __( 'Publicada', 'cedu-wp-analytics' ) : __( 'Rascunho', 'cedu-wp-analytics' ),
				'criada'    => $i['criada'],
				'legada'    => $i['legada'],
				'app'       => $i['app'],
				'inep'      => $i['inep'],
				'cnpj'      => $i['cnpj'],
				'ponto'     => $i['ponto'],
				'link'      => '',
			);
		}
		return $saida;
	}
}
