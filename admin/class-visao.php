<?php
/**
 * Componentes visuais reutilizados pelas páginas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Admin;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Listas\Lista;

/**
 * Cartões, alertas, gráficos e o contêiner das listas. Tudo escapado na saída.
 */
final class Visao {

	/**
	 * Listas usadas na página atual (vão para o JavaScript).
	 *
	 * @var array<string,Lista>
	 */
	private static array $listas = array();

	/**
	 * Gráficos da página atual.
	 *
	 * @var array<string,array>
	 */
	private static array $graficos = array();

	/**
	 * Listas registradas na página.
	 *
	 * @return array<string,Lista>
	 */
	public static function listas(): array {
		return self::$listas;
	}

	/**
	 * Gráficos registrados na página.
	 *
	 * @return array<string,array>
	 */
	public static function graficos(): array {
		return self::$graficos;
	}

	/**
	 * Linha de cartões de indicadores.
	 *
	 * @param array<int,array{rotulo:string,valor:string,detalhe?:string,tom?:string,link?:string}> $cartoes Cartões.
	 * @return void
	 */
	public static function kpis( array $cartoes ): void {
		echo '<div class="cwpa-kpis">';
		foreach ( $cartoes as $c ) {
			$tom = sanitize_html_class( $c['tom'] ?? 'neutro' );
			echo '<div class="cwpa-kpi cwpa-tom-' . esc_attr( $tom ) . '">';
			echo '<span class="cwpa-kpi-rotulo">' . esc_html( $c['rotulo'] ) . '</span>';
			echo '<span class="cwpa-kpi-valor">' . esc_html( $c['valor'] ) . '</span>';
			if ( ! empty( $c['detalhe'] ) ) {
				echo '<span class="cwpa-kpi-detalhe">' . esc_html( $c['detalhe'] ) . '</span>';
			}
			if ( ! empty( $c['link'] ) ) {
				echo '<a class="cwpa-kpi-link" href="' . esc_url( $c['link'] ) . '">' . esc_html__( 'Ver detalhes', 'cedu-wp-analytics' ) . ' <span aria-hidden="true">→</span></a>';
			}
			echo '</div>';
		}
		echo '</div>';
	}

	/**
	 * Abre um cartão (seção) com título.
	 *
	 * @param string $titulo    Título.
	 * @param string $descricao Texto de apoio.
	 * @param string $id        Âncora opcional.
	 * @return void
	 */
	public static function abrir_cartao( string $titulo, string $descricao = '', string $id = '' ): void {
		echo '<section class="cwpa-cartao"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		echo '<h2 class="cwpa-cartao-titulo">' . esc_html( $titulo ) . '</h2>';
		if ( $descricao ) {
			echo '<p class="cwpa-cartao-descricao">' . esc_html( $descricao ) . '</p>';
		}
	}

	/**
	 * Fecha o cartão.
	 *
	 * @return void
	 */
	public static function fechar_cartao(): void {
		echo '</section>';
	}

	/**
	 * Lista de itens rótulo/valor com estado (ok, info, aviso, alerta).
	 *
	 * @param array $itens Itens de Fontes\Ambiente.
	 * @return void
	 */
	public static function itens( array $itens ): void {
		echo '<dl class="cwpa-itens">';
		foreach ( $itens as $item ) {
			$estado = sanitize_html_class( $item['estado'] ?? 'info' );
			echo '<div class="cwpa-item cwpa-estado-' . esc_attr( $estado ) . '">';
			echo '<dt>' . esc_html( $item['rotulo'] ) . '</dt>';
			echo '<dd><span class="cwpa-item-valor">' . esc_html( $item['valor'] ) . '</span>';
			if ( in_array( $estado, array( 'aviso', 'alerta' ), true ) ) {
				echo ' <span class="cwpa-selo cwpa-selo-' . esc_attr( $estado ) . '">' . esc_html( 'alerta' === $estado ? __( 'Alerta', 'cedu-wp-analytics' ) : __( 'Atenção', 'cedu-wp-analytics' ) ) . '</span>';
			}
			if ( ! empty( $item['dica'] ) ) {
				echo '<span class="cwpa-item-dica">' . esc_html( $item['dica'] ) . '</span>';
			}
			echo '</dd></div>';
		}
		echo '</dl>';
	}

	/**
	 * Lista de alertas com link.
	 *
	 * @param array<int,array{estado:string,texto:string,link?:string}> $alertas Alertas.
	 * @return void
	 */
	public static function alertas( array $alertas ): void {
		if ( ! $alertas ) {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhum alerta no momento.', 'cedu-wp-analytics' ) . '</p>';
			return;
		}
		echo '<ul class="cwpa-alertas">';
		foreach ( $alertas as $a ) {
			$estado = sanitize_html_class( $a['estado'] );
			echo '<li class="cwpa-alerta cwpa-estado-' . esc_attr( $estado ) . '">';
			echo '<span class="cwpa-selo cwpa-selo-' . esc_attr( $estado ) . '">' . esc_html( 'alerta' === $estado ? __( 'Alerta', 'cedu-wp-analytics' ) : __( 'Atenção', 'cedu-wp-analytics' ) ) . '</span> ';
			echo '<span>' . esc_html( $a['texto'] ) . '</span>';
			if ( ! empty( $a['link'] ) ) {
				echo ' <a href="' . esc_url( $a['link'] ) . '">' . esc_html__( 'Ver', 'cedu-wp-analytics' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Contêiner de uma lista (tabela, filtros, paginação e exportação são montados pelo JavaScript).
	 *
	 * @param Lista $lista    Lista.
	 * @param array $iniciais Filtros já aplicados ao abrir (por exemplo, a edição escolhida na tela).
	 * @return void
	 */
	public static function lista( Lista $lista, array $iniciais = array() ): void {
		self::$listas[ $lista->id() ] = $lista;

		$iniciais = $lista->sanear_filtros( $iniciais );

		self::abrir_cartao( $lista->titulo(), $lista->descricao(), 'lista-' . $lista->id() );
		echo '<div class="cwpa-lista" data-lista="' . esc_attr( $lista->id() ) . '"' . ( $iniciais ? ' data-filtros="' . esc_attr( (string) wp_json_encode( $iniciais ) ) . '"' : '' ) . '>';
		echo '<p class="cwpa-carregando">' . esc_html__( 'Carregando…', 'cedu-wp-analytics' ) . '</p>';
		echo '<noscript>' . esc_html__( 'Esta tabela precisa de JavaScript.', 'cedu-wp-analytics' ) . '</noscript>';
		echo '</div>';
		self::fechar_cartao();
	}

	/**
	 * Barras horizontais em HTML (proporções simples, sem Chart.js).
	 *
	 * @param array<int,array{rotulo:string,valor:float|int,detalhe?:string,subtitulo?:string,link?:string}> $itens Itens já ordenados (detalhe: substitui o número; subtitulo: segunda linha sob o rótulo; link: abre o item no painel).
	 * @return void
	 */
	public static function barras( array $itens ): void {
		if ( ! $itens ) {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Sem dados.', 'cedu-wp-analytics' ) . '</p>';
			return;
		}
		$maximo = max( 1, max( array_column( $itens, 'valor' ) ) );
		echo '<ul class="cwpa-barras">';
		foreach ( $itens as $item ) {
			$pct = round( 100 * (float) $item['valor'] / $maximo, 1 );
			echo '<li class="cwpa-barra">';
			$rotulo = esc_html( $item['rotulo'] );
			if ( ! empty( $item['link'] ) ) {
				$rotulo = '<a href="' . esc_url( $item['link'] ) . '" target="_blank" rel="noopener">' . $rotulo . '</a>';
			}
			if ( ! empty( $item['subtitulo'] ) ) {
				$rotulo .= '<span class="cwpa-barra-subtitulo" title="' . esc_attr( $item['subtitulo'] ) . '">' . esc_html( $item['subtitulo'] ) . '</span>';
			}
			echo '<span class="cwpa-barra-rotulo" title="' . esc_attr( $item['rotulo'] ) . '">' . $rotulo . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado acima com esc_html e esc_url.
			echo '<span class="cwpa-barra-trilho" aria-hidden="true"><span class="cwpa-barra-preenchida" style="width:' . esc_attr( (string) $pct ) . '%"></span></span>';
			echo '<span class="cwpa-barra-valor">' . esc_html( $item['detalhe'] ?? number_format_i18n( (float) $item['valor'] ) ) . '</span>';
			echo '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Gráfico de barras ou linhas (Chart.js), com a tabela de dados acessível logo abaixo.
	 *
	 * @param string $id      Identificador.
	 * @param string $titulo  Título.
	 * @param string $tipo    bar ou line.
	 * @param array  $rotulos Rótulos do eixo X.
	 * @param array  $series  array( array( 'rotulo' => ..., 'valores' => array() ) ).
	 * @return void
	 */
	public static function grafico( string $id, string $titulo, string $tipo, array $rotulos, array $series ): void {
		wp_enqueue_script( 'cedu-wpa-chartjs' );

		self::$graficos[ $id ] = array(
			'tipo'    => in_array( $tipo, array( 'bar', 'line' ), true ) ? $tipo : 'bar',
			'rotulos' => array_values( array_map( 'strval', $rotulos ) ),
			'series'  => array_map(
				static function ( $s ) {
					return array(
						'rotulo'  => (string) $s['rotulo'],
						'valores' => array_values( array_map( 'floatval', $s['valores'] ) ),
					);
				},
				$series
			),
		);

		echo '<figure class="cwpa-grafico">';
		echo '<figcaption class="cwpa-grafico-titulo">' . esc_html( $titulo ) . '</figcaption>';
		echo '<div class="cwpa-grafico-area"><canvas data-grafico="' . esc_attr( $id ) . '" role="img" aria-label="' . esc_attr( $titulo ) . '"></canvas></div>';
		echo '<details class="cwpa-grafico-dados"><summary>' . esc_html__( 'Ver os dados do gráfico', 'cedu-wp-analytics' ) . '</summary>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Período', 'cedu-wp-analytics' ) . '</th>';
		foreach ( $series as $s ) {
			echo '<th scope="col">' . esc_html( $s['rotulo'] ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( array_values( $rotulos ) as $i => $rotulo ) {
			echo '<tr><th scope="row">' . esc_html( $rotulo ) . '</th>';
			foreach ( $series as $s ) {
				echo '<td>' . esc_html( number_format_i18n( (float) ( array_values( $s['valores'] )[ $i ] ?? 0 ) ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></details>';
		echo '</figure>';
	}
}
