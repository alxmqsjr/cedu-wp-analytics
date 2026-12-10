<?php
/**
 * Lista: conteúdos de todos os tipos públicos.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Uma linha por post de tipo público (exceto anexos), paginada no banco.
 * Tipos não públicos ficam de fora: costumam guardar dados de formulários.
 */
final class Lista_Conteudos extends Lista_Sql {

	const STATUS = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/**
	 * Tipos de conteúdo públicos (sem anexos).
	 *
	 * @return array<string,string> Tipo => nome.
	 */
	public static function tipos(): array {
		$tipos = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $tipo ) {
			if ( in_array( $tipo->name, self::nomes_tipos(), true ) ) {
				$tipos[ $tipo->name ] = self::rotulo_tipo( $tipo->name, (string) $tipo->labels->name );
			}
		}
		asort( $tipos );
		return $tipos;
	}

	/**
	 * Nomes dos tipos que contam como conteúdo: públicos, sem anexos e sem os excluídos da busca
	 * (modelos do Elementor, cabeçalhos e rodapés, ações de formulário etc.).
	 *
	 * @return string[]
	 */
	public static function nomes_tipos(): array {
		$nomes = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $tipo ) {
			if ( 'attachment' !== $tipo->name && ! $tipo->exclude_from_search ) {
				$nomes[] = $tipo->name;
			}
		}
		/**
		 * Tipos de post contados como conteúdo no painel.
		 *
		 * @param string[] $nomes Tipos.
		 */
		return array_values( (array) apply_filters( 'cedu_wpa_tipos_conteudo', $nomes ) );
	}

	/**
	 * Nome de um tipo de conteúdo como o painel mostra (o perfil do site pode ajustar).
	 *
	 * @param string $tipo   Tipo.
	 * @param string $rotulo Nome registrado no WordPress.
	 * @return string
	 */
	public static function rotulo_tipo( string $tipo, string $rotulo ): string {
		/**
		 * Nome de um tipo de conteúdo nas telas do painel.
		 *
		 * @param string $rotulo Nome registrado no WordPress.
		 * @param string $tipo   Tipo.
		 */
		return (string) apply_filters( 'cedu_wpa_rotulo_tipo', $rotulo, $tipo );
	}

	/**
	 * Tipos preenchidos pelos participantes (não pela equipe do site), definidos pelo perfil do site.
	 * Ficam fora do ranking de autores.
	 *
	 * @return string[]
	 */
	public static function tipos_participantes(): array {
		/**
		 * Tipos de conteúdo criados por participantes (cadastros, inscrições).
		 *
		 * @param string[] $tipos Tipos.
		 */
		return array_map( 'sanitize_key', (array) apply_filters( 'cedu_wpa_tipos_participantes', array() ) );
	}

	/**
	 * Contadores de visualização guardados em metas (meta_key => rótulo), definidos pelo perfil do site.
	 *
	 * @return array<string,string>
	 */
	public static function contadores(): array {
		/**
		 * Metas com contadores de visualização (meta_key => rótulo).
		 *
		 * @param array<string,string> $contadores Contadores.
		 */
		$lista = (array) apply_filters( 'cedu_wpa_contadores_visualizacao', array() );
		return array_filter(
			$lista,
			static function ( $chave ) {
				return (bool) preg_match( '/^[A-Za-z0-9_\-]{1,100}$/', (string) $chave );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Rótulos dos status.
	 *
	 * @return array<string,string>
	 */
	public static function rotulos_status(): array {
		return array(
			'publish' => __( 'Publicado', 'cedu-wp-analytics' ),
			'draft'   => __( 'Rascunho', 'cedu-wp-analytics' ),
			'pending' => __( 'Pendente', 'cedu-wp-analytics' ),
			'private' => __( 'Privado', 'cedu-wp-analytics' ),
			'future'  => __( 'Agendado', 'cedu-wp-analytics' ),
		);
	}

	/** {@inheritDoc} */
	public function id(): string {
		return 'conteudos';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Conteúdos', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Todos os conteúdos dos tipos públicos, de qualquer status (menos lixeira). "Dias sem edição" conta desde a última modificação.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function tabela(): string {
		global $wpdb;
		return $wpdb->posts;
	}

	/** {@inheritDoc} */
	protected function condicao_base(): array {
		$tipos  = array_keys( self::tipos() );
		$status = self::STATUS;
		if ( ! $tipos ) {
			return array( '1=0', array() );
		}
		$sql = 'post_type IN (' . implode( ',', array_fill( 0, count( $tipos ), '%s' ) ) . ') AND post_status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')';
		return array( $sql, array_merge( $tipos, $status ) );
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		global $wpdb;
		$p      = $wpdb->posts;
		$campos = array(
			'id'          => "{$p}.ID",
			'titulo'      => 'post_title',
			'tipo'        => 'post_type',
			'status'      => 'post_status',
			'autor'       => "(SELECT u.display_name FROM {$wpdb->users} u WHERE u.ID = {$p}.post_author)",
			'publicado'   => 'post_date',
			'modificado'  => 'post_modified',
			'dias_parado' => 'DATEDIFF(NOW(), post_modified)',
			'imagem'      => "EXISTS(SELECT 1 FROM {$wpdb->postmeta} t WHERE t.post_id = {$p}.ID AND t.meta_key = '_thumbnail_id')",
			'revisoes'    => "(SELECT COUNT(*) FROM {$p} r WHERE r.post_parent = {$p}.ID AND r.post_type = 'revision')",
			'comentarios' => 'comment_count',
		);
		foreach ( array_keys( self::contadores() ) as $i => $chave ) {
			$chave                   = esc_sql( $chave );
			$campos[ 'views_' . $i ] = "(SELECT CAST(MAX(v.meta_value) AS UNSIGNED) FROM {$wpdb->postmeta} v WHERE v.post_id = {$p}.ID AND v.meta_key = '{$chave}')";
		}
		return $campos;
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$colunas = array(
			'id'          => array(
				'rotulo' => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'titulo'      => array(
				'rotulo' => __( 'Título', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'tipo'        => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'status'      => array(
				'rotulo' => __( 'Status', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'autor'       => array(
				'rotulo'        => __( 'Autor', 'cedu-wp-analytics' ),
				'tipo'          => 'texto',
				'privacidade'   => 'pessoal',
				'pseudonimizar' => true,
			),
			'publicado'   => array(
				'rotulo' => __( 'Data', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'modificado'  => array(
				'rotulo'  => __( 'Modificado', 'cedu-wp-analytics' ),
				'tipo'    => 'data',
				'visivel' => false,
			),
			'dias_parado' => array(
				'rotulo' => __( 'Dias sem edição', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'imagem'      => array(
				'rotulo' => __( 'Imagem destacada', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'revisoes'    => array(
				'rotulo'  => __( 'Revisões', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
			'comentarios' => array(
				'rotulo'  => __( 'Comentários', 'cedu-wp-analytics' ),
				'tipo'    => 'numero',
				'visivel' => false,
			),
		);
		foreach ( array_values( self::contadores() ) as $i => $rotulo ) {
			$colunas[ 'views_' . $i ] = array(
				'rotulo' => $rotulo,
				'tipo'   => 'numero',
			);
		}
		$colunas['link'] = array(
			'rotulo'  => __( 'Link', 'cedu-wp-analytics' ),
			'tipo'    => 'url',
			'visivel' => false,
		);
		return $colunas;
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array(
			'tipo'   => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => self::tipos(),
			),
			'status' => array(
				'rotulo' => __( 'Status', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => self::rotulos_status(),
			),
			'imagem' => array(
				'rotulo' => __( 'Imagem destacada', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
					'0' => __( 'Não', 'cedu-wp-analytics' ),
				),
			),
			'parado' => array(
				'rotulo' => __( 'Sem edição há pelo menos (dias)', 'cedu-wp-analytics' ),
				'tipo'   => 'minimo',
				'coluna' => 'dias_parado',
			),
			'de'     => array(
				'rotulo' => __( 'Data de', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'publicado',
			),
			'ate'    => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'publicado',
			),
			'busca'  => array(
				'rotulo'  => __( 'Buscar título ou autor', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'autor' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'modificado', 'desc' );
	}

	/**
	 * Troca códigos por nomes e acrescenta o link.
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		$tipos  = self::tipos();
		$status = self::rotulos_status();
		foreach ( $linhas as &$linha ) {
			$linha['link']   = \CeduWPA\Formato::link_post( (int) $linha['id'] );
			$linha['tipo']   = $tipos[ $linha['tipo'] ] ?? $linha['tipo'];
			$linha['status'] = $status[ $linha['status'] ] ?? $linha['status'];
			$linha['titulo'] = html_entity_decode( (string) $linha['titulo'], ENT_QUOTES, 'UTF-8' );
		}
		unset( $linha );
		return $linhas;
	}
}
