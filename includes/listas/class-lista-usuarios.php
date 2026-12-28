<?php
/**
 * Lista: usuários.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Usuarios;
use CeduWPA\Geo\Municipios;

/**
 * Uma linha por usuário. Quem tem várias instituições aparece uma vez, com os valores separados por " | ".
 */
final class Lista_Usuarios extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'usuarios';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Usuários', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Login, telefone e CPF não aparecem na tela: só saem na exportação, se forem marcados. Usuários com mais de uma instituição mostram todas, separadas por " | ".', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$texto   = static function ( string $rotulo, bool $visivel = true ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => 'texto',
				'visivel' => $visivel,
			);
		};
		$pessoa  = static function ( string $rotulo, string $nivel = 'pessoal', bool $pseudo = false, bool $visivel = false ): array {
			return array(
				'rotulo'        => $rotulo,
				'tipo'          => 'texto',
				'privacidade'   => $nivel,
				'visivel'       => $visivel,
				'pseudonimizar' => $pseudo,
			);
		};
		$colunas = array(
			'id'               => array(
				'rotulo' => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'curso'            => array(
				'rotulo' => __( 'Curso no Moodle', 'cedu-wp-analytics' ),
				'tipo'   => 'selo',
			),
			'cursos'           => $texto( __( 'Cursos no Moodle (nomes)', 'cedu-wp-analytics' ), false ),
			'papel'            => $texto( __( 'Papel', 'cedu-wp-analytics' ) ),
			'cadastro'         => array(
				'rotulo' => __( 'Cadastro', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'ultimo_login'     => array(
				'rotulo' => __( 'Último login', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'situacao'         => $texto( __( 'Situação', 'cedu-wp-analytics' ), false ),
			'cargo_grupo'      => $texto( __( 'Cargo (grupo)', 'cedu-wp-analytics' ) ),
			'cargo'            => $texto( __( 'Cargo (como digitado)', 'cedu-wp-analytics' ), false ),
			'instituicoes'     => array(
				'rotulo' => __( 'Instituições', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'instituicao'      => $texto( __( 'Instituição', 'cedu-wp-analytics' ) ),
			'tipo_instituicao' => $texto( __( 'Tipo de instituição', 'cedu-wp-analytics' ), false ),
			'uf'               => $texto( __( 'UF', 'cedu-wp-analytics' ) ),
			'municipio'        => $texto( __( 'Município', 'cedu-wp-analytics' ) ),
			'regiao'           => $texto( __( 'Região', 'cedu-wp-analytics' ), false ),
			'login'            => $pessoa( __( 'Login', 'cedu-wp-analytics' ), 'pessoal', true ),
			'nome'             => $pessoa( __( 'Nome', 'cedu-wp-analytics' ), 'pessoal', true, true ),
			'email'            => $pessoa( __( 'E-mail', 'cedu-wp-analytics' ), 'pessoal', true, true ),
			'telefone'         => $pessoa( __( 'Telefone', 'cedu-wp-analytics' ) ),
			'cpf'              => $pessoa( __( 'CPF', 'cedu-wp-analytics' ), 'sensivel' ),
			'link'             => array(
				'rotulo'  => __( 'Link no painel', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
		// Nome, selo e e-mail logo depois do id.
		return array_merge( array_flip( array( 'id', 'nome', 'curso', 'email' ) ), $colunas );
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$linhas    = $this->linhas();
		$valores   = static function ( string $coluna, bool $varios = false ) use ( $linhas ): array {
			$opcoes = array();
			foreach ( $linhas as $l ) {
				$itens = $varios ? explode( ' | ', (string) $l[ $coluna ] ) : array( (string) $l[ $coluna ] );
				foreach ( $itens as $item ) {
					if ( '' !== $item ) {
						$opcoes[ $item ] = $item;
					}
				}
			}
			uksort( $opcoes, 'strnatcasecmp' );
			return $opcoes;
		};
		$situacoes = array_values( Usuarios::situacoes() );

		return array(
			'papel'       => array(
				'rotulo' => __( 'Papel', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => $valores( 'papel', true ),
			),
			'curso'       => array(
				'rotulo' => __( 'Curso no Moodle', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => Usuarios::opcoes_curso() + array( '__vazio' => __( '(nenhum)', 'cedu-wp-analytics' ) ),
			),
			'situacao'    => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( $situacoes, $situacoes ),
			),
			'cargo_grupo' => array(
				'rotulo' => __( 'Cargo', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array( '__vazio' => __( '(não informado)', 'cedu-wp-analytics' ) ) + $valores( 'cargo_grupo' ),
			),
			'regiao'      => array(
				'rotulo' => __( 'Região', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => $valores( 'regiao', true ),
			),
			'uf'          => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => array( '__vazio' => __( '(sem instituição com local)', 'cedu-wp-analytics' ) ) + array_intersect_key( Municipios::NOMES_UF, $valores( 'uf', true ) ),
			),
			'de'          => array(
				'rotulo' => __( 'Cadastro de', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'cadastro',
			),
			'ate'         => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'cadastro',
			),
			'busca'       => array(
				'rotulo'  => __( 'Buscar cargo, instituição ou município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'cargo', 'instituicao', 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'cadastro', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$rotulos = Usuarios::situacoes();
		$saida   = array();
		foreach ( Usuarios::linhas() as $u ) {
			$juntar  = static function ( string $chave ) use ( $u ): string {
				return implode( ' | ', array_unique( array_filter( array_map( 'strval', array_column( $u['vinculos'], $chave ) ) ) ) );
			};
			$saida[] = array(
				'id'               => $u['id'],
				'curso'            => Usuarios::selo_curso( $u ),
				'cursos'           => implode( ' | ', $u['cursos'] ),
				'papel'            => $u['papel'],
				'cadastro'         => $u['cadastro'],
				'ultimo_login'     => $u['ultimo_login'],
				'situacao'         => $rotulos[ $u['situacao'] ],
				'cargo_grupo'      => $u['cargo_grupo'],
				'cargo'            => $u['cargo'],
				'instituicoes'     => count( $u['vinculos'] ),
				'instituicao'      => $juntar( 'nome' ),
				'tipo_instituicao' => $juntar( 'tipo' ),
				'uf'               => $juntar( 'uf' ),
				'municipio'        => $juntar( 'municipio' ),
				'regiao'           => $juntar( 'regiao' ),
				'login'            => $u['login'],
				'nome'             => $u['nome'],
				'email'            => $u['email'],
				'telefone'         => $u['telefone'],
				'cpf'              => $u['cpf'],
				'link'             => admin_url( 'user-edit.php?user_id=' . $u['id'] ),
			);
		}
		return $saida;
	}
}
