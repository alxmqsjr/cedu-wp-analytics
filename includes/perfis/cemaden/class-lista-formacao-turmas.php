<?php
/**
 * Lista: turmas do Moodle e a participação dos estudantes na campanha.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Listas\Lista;

/**
 * Um curso do Moodle por linha. Quem fez mais de um curso conta em cada um.
 */
final class Lista_Formacao_Turmas extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'formacao_turmas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Turmas', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		/* translators: %s: edição da campanha. */
		return sprintf( __( 'Cursos do Moodle com estudantes, sem os modelos. "Com inscrição" e "Só a escola" são da campanha %s. Uma turma com poucos CPFs é reconhecida quase só pelo e-mail, e o número dela pode estar abaixo do real.', 'cedu-wp-analytics' ), Formacao::dados()['edicao'] ?? '' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$coluna = static function ( string $rotulo, string $tipo = 'numero', bool $visivel = true ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => $tipo,
				'visivel' => $visivel,
			);
		};
		return array(
			'nome'         => $coluna( __( 'Curso', 'cedu-wp-analytics' ), 'texto' ),
			'linha'        => $coluna( __( 'Linha', 'cedu-wp-analytics' ), 'texto', false ),
			'edicao'       => $coluna( __( 'Edição do curso', 'cedu-wp-analytics' ), 'texto', false ),
			'inicio'       => $coluna( __( 'Início', 'cedu-wp-analytics' ), 'data' ),
			'fim'          => $coluna( __( 'Fim', 'cedu-wp-analytics' ), 'data', false ),
			'alunos'       => $coluna( __( 'Estudantes', 'cedu-wp-analytics' ) ),
			'certificados' => $coluna( __( 'Certificados', 'cedu-wp-analytics' ) ),
			'com_cpf'      => $coluna( __( 'Com CPF válido', 'cedu-wp-analytics' ) ),
			'inscritos'    => $coluna( __( 'Com inscrição', 'cedu-wp-analytics' ) ),
			'pct'          => $coluna( __( '% com inscrição', 'cedu-wp-analytics' ), 'decimal' ),
			'so_escola'    => $coluna( __( 'Só a escola', 'cedu-wp-analytics' ) ),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$linhas = array_unique( array_filter( array_column( $this->linhas(), 'linha' ) ) );
		sort( $linhas );
		return array(
			'linha' => array(
				'rotulo' => __( 'Linha', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( $linhas, $linhas ),
			),
			'busca' => array(
				'rotulo'  => __( 'Buscar curso', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'nome' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'inicio', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return array_map(
			static function ( $t ) {
				$t['pct'] = $t['alunos'] ? round( 100 * $t['inscritos'] / $t['alunos'], 1 ) : null;
				return $t;
			},
			Formacao::dados()['turmas'] ?? array()
		);
	}
}
