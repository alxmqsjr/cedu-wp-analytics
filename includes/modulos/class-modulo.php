<?php
/**
 * Base dos módulos (páginas) do painel.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Listas\Lista;

/**
 * Um módulo é uma página do painel, com seus indicadores, gráficos e listas.
 */
abstract class Modulo {

	/**
	 * Listas instanciadas.
	 *
	 * @var array<string,Lista>|null
	 */
	private ?array $listas = null;

	/**
	 * Identificador usado na URL (?page=cedu-wpa-{slug}).
	 *
	 * @return string
	 */
	abstract public function slug(): string;

	/**
	 * Título da página.
	 *
	 * @return string
	 */
	abstract public function titulo(): string;

	/**
	 * Imprime o conteúdo da página (já dentro da casca do painel).
	 *
	 * @return void
	 */
	abstract public function renderizar(): void;

	/**
	 * Rótulo do item de menu.
	 *
	 * @return string
	 */
	public function titulo_menu(): string {
		return $this->titulo();
	}

	/**
	 * Texto curto abaixo do título.
	 *
	 * @return string
	 */
	public function descricao(): string {
		return '';
	}

	/**
	 * Listas que o módulo cria.
	 *
	 * @return Lista[]
	 */
	protected function criar_listas(): array {
		return array();
	}

	/**
	 * Listas do módulo, indexadas pelo id.
	 *
	 * @return array<string,Lista>
	 */
	public function listas(): array {
		if ( null === $this->listas ) {
			$this->listas = array();
			foreach ( $this->criar_listas() as $lista ) {
				$this->listas[ $lista->id() ] = $lista;
			}
		}
		return $this->listas;
	}

	/**
	 * Valor do parâmetro "page" da tela.
	 *
	 * @return string
	 */
	public function pagina(): string {
		return 'cedu-wpa-' . $this->slug();
	}

	/**
	 * URL da tela.
	 *
	 * @return string
	 */
	public function url(): string {
		return admin_url( 'admin.php?page=' . $this->pagina() );
	}
}
