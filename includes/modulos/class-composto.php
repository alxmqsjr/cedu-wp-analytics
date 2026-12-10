<?php
/**
 * Módulo composto: várias telas numa só página, uma seção por parte.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

/**
 * Ex.: "Plataforma" = Ambiente + Plugins e tema; "Buscas e acessos" = Buscas e 404 + Acessos (Google).
 * Cada parte continua sendo um Modulo comum; aqui só se juntam a página e as listas.
 */
final class Composto extends Modulo {

	/**
	 * Slug.
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Título.
	 *
	 * @var string
	 */
	private string $titulo;

	/**
	 * Descrição.
	 *
	 * @var string
	 */
	private string $descricao;

	/**
	 * Partes, na ordem da página.
	 *
	 * @var Modulo[]
	 */
	private array $partes;

	/**
	 * Construtor.
	 *
	 * @param string   $slug      Slug.
	 * @param string   $titulo    Título (também no menu).
	 * @param string   $descricao Descrição.
	 * @param Modulo[] $partes    Partes.
	 */
	public function __construct( string $slug, string $titulo, string $descricao, array $partes ) {
		$this->slug      = $slug;
		$this->titulo    = $titulo;
		$this->descricao = $descricao;
		$this->partes    = $partes;
	}

	/** {@inheritDoc} */
	public function slug(): string {
		return $this->slug;
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return $this->titulo;
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return $this->descricao;
	}

	/**
	 * Partes.
	 *
	 * @return Modulo[]
	 */
	public function partes(): array {
		return $this->partes;
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		$listas = array();
		foreach ( $this->partes as $parte ) {
			$listas = array_merge( $listas, array_values( $parte->listas() ) );
		}
		return $listas;
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		echo '<nav class="cwpa-ancoras" aria-label="' . esc_attr__( 'Seções desta página', 'cedu-wp-analytics' ) . '">';
		foreach ( $this->partes as $parte ) {
			echo '<a href="#secao-' . esc_attr( $parte->slug() ) . '">' . esc_html( $parte->titulo() ) . '</a>';
		}
		echo '</nav>';
		foreach ( $this->partes as $parte ) {
			echo '<section class="cwpa-parte" id="secao-' . esc_attr( $parte->slug() ) . '">';
			echo '<h2 class="cwpa-parte-titulo">' . esc_html( $parte->titulo() ) . '</h2>';
			$parte->renderizar();
			echo '</section>';
		}
	}
}
