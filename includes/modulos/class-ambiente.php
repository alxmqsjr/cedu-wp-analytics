<?php
/**
 * Módulo: Ambiente e saúde.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Ambiente as Fonte_Ambiente;
use CeduWPA\Listas\Lista_Cron;
use CeduWPA\Listas\Lista_Extensoes;
use CeduWPA\Listas\Lista_Options;
use CeduWPA\Listas\Lista_Tabelas;

/**
 * Versões, limites, banco, armazenamento, configuração e WP-Cron.
 */
final class Ambiente extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'ambiente';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Ambiente e saúde', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function titulo_menu(): string {
		return __( 'Ambiente', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Versões, limites do servidor, banco de dados, armazenamento e tarefas agendadas.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array(
			new Lista_Tabelas(),
			new Lista_Options(),
			new Lista_Cron(),
			new Lista_Extensoes(),
		);
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		echo '<div class="cwpa-grade cwpa-grade-2">';
		foreach ( Fonte_Ambiente::resumo() as $grupo => $itens ) {
			Visao::abrir_cartao( $grupo );
			Visao::itens( $itens );
			Visao::fechar_cartao();
		}
		echo '</div>';

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}
}
