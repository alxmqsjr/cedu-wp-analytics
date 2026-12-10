<?php
/**
 * Módulo: Mídia.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Midia as Fonte_Midia;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Midia;

/**
 * Biblioteca de mídia: espaço por tipo e por mês, maiores arquivos, não anexados, faltando no disco e sem texto alternativo.
 */
final class Midia extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'midia';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Mídia', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Quanto espaço a biblioteca ocupa, com o quê, desde quando, e os arquivos que merecem revisão.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Midia() );
	}

	/**
	 * Consulta de agregação no índice de mídia.
	 *
	 * @param string $sql Consulta com %i para a tabela (fixa do código).
	 * @return array
	 */
	private static function consultar( string $sql ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- tabela própria; consulta fixa do código.
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, Fonte_Midia::tabela() ), ARRAY_A );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		if ( ! Fonte_Midia::varrida_em() ) {
			// Primeira visita: a varredura roda em segundo plano, em lotes.
			Fonte_Midia::agendar();
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'O índice da biblioteca de mídia está sendo montado em segundo plano. Os números abaixo ficam completos quando a primeira varredura terminar; recarregue a página em alguns minutos ou use "Varrer agora".', 'cedu-wp-analytics' ) . '</p></div>';
		}

		$r = self::consultar(
			'SELECT COUNT(*) arquivos, SUM(bytes) bytes, SUM(pai_id IS NULL) soltos, SUM(IF(pai_id IS NULL, bytes, 0)) bytes_soltos,
			SUM(existe = 0) faltando, SUM(sem_alt = 1) sem_alt, SUM(bytes > 2097152) grandes FROM %i'
		)[0];

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Arquivos', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) $r['arquivos'] ),
					'detalhe' => Formato::bytes( (int) $r['bytes'] ) . ' ' . __( 'com as miniaturas', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Não anexados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) $r['soltos'] ),
					'detalhe' => Formato::bytes( (int) $r['bytes_soltos'] ),
				),
				array(
					'rotulo'  => __( 'Maiores que 2 MB', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) $r['grandes'] ),
					'detalhe' => __( 'candidatos a compressão', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo' => __( 'Faltando no disco', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( (int) $r['faltando'] ),
					'tom'    => (int) $r['faltando'] > 0 ? 'aviso' : 'ok',
				),
				array(
					'rotulo'  => __( 'Imagens sem texto alternativo', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) $r['sem_alt'] ),
					'detalhe' => __( 'acessibilidade', 'cedu-wp-analytics' ),
					'tom'     => (int) $r['sem_alt'] > 0 ? 'aviso' : 'ok',
				),
			)
		);

		$grupos = Fonte_Midia::grupos();
		$linhas = self::consultar( 'SELECT grupo, COUNT(*) n, SUM(bytes) bytes FROM %i GROUP BY grupo ORDER BY bytes DESC' );

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Espaço por tipo', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $l ) use ( $grupos ) {
					return array(
						'rotulo'  => ( $grupos[ $l['grupo'] ] ?? $l['grupo'] ) . ' (' . Formato::numero( (int) $l['n'] ) . ')',
						'valor'   => (int) $l['bytes'],
						'detalhe' => Formato::bytes( (int) $l['bytes'] ),
					);
				},
				$linhas
			)
		);
		Visao::fechar_cartao();
		$this->grafico_meses();
		echo '</div>';

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}

		$quando = Fonte_Midia::varrida_em();
		Visao::abrir_cartao( __( 'Varredura', 'cedu-wp-analytics' ), __( 'O índice da mídia é refeito uma vez por dia; anexos novos, editados ou apagados entram na hora. A varredura só lê os arquivos, nunca altera nem apaga.', 'cedu-wp-analytics' ) );
		echo '<p class="cwpa-acao"><button type="button" class="button" data-cwpa-acao="midia/varrer">' . esc_html__( 'Varrer agora', 'cedu-wp-analytics' ) . '</button> <span class="cwpa-acao-status" role="status" aria-live="polite">';
		if ( $quando ) {
			/* translators: %s: data e hora. */
			echo esc_html( sprintf( __( 'Última varredura completa: %s.', 'cedu-wp-analytics' ), wp_date( 'd/m/Y H:i', $quando ) ) );
		}
		echo '</span></p>';
		Visao::fechar_cartao();
	}

	/**
	 * Envios por mês nos últimos 24 meses (quantidade e MB).
	 *
	 * @return void
	 */
	private function grafico_meses(): void {
		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		$meses   = array();
		$rotulos = array();
		for ( $i = 23; $i >= 0; $i-- ) {
			$mes                            = $base->modify( "-{$i} months" );
			$meses[ $mes->format( 'Y-m' ) ] = array( 0, 0 );
			$rotulos[]                      = $mes->format( 'm/Y' );
		}
		foreach ( self::consultar( "SELECT DATE_FORMAT(data, '%%Y-%%m') mes, COUNT(*) n, SUM(bytes) bytes FROM %i GROUP BY mes" ) as $l ) {
			if ( isset( $meses[ $l['mes'] ] ) ) {
				$meses[ $l['mes'] ] = array( (int) $l['n'], round( (int) $l['bytes'] / 1048576, 1 ) );
			}
		}
		Visao::abrir_cartao( __( 'Envios por mês', 'cedu-wp-analytics' ), __( 'Arquivos enviados nos últimos 24 meses e o espaço que ocupam (MB, com miniaturas).', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'midia-meses',
			__( 'Envios por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Arquivos', 'cedu-wp-analytics' ),
					'valores' => array_column( $meses, 0 ),
				),
				array(
					'rotulo'  => __( 'MB', 'cedu-wp-analytics' ),
					'valores' => array_column( $meses, 1 ),
				),
			)
		);
		Visao::fechar_cartao();
	}
}
