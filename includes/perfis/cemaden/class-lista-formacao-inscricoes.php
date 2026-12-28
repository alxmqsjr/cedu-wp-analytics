<?php
/**
 * Lista: registros de campanha de estudantes do Moodle ou das escolas deles.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Indice;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista;

/**
 * Pessoa e escola em colunas separadas.
 */
final class Lista_Formacao_Inscricoes extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'formacao_inscricoes';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Inscrições de estudantes e das escolas deles', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( '"Pessoa" diz por qual dado quem fez a inscrição foi reconhecido como estudante. "Escola" diz que há estudantes da mesma escola (INEP ou CNPJ), sem dizer que eles participaram. "Conferir" marca os casos em que o e-mail e o CPF não apontam para a mesma pessoa.', 'cedu-wp-analytics' );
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
		return array(
			'id'          => $coluna( __( 'Id', 'cedu-wp-analytics' ), 'numero', false ),
			'titulo'      => $coluna( __( 'Título', 'cedu-wp-analytics' ) ),
			'edicao'      => $coluna( __( 'Edição', 'cedu-wp-analytics' ) ),
			'tipo'        => $coluna( __( 'Registro', 'cedu-wp-analytics' ) ),
			'origem'      => $coluna( __( 'Origem', 'cedu-wp-analytics' ), 'texto', false ),
			'data'        => $coluna( __( 'Envio', 'cedu-wp-analytics' ), 'data' ),
			'pessoa'      => $coluna( __( 'Pessoa', 'cedu-wp-analytics' ) ),
			'matricula'   => $coluna( __( 'Matrícula antes do envio', 'cedu-wp-analytics' ), 'bool' ),
			'certificado' => $coluna( __( 'Certificado antes do envio', 'cedu-wp-analytics' ), 'bool' ),
			'escola'      => $coluna( __( 'Escola', 'cedu-wp-analytics' ), 'bool' ),
			'conferir'    => $coluna( __( 'Conferir', 'cedu-wp-analytics' ), 'bool' ),
			'turmas'      => $coluna( __( 'Turmas', 'cedu-wp-analytics' ), 'texto', false ),
			'link'        => $coluna( __( 'Link', 'cedu-wp-analytics' ), 'url', false ),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$opcoes  = function ( string $coluna ): array {
			$valores = array_unique( array_filter( array_column( $this->linhas(), $coluna ) ) );
			rsort( $valores );
			return array_combine( $valores, $valores );
		};
		$sim_nao = array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);
		return array(
			'edicao'      => array(
				'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'edicao' ),
			),
			'tipo'        => array(
				'rotulo' => __( 'Registro', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'tipo' ),
			),
			'pessoa'      => array(
				'rotulo' => __( 'Pessoa', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $opcoes( 'pessoa' ) + array( '__vazio' => __( 'Não reconhecida', 'cedu-wp-analytics' ) ),
			),
			'certificado' => array(
				'rotulo' => __( 'Certificado antes do envio', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'escola'      => array(
				'rotulo' => __( 'Escola', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'conferir'    => array(
				'rotulo' => __( 'Conferir', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'busca'       => array(
				'rotulo'  => __( 'Buscar título ou turma', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'turmas' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'data', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$pessoa = array(
			'ambos' => __( 'CPF e e-mail', 'cedu-wp-analytics' ),
			'cpf'   => __( 'Só CPF', 'cedu-wp-analytics' ),
			'email' => __( 'Só e-mail', 'cedu-wp-analytics' ),
		);
		$tipos  = array(
			'campanha'       => __( 'Campanha', 'cedu-wp-analytics' ),
			'interesse'      => __( 'Manifestação de interesse', 'cedu-wp-analytics' ),
			'atividade_rede' => __( 'Atividade da Rede', 'cedu-wp-analytics' ),
		);
		$linhas = array();
		foreach ( Formacao::dados()['inscricoes'] ?? array() as $i ) {
			$fonte       = Indice::fonte( $i['fonte'] );
			$i['origem'] = $fonte ? $fonte->rotulo() : $i['fonte'];
			$i['pessoa'] = $pessoa[ $i['pessoa'] ] ?? '';
			$i['tipo']   = $tipos[ $i['tipo'] ] ?? $i['tipo'];
			$linhas[]    = $i;
		}
		return $linhas;
	}

	/**
	 * Acrescenta os links só das linhas da página.
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		foreach ( $linhas as &$l ) {
			// Os ids do WPForms são de respostas do formulário, não de posts.
			$l['link'] = 'wpforms' === $l['fonte'] ? '' : Formato::link_post( (int) $l['id'] );
		}
		unset( $l );
		return $linhas;
	}
}
