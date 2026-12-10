<?php
/**
 * Lista: achados da verificação de arquivos.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Integridade;

/**
 * Um arquivo por linha, a partir do último resultado guardado da verificação.
 */
final class Lista_Arquivos extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'arquivos';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Arquivos para conferir', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( '"Funções de webshell" marca arquivos com eval de texto codificado, execução de comandos ou código vindo direto do formulário: é um sinal para abrir o arquivo, não uma prova. "Index.php vazio" são arquivos que plugins criam para impedir a listagem de pastas.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'tipo'       => array(
				'rotulo' => __( 'Verificação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'arquivo'    => array(
				'rotulo' => __( 'Arquivo', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'modificado' => array(
				'rotulo' => __( 'Modificado em', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'kb'         => array(
				'rotulo' => __( 'Tamanho (KB)', 'cedu-wp-analytics' ),
				'tipo'   => 'decimal',
			),
			'suspeito'   => array(
				'rotulo' => __( 'Funções de webshell', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'protecao'   => array(
				'rotulo' => __( 'Index.php vazio', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$tipos = Integridade::tipos();
		return array(
			'tipo'     => array(
				'rotulo' => __( 'Verificação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array_combine( $tipos, $tipos ),
			),
			'suspeito' => array(
				'rotulo' => __( 'Funções de webshell', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
					'0' => __( 'Não', 'cedu-wp-analytics' ),
				),
			),
			'protecao' => array(
				'rotulo' => __( 'Index.php vazio', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					'0' => __( 'Não', 'cedu-wp-analytics' ),
					'1' => __( 'Sim', 'cedu-wp-analytics' ),
				),
			),
			'busca'    => array(
				'rotulo'  => __( 'Buscar caminho', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'arquivo' ),
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'modificado', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$tipos = Integridade::tipos();
		$saida = array();
		foreach ( Integridade::resultado()['achados'] as $a ) {
			$saida[] = array(
				'tipo'       => $tipos[ $a['tipo'] ] ?? $a['tipo'],
				'arquivo'    => $a['arquivo'],
				'modificado' => $a['modificado'],
				'kb'         => null === $a['bytes'] ? null : round( $a['bytes'] / 1024, 1 ),
				'suspeito'   => (bool) $a['suspeito'],
				'protecao'   => (bool) $a['protecao'],
			);
		}
		return $saida;
	}
}
