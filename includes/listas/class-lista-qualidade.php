<?php
/**
 * Lista: problemas de qualidade dos dados de campanha.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Registros que precisam de atenção no cadastro de origem. O painel só aponta; a correção é feita no post.
 */
final class Lista_Qualidade extends Lista_Indice {

	/**
	 * Rótulos dos códigos de qualidade.
	 *
	 * @return array<string,string>
	 */
	public static function problemas(): array {
		return array(
			'sem_edicao'           => __( 'Sem edição', 'cedu-wp-analytics' ),
			'varias_edicoes'       => __( 'Mais de uma edição', 'cedu-wp-analytics' ),
			'sem_local'            => __( 'Sem local', 'cedu-wp-analytics' ),
			'municipio_nao_casado' => __( 'Município não reconhecido', 'cedu-wp-analytics' ),
			'rede_sem_instituicao' => __( 'Diz ser da Rede, mas a instituição não foi encontrada', 'cedu-wp-analytics' ),
			'possivel_duplicata'   => __( 'Possível duplicata', 'cedu-wp-analytics' ),
			'atividade_rede'       => __( 'Atividade da rede (não é campanha)', 'cedu-wp-analytics' ),
		);
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'qualidade';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Qualidade dos dados', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Registros com informação faltando ou ambígua. O painel não altera nada: use o link para corrigir o registro na origem; o índice é atualizado um minuto depois.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		return array( "(qualidade IS NOT NULL OR tipo_registro = 'atividade_rede')", array() );
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		return array(
			'problema'      => "CONCAT_WS(',', qualidade, IF(tipo_registro = 'atividade_rede', 'atividade_rede', NULL))",
			'tipo_registro' => 'tipo_registro',
			'edicao'        => 'edicao',
			'titulo'        => 'COALESCE(titulo, instituicao_nome)',
			'uf'            => 'uf',
			'municipio'     => 'municipio',
			'fonte'         => 'fonte',
			'fonte_id'      => 'fonte_id',
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array_merge(
			array(
				'problema'      => array(
					'rotulo' => __( 'Problema', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'tipo_registro' => array(
					'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'edicao'        => array(
					'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'titulo'        => array(
					'rotulo' => __( 'Título ou instituição', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'uf'            => array(
					'rotulo' => __( 'UF', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
				'municipio'     => array(
					'rotulo' => __( 'Município', 'cedu-wp-analytics' ),
					'tipo'   => 'texto',
				),
			),
			$this->colunas_tecnicas()
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'problema' => array(
				'rotulo' => __( 'Problema', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'modo'   => 'contem',
				'opcoes' => self::problemas(),
			),
			'edicao'   => array(
				'rotulo' => __( 'Edição', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array( self::VAZIO => __( '(sem edição)', 'cedu-wp-analytics' ) ) + array_reverse( $this->distintos( 'edicao' ), true ),
			),
			'fonte'    => array(
				'rotulo' => __( 'Fonte', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $this->opcoes_fonte( '' ),
			),
			'busca'    => array(
				'rotulo'  => __( 'Buscar título ou município', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'municipio' ),
			),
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
		$rotulos = self::problemas();
		$tipos   = array(
			'campanha'       => __( 'Campanha', 'cedu-wp-analytics' ),
			'interesse'      => __( 'Interesse', 'cedu-wp-analytics' ),
			'atividade_rede' => __( 'Atividade da rede', 'cedu-wp-analytics' ),
		);
		foreach ( $linhas as &$linha ) {
			$codigos                = array_filter( explode( ',', (string) $linha['problema'] ) );
			$linha['problema']      = implode(
				'; ',
				array_map(
					static function ( $c ) use ( $rotulos ) {
						return $rotulos[ $c ] ?? $c;
					},
					array_unique( $codigos )
				)
			);
			$linha['tipo_registro'] = $tipos[ $linha['tipo_registro'] ] ?? $linha['tipo_registro'];
		}
		unset( $linha );
		return parent::completar( $linhas, $completo );
	}
}
