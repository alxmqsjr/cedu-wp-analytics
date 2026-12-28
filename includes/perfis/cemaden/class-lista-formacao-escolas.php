<?php
/**
 * Lista: escolas e instituições dos estudantes do Moodle.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;
use CeduWPA\Listas\Lista;

/**
 * Uma linha por INEP ou CNPJ informado no cadastro do Moodle.
 */
final class Lista_Formacao_Escolas extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'formacao_escolas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Escolas dos estudantes', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		/* translators: %s: edição da campanha. */
		return sprintf( __( 'Instituições com INEP ou CNPJ no cadastro do Moodle. "Inscrições" conta as da campanha %s com o mesmo código. "Na Rede" diz se há uma instituição publicada no portal com esse código; as cadastradas sem INEP nem CNPJ não são reconhecidas.', 'cedu-wp-analytics' ), Formacao::dados()['edicao'] ?? '' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$coluna = static function ( string $rotulo, string $tipo = 'texto' ): array {
			return array(
				'rotulo' => $rotulo,
				'tipo'   => $tipo,
			);
		};
		return array(
			'nome'         => $coluna( __( 'Instituição', 'cedu-wp-analytics' ) ),
			'codigo'       => $coluna( __( 'INEP ou CNPJ', 'cedu-wp-analytics' ) ),
			'municipio'    => $coluna( __( 'Município', 'cedu-wp-analytics' ) ),
			'uf'           => $coluna( __( 'UF', 'cedu-wp-analytics' ) ),
			'alunos'       => $coluna( __( 'Estudantes', 'cedu-wp-analytics' ), 'numero' ),
			'certificados' => $coluna( __( 'Certificados', 'cedu-wp-analytics' ), 'numero' ),
			'inscricoes'   => $coluna( __( 'Inscrições', 'cedu-wp-analytics' ), 'numero' ),
			'rede'         => $coluna( __( 'Na Rede', 'cedu-wp-analytics' ), 'bool' ),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'rede'       => array(
				'rotulo' => __( 'Na Rede', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
					'0' => __( 'Não', 'cedu-wp-analytics' ),
				),
			),
			'uf'         => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_intersect_key( Municipios::NOMES_UF, array_flip( array_filter( array_column( $this->linhas(), 'uf' ) ) ) ),
			),
			'inscricoes' => array(
				'rotulo' => __( 'Inscrições, no mínimo', 'cedu-wp-analytics' ),
				'tipo'   => 'minimo',
				'coluna' => 'inscricoes',
			),
			'busca'      => array(
				'rotulo'  => __( 'Buscar instituição, código ou município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'nome', 'codigo', 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'alunos', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return Formacao::dados()['escolas'] ?? array();
	}
}
