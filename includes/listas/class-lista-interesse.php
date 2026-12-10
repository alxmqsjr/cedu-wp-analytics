<?php
/**
 * Lista: manifestações de interesse em participar das campanhas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;

/**
 * Quem disse que queria participar e se chegou a enviar uma campanha (pelo e-mail, comparado por hash).
 */
final class Lista_Interesse extends Lista_Indice {

	/** {@inheritDoc} */
	public function id(): string {
		return 'interesse';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Manifestações de interesse', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( '"Enviou campanha" compara o e-mail da manifestação com os e-mails das campanhas da mesma edição. "Usuário do portal" indica que o e-mail tem cadastro no site.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		return array( 'tipo_registro = %s', array( 'interesse' ) );
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		return array(
			'edicao'           => 'edicao',
			'data_envio'       => 'data_envio',
			'instituicao_nome' => 'instituicao_nome',
			'uf'               => 'uf',
			'municipio'        => 'municipio',
			'eixos'            => 'eixos',
			'etapa'            => 'etapa',
			'convertido'       => 'convertido',
			'cadastrado'       => '(usuario_id IS NOT NULL)',
			'fonte'            => 'fonte',
			'fonte_id'         => 'fonte_id',
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array_merge(
			array(
				'edicao'           => array(
					'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'data_envio'       => array(
					'rotulo' => __( 'Data', 'cedu-wp-analytics' ),
					'tipo'   => 'data',
				),
				'instituicao_nome' => array(
					'rotulo' => __( 'Instituição', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'uf'               => array(
					'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'municipio'        => array(
					'rotulo' => __( 'Município', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'eixos'            => array(
					'rotulo'  => __( 'Eixo temático', 'cedu-wp-analytics' ),
					'tipo'    => 'texto',
					'visivel' => false,
				),
				'etapa'            => array(
					'rotulo'  => __( 'Momento da campanha', 'cedu-wp-analytics' ),
					'tipo'    => 'texto',
					'visivel' => false,
				),
				'convertido'       => array(
					'rotulo' => __( 'Enviou campanha', 'cedu-wp-analytics' ),
					'tipo'   => 'bool',
				),
				'cadastrado'       => array(
					'rotulo' => __( 'Usuário do portal', 'cedu-wp-analytics' ),
					'tipo'   => 'bool',
				),
			),
			$this->colunas_pessoais( array( 'responsavel', 'email' ) ),
			$this->colunas_tecnicas()
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'edicao'     => array(
				'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_reverse( $this->distintos( 'edicao' ), true ),
			),
			'convertido' => array(
				'rotulo' => __( 'Enviou campanha', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => self::sim_nao(),
			),
			'cadastrado' => array(
				'rotulo' => __( 'Usuário do portal', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => self::sim_nao(),
			),
			'uf'         => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array( self::VAZIO => __( '(sem local)', 'cedu-wp-analytics' ) ) + array_intersect_key( Municipios::NOMES_UF, $this->distintos( 'uf' ) ),
			),
			'fonte'      => array(
				'rotulo' => __( 'Fonte', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $this->opcoes_fonte( 'interesse' ),
			),
			'busca'      => array(
				'rotulo'  => __( 'Buscar instituição ou município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'instituicao_nome', 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'data_envio', 'desc' );
	}
}
