<?php
/**
 * Lista: biblioteca de mídia.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Midia;

/**
 * Um anexo por linha, a partir do índice de mídia.
 */
final class Lista_Midia extends Lista_Sql {

	/** {@inheritDoc} */
	public function id(): string {
		return 'midia';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Arquivos da biblioteca de mídia', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'O tamanho inclui as miniaturas geradas pelo WordPress. "Não anexado" quer dizer que o arquivo não está ligado a um conteúdo; ele ainda pode estar em uso dentro de algum texto.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function tabela(): string {
		return Midia::tabela();
	}

	/** {@inheritDoc} */
	protected function campos_sql(): array {
		return array(
			'id'         => 'id',
			'titulo'     => 'titulo',
			'arquivo'    => 'arquivo',
			'grupo'      => 'grupo',
			'extensao'   => 'extensao',
			'data'       => 'data',
			'mb'         => 'ROUND(bytes / 1048576, 2)',
			'anexado'    => '(pai_id IS NOT NULL)',
			'pai_tipo'   => 'pai_tipo',
			'pai_titulo' => 'pai_titulo',
			'existe'     => 'existe',
			'sem_alt'    => 'sem_alt',
			'dimensoes'  => "IF(largura IS NULL, NULL, CONCAT(largura, '×', altura))",
		);
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'id'         => array(
				'rotulo' => __( 'Id', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'titulo'     => array(
				'rotulo' => __( 'Título', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'arquivo'    => array(
				'rotulo'  => __( 'Arquivo', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'grupo'      => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'extensao'   => array(
				'rotulo'  => __( 'Extensão', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'data'       => array(
				'rotulo' => __( 'Enviado em', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'mb'         => array(
				'rotulo' => __( 'Tamanho (MB)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'anexado'    => array(
				'rotulo' => __( 'Anexado', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'pai_tipo'   => array(
				'rotulo'  => __( 'Tipo do conteúdo', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'pai_titulo' => array(
				'rotulo' => __( 'Anexado a', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'existe'     => array(
				'rotulo'  => __( 'Arquivo no disco', 'cedu-wp-analytics' ),
				'tipo'    => 'bool',
				'visivel' => false,
			),
			'sem_alt'    => array(
				'rotulo'  => __( 'Imagem sem texto alternativo', 'cedu-wp-analytics' ),
				'tipo'    => 'bool',
				'visivel' => false,
			),
			'dimensoes'  => array(
				'rotulo'  => __( 'Dimensões', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'link'       => array(
				'rotulo'  => __( 'Link no painel', 'cedu-wp-analytics' ),
				'tipo'    => 'url',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$sim_nao = array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);
		return array(
			'grupo'   => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => Midia::grupos(),
			),
			'anexado' => array(
				'rotulo' => __( 'Anexado', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'existe'  => array(
				'rotulo' => __( 'Arquivo no disco', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'sem_alt' => array(
				'rotulo' => __( 'Sem texto alternativo', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array( '1' => __( 'Sim', 'cedu-wp-analytics' ) ),
			),
			'minimo'  => array(
				'rotulo' => __( 'Tamanho mínimo (MB)', 'cedu-wp-analytics' ),
				'tipo'   => 'minimo',
				'coluna' => 'mb',
			),
			'de'      => array(
				'rotulo' => __( 'Enviado de', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'data',
			),
			'ate'     => array(
				'rotulo' => __( 'até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'data',
			),
			'busca'   => array(
				'rotulo'  => __( 'Buscar título, arquivo ou conteúdo', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'titulo', 'arquivo', 'pai_titulo' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'mb', 'desc' );
	}

	/**
	 * Troca o código do grupo pelo nome e acrescenta o link.
	 *
	 * @param array $linhas   Linhas da página.
	 * @param bool  $completo Exportação ou tela.
	 * @return array
	 */
	protected function completar( array $linhas, bool $completo ): array {
		unset( $completo );
		$grupos = Midia::grupos();
		foreach ( $linhas as &$linha ) {
			$linha['grupo'] = $grupos[ $linha['grupo'] ] ?? $linha['grupo'];
			$linha['link']  = admin_url( 'post.php?post=' . (int) $linha['id'] . '&action=edit' );
		}
		unset( $linha );
		return $linhas;
	}
}
