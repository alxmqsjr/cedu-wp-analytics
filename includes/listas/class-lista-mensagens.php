<?php
/**
 * Lista: mensagens recebidas pelos formulários.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Formularios;

/**
 * Contact Form 7 (pelo Flamingo) e WPForms (pelo complemento de banco). O texto da mensagem não entra.
 */
final class Lista_Mensagens extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'mensagens';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Mensagens recebidas', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'O nome abre a mensagem no Flamingo. O texto da mensagem não é lido pelo painel.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'data'       => array(
				'rotulo' => __( 'Data', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'nome'       => array(
				'rotulo'        => __( 'Nome', 'cedu-wp-analytics' ),
				'tipo'          => 'texto',
				'privacidade'   => 'pessoal',
				'pseudonimizar' => true,
			),
			'email'      => array(
				'rotulo'        => __( 'E-mail', 'cedu-wp-analytics' ),
				'tipo'          => 'texto',
				'privacidade'   => 'pessoal',
				'pseudonimizar' => true,
			),
			'formulario' => array(
				'rotulo' => __( 'Formulário', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'assunto'    => array(
				'rotulo' => __( 'Assunto', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'situacao'   => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'origem'     => array(
				'rotulo'  => __( 'Plugin', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'link'       => array(
				'rotulo'  => __( 'Link', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$formularios = array();
		$situacoes   = array();
		foreach ( $this->linhas() as $l ) {
			$formularios[ $l['formulario'] ] = $l['formulario'];
			$situacoes[ $l['situacao'] ]     = $l['situacao'];
		}
		uksort( $formularios, 'strnatcasecmp' );
		return array(
			'formulario' => array(
				'rotulo' => __( 'Formulário', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $formularios,
			),
			'situacao'   => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $situacoes,
			),
			'de'         => array(
				'rotulo' => __( 'De', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'data',
			),
			'ate'        => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'data',
			),
			'busca'      => array(
				'rotulo'  => __( 'Buscar nome, e-mail ou assunto', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'nome', 'email', 'assunto' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'data', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		return Formularios::mensagens();
	}
}
