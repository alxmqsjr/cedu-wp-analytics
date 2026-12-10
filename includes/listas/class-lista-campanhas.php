<?php
/**
 * Lista: campanhas de todas as edições.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Geo\Municipios;

/**
 * Uma linha por campanha (ação ou inscrição), com instituição, local e premiação.
 */
final class Lista_Campanhas extends Lista_Indice {

	/** {@inheritDoc} */
	public function id(): string {
		return 'campanhas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Campanhas', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Campanhas enviadas em todas as edições. Os dados de contato e os dados sensíveis não aparecem na tela: são lidos na origem só quando escolhidos na exportação.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		return array( 'tipo_registro = %s', array( 'campanha' ) );
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		return array(
			'edicao'             => 'edicao',
			'data_envio'         => 'data_envio',
			'titulo'             => 'titulo',
			'instituicao_nome'   => 'instituicao_nome',
			'tipo_proponente'    => 'tipo_proponente',
			'uf'                 => 'uf',
			'municipio'          => 'municipio',
			'regiao'             => 'regiao',
			'premiacao'          => 'premiacao',
			'eixos'              => 'eixos',
			'tipo_atividade'     => 'tipo_atividade',
			'categoria'          => 'categoria',
			'rede'               => 'rede',
			'pontuacao'          => 'pontuacao',
			'n_imagens'          => 'n_imagens',
			'tem_video'          => 'tem_video',
			'status_post'        => 'status_post',
			'municipio_ibge'     => 'municipio_ibge',
			'local_origem'       => 'local_origem',
			'instituicao_metodo' => 'instituicao_metodo',
			'fonte'              => 'fonte',
			'fonte_id'           => 'fonte_id',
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
		return array_merge(
			array(
				'edicao'             => $texto( __( 'Edição', 'cedu-wp-analytics' ) ),
				'data_envio'         => array(
					'rotulo' => __( 'Enviada em', 'cedu-wp-analytics' ),
					'tipo'   => 'data',
				),
				'titulo'             => $texto( __( 'Título', 'cedu-wp-analytics' ) ),
				'instituicao_nome'   => $texto( __( 'Instituição', 'cedu-wp-analytics' ) ),
				'tipo_proponente'    => $texto( __( 'Tipo de proponente', 'cedu-wp-analytics' ) ),
				'uf'                 => $texto( __( 'UF', 'cedu-wp-analytics' ) ),
				'municipio'          => $texto( __( 'Município', 'cedu-wp-analytics' ) ),
				'regiao'             => $texto( __( 'Região', 'cedu-wp-analytics' ), false ),
				'premiacao'          => $texto( __( 'Premiação', 'cedu-wp-analytics' ) ),
				'eixos'              => $texto( __( 'Eixos temáticos', 'cedu-wp-analytics' ), false ),
				'tipo_atividade'     => $texto( __( 'Tipo de atividade', 'cedu-wp-analytics' ), false ),
				'categoria'          => $texto( __( 'Categoria', 'cedu-wp-analytics' ), false ),
				'rede'               => $texto( __( 'Diz ser da Rede', 'cedu-wp-analytics' ), false ),
				'pontuacao'          => array(
					'rotulo'  => __( 'Pontuação', 'cedu-wp-analytics' ),
					'tipo'    => 'decimal',
					'visivel' => false,
				),
				'n_imagens'          => array(
					'rotulo'  => __( 'Imagens', 'cedu-wp-analytics' ),
					'tipo'    => 'numero',
					'visivel' => false,
				),
				'tem_video'          => array(
					'rotulo'  => __( 'Tem vídeo', 'cedu-wp-analytics' ),
					'tipo'    => 'bool',
					'visivel' => false,
				),
				'status_post'        => $texto( __( 'Situação do post', 'cedu-wp-analytics' ), false ),
				'municipio_ibge'     => array(
					'rotulo'  => __( 'Código IBGE', 'cedu-wp-analytics' ),
					'tipo'    => 'numero',
					'visivel' => false,
				),
				'local_origem'       => $texto( __( 'Origem do local', 'cedu-wp-analytics' ), false ),
				'instituicao_metodo' => $texto( __( 'Como a instituição foi identificada', 'cedu-wp-analytics' ), false ),
			),
			$this->colunas_pessoais( array( 'responsavel', 'email', 'telefone', 'cargo', 'cpf', 'genero', 'raca_cor' ) ),
			$this->colunas_tecnicas()
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$premiacoes = array( self::VAZIO => __( '(sem premiação)', 'cedu-wp-analytics' ) ) + $this->distintos( 'premiacao', ',' );
		return array(
			'edicao'          => array(
				'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_reverse( $this->distintos( 'edicao' ), true ),
			),
			'regiao'          => array(
				'rotulo' => __( 'Região', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $this->distintos( 'regiao' ),
			),
			'uf'              => array(
				'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array( self::VAZIO => __( '(sem local)', 'cedu-wp-analytics' ) ) + array_intersect_key( Municipios::NOMES_UF, $this->distintos( 'uf' ) ),
			),
			'tipo_proponente' => array(
				'rotulo' => __( 'Proponente', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $this->distintos( 'tipo_proponente' ),
			),
			'premiacao'       => array(
				'rotulo' => __( 'Premiação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => $premiacoes,
			),
			'eixo'            => array(
				'rotulo' => __( 'Eixo temático', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'coluna' => 'eixos',
				'opcoes' => $this->distintos( 'eixos', '|' ),
			),
			'fonte'           => array(
				'rotulo' => __( 'Fonte', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $this->opcoes_fonte( 'campanha' ),
			),
			'de'              => array(
				'rotulo' => __( 'Enviada de', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'data_envio',
			),
			'ate'             => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'data_envio',
			),
			'busca'           => array(
				'rotulo'  => __( 'Buscar título, instituição ou município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'instituicao_nome', 'municipio' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'data_envio', 'desc' );
	}
}
