<?php
/**
 * Módulo: Plugins e tema.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Wporg;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Plugins;
use CeduWPA\Listas\Lista_Temas;

/**
 * Plugins e temas instalados, atualizações e plugins parados.
 */
final class Plugins_Tema extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'plugins-tema';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Plugins e tema', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'O que está instalado, o que está ativo, o que tem atualização e o que parou de ser mantido.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array(
			new Lista_Plugins(),
			new Lista_Temas(),
		);
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$listas = $this->listas();
		/** Lista de plugins. @var Lista_Plugins $plugins */
		$plugins = $listas['plugins'];
		$resumo  = $plugins->resumo();
		$wporg   = Wporg::dados();
		$tema    = wp_get_theme();

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Plugins instalados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $resumo['total'] ),
					/* translators: %s: quantidade de plugins ativos. */
					'detalhe' => sprintf( __( '%s ativos', 'cedu-wp-analytics' ), Formato::numero( $resumo['ativos'] ) ),
				),
				array(
					'rotulo' => __( 'Com atualização pendente', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( $resumo['pendentes'] ),
					'tom'    => $resumo['pendentes'] > 0 ? 'aviso' : 'ok',
				),
				array(
					'rotulo'  => __( 'Parados há mais de 2 anos', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $resumo['parados'] ),
					'detalhe' => __( 'sem nova versão no wordpress.org', 'cedu-wp-analytics' ),
					'tom'     => $resumo['parados'] > 0 ? 'aviso' : 'ok',
				),
				array(
					'rotulo'  => __( 'Tema ativo', 'cedu-wp-analytics' ),
					'valor'   => wp_strip_all_tags( (string) $tema->get( 'Name' ) ),
					/* translators: %s: versão do tema. */
					'detalhe' => sprintf( __( 'versão %s', 'cedu-wp-analytics' ), (string) $tema->get( 'Version' ) ),
				),
			)
		);

		echo '<div class="cwpa-acoes-linha">';
		echo '<button type="button" class="button" data-cwpa-acao="wporg">' . esc_html__( 'Consultar o wordpress.org agora', 'cedu-wp-analytics' ) . '</button> ';
		echo '<span class="cwpa-acao-status" role="status">';
		if ( $wporg['consultado_em'] ) {
			/* translators: %s: data e hora. */
			echo esc_html( sprintf( __( 'Última consulta: %s. A consulta automática roda uma vez por dia.', 'cedu-wp-analytics' ), wp_date( 'd/m/Y H:i', $wporg['consultado_em'] ) ) );
		} else {
			echo esc_html__( 'O wordpress.org ainda não foi consultado. A consulta automática roda uma vez por dia.', 'cedu-wp-analytics' );
		}
		echo '</span></div>';

		foreach ( $listas as $lista ) {
			Visao::lista( $lista );
		}

		Visao::abrir_cartao( __( 'Bibliotecas incluídas no CEdu WP Analytics', 'cedu-wp-analytics' ), __( 'Código de terceiros que vem dentro deste painel.', 'cedu-wp-analytics' ) );
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Biblioteca', 'cedu-wp-analytics' ) . '</th><th scope="col">' . esc_html__( 'Versão', 'cedu-wp-analytics' ) . '</th><th scope="col">' . esc_html__( 'Licença', 'cedu-wp-analytics' ) . '</th><th scope="col">' . esc_html__( 'Uso', 'cedu-wp-analytics' ) . '</th></tr></thead><tbody>';
		$libs = array(
			array( 'Chart.js', '4.6.3', 'MIT', __( 'gráficos', 'cedu-wp-analytics' ), 'https://www.chartjs.org/' ),
			array( 'SimpleXLSXGen', '1.5.17', 'MIT', __( 'geração de planilhas XLSX', 'cedu-wp-analytics' ), 'https://github.com/shuchkin/simplexlsxgen' ),
			array( 'municipios-brasileiros', '2016', 'MIT', __( 'coordenadas e códigos IBGE dos municípios', 'cedu-wp-analytics' ), 'https://github.com/kelvins/municipios-brasileiros' ),
			array( 'Malha das UFs (IBGE)', '—', __( 'dados públicos', 'cedu-wp-analytics' ), __( 'contorno dos estados no mapa', 'cedu-wp-analytics' ), 'https://www.ibge.gov.br/geociencias/organizacao-do-territorio/malhas-territoriais.html' ),
		);
		foreach ( $libs as $lib ) {
			echo '<tr><td><a href="' . esc_url( $lib[4] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $lib[0] ) . '</a></td><td>' . esc_html( $lib[1] ) . '</td><td>' . esc_html( $lib[2] ) . '</td><td>' . esc_html( $lib[3] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		Visao::fechar_cartao();
	}
}
