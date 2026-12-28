<?php
/**
 * Lista: usuários do portal com matrícula em algum curso do Moodle.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Usuarios;
use CeduWPA\Listas\Lista;

/**
 * Um usuário por linha. Quem é estudante no Moodle e não tem conta no portal não aparece.
 */
final class Lista_Formacao_Usuarios extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'formacao_usuarios';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Usuários do portal nos cursos', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Usuários deste site com matrícula em algum curso do Moodle, reconhecidos pelo CPF ou pelo e-mail. Estudantes sem conta aqui não aparecem. "Conferir" marca os casos em que o e-mail e o CPF não apontam para a mesma pessoa.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$coluna = static function ( string $rotulo, string $tipo = 'texto', bool $visivel = true ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => $tipo,
				'visivel' => $visivel,
			);
		};
		$pessoa = array(
			'privacidade'   => 'pessoal',
			'pseudonimizar' => true,
		);
		return array(
			'id'           => $coluna( __( 'Id', 'cedu-wp-analytics' ), 'numero', false ),
			'nome'         => $coluna( __( 'Nome', 'cedu-wp-analytics' ) ) + $pessoa,
			'curso'        => $coluna( __( 'Situação', 'cedu-wp-analytics' ), 'selo' ),
			'email'        => $coluna( __( 'E-mail', 'cedu-wp-analytics' ) ) + $pessoa,
			'cursos'       => $coluna( __( 'Cursos', 'cedu-wp-analytics' ) ),
			'certificados' => $coluna( __( 'Certificados', 'cedu-wp-analytics' ), 'numero' ),
			'papel'        => $coluna( __( 'Papel', 'cedu-wp-analytics' ), 'texto', false ),
			'instituicao'  => $coluna( __( 'Instituição', 'cedu-wp-analytics' ) ),
			'uf'           => $coluna( __( 'UF', 'cedu-wp-analytics' ) ),
			'conferir'     => $coluna( __( 'Conferir', 'cedu-wp-analytics' ), 'bool' ),
			'link'         => $coluna( __( 'Link no painel', 'cedu-wp-analytics' ), 'url', false ),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$opcoes = function ( string $coluna ): array {
			$valores = array();
			foreach ( $this->linhas() as $l ) {
				$valores = array_merge( $valores, array_filter( explode( ' | ', $l[ $coluna ] ) ) );
			}
			$valores = array_unique( $valores );
			sort( $valores, SORT_NATURAL );
			return array_combine( $valores, $valores );
		};
		return array(
			'curso'    => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => Usuarios::opcoes_curso(),
			),
			'cursos'   => array(
				'rotulo' => __( 'Curso', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => $opcoes( 'cursos' ),
			),
			'uf'       => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => $opcoes( 'uf' ),
			),
			'conferir' => array(
				'rotulo' => __( 'Conferir', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
					'0' => __( 'Não', 'cedu-wp-analytics' ),
				),
			),
			'busca'    => array(
				'rotulo'  => __( 'Buscar instituição', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'instituicao' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'nome', 'asc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		// Sem leitura do Moodle não há o que mostrar: evita carregar todos os usuários.
		if ( empty( Formacao::dados()['usuarios'] ) ) {
			return array();
		}
		$linhas = array();
		foreach ( Usuarios::linhas() as $u ) {
			$formacao = Formacao::do_usuario( $u['id'] );
			if ( ! $formacao ) {
				continue;
			}
			$juntar   = static function ( string $chave ) use ( $u ): string {
				return implode( ' | ', array_unique( array_filter( array_map( 'strval', array_column( $u['vinculos'], $chave ) ) ) ) );
			};
			$linhas[] = array(
				'id'           => $u['id'],
				'nome'         => $u['nome'],
				'curso'        => Usuarios::selo_curso( $u ),
				'email'        => $u['email'],
				'cursos'       => implode( ' | ', $formacao['cursos'] ),
				'certificados' => $formacao['certificados'],
				'papel'        => $u['papel'],
				'instituicao'  => $juntar( 'nome' ),
				'uf'           => $juntar( 'uf' ),
				'conferir'     => $formacao['conferir'],
				'link'         => admin_url( 'user-edit.php?user_id=' . $u['id'] ),
			);
		}
		return $linhas;
	}
}
