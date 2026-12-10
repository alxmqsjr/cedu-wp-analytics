<?php
/**
 * Lista: extensões do PHP.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

/**
 * Extensões carregadas e as recomendadas pelo WordPress que faltam.
 */
final class Lista_Extensoes extends Lista {

	/**
	 * Extensões recomendadas pelo WordPress (Site Health) e usadas por este plugin.
	 */
	const RECOMENDADAS = array( 'curl', 'dom', 'exif', 'fileinfo', 'hash', 'igbinary', 'imagick', 'intl', 'json', 'mbstring', 'mysqli', 'openssl', 'pcre', 'sodium', 'xml', 'zip', 'zlib', 'gd' );

	/** {@inheritDoc} */
	public function id(): string {
		return 'extensoes';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Extensões do PHP', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'extensao'    => array(
				'rotulo' => __( 'Extensão', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'carregada'   => array(
				'rotulo' => __( 'Carregada', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'versao'      => array(
				'rotulo' => __( 'Versão', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'recomendada' => array(
				'rotulo' => __( 'Recomendada pelo WordPress', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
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
			'busca'       => array(
				'rotulo'  => __( 'Buscar', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'extensao' ),
			),
			'carregada'   => array(
				'rotulo' => __( 'Carregada', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
			'recomendada' => array(
				'rotulo' => __( 'Recomendada', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
		);
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$carregadas = array_map( 'strtolower', get_loaded_extensions() );
		$nomes      = array_unique( array_merge( $carregadas, self::RECOMENDADAS ) );
		sort( $nomes );

		$saida = array();
		foreach ( $nomes as $nome ) {
			$ativa   = in_array( $nome, $carregadas, true );
			$versao  = $ativa ? phpversion( $nome ) : false;
			$saida[] = array(
				'extensao'    => $nome,
				'carregada'   => $ativa,
				'versao'      => $versao ? (string) $versao : '',
				'recomendada' => in_array( $nome, self::RECOMENDADAS, true ),
			);
		}
		return $saida;
	}
}
