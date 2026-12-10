<?php
/**
 * Módulo: Downloads.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Downloads as Fonte;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Downloads;
use CeduWPA\Listas\Lista_Materiais;

/**
 * Download Monitor (registro detalhado) e leituras de PDFs incorporados pelo EmbedPress.
 */
final class Downloads extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'downloads';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Downloads', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Materiais baixados pelo Download Monitor e PDFs lidos no site. Os números excluem robôs; o IP dos visitantes nunca é mostrado.', 'cedu-wp-analytics' );
	}

	/**
	 * Se há dados do Download Monitor ou do EmbedPress.
	 *
	 * @return bool
	 */
	public static function disponivel(): bool {
		return Fonte::disponivel() || Fonte::embedpress();
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return Fonte::disponivel() ? array( new Lista_Materiais(), new Lista_Downloads() ) : array();
	}

	/**
	 * Consulta de agregação no registro de downloads.
	 *
	 * @param string $sql Consulta fixa do código, com %i para a tabela.
	 * @return array
	 */
	private static function consultar( string $sql ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- consulta fixa do código; tabela em %i.
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, Fonte::tabela_log() ), ARRAY_A );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		if ( Fonte::disponivel() ) {
			$this->download_monitor();
		}
		if ( Fonte::embedpress() ) {
			$this->embedpress();
		}
		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
		if ( Fonte::disponivel() ) {
			self::cartao_ips();
		}
	}

	/**
	 * IP dos downloads antigos: situação e ação explícita de encurtar (LGPD, decisão 9d).
	 *
	 * @return void
	 */
	public static function cartao_ips(): void {
		$antigos   = Fonte::ips_antigos();
		$historico = (array) get_option( Fonte::OPCAO_IPS, array() );
		Visao::abrir_cartao(
			__( 'IP dos downloads com mais de 12 meses', 'cedu-wp-analytics' ),
			__( 'O Download Monitor guarda o IP completo de cada download, sem prazo. O painel nunca mostra esses IPs. Encurtar troca o último número do IPv4 por zero (e, no IPv6, guarda só o início), o que mantém a região aproximada e deixa de identificar a pessoa. A ação altera a tabela do Download Monitor e não pode ser desfeita; os downloads dos últimos 12 meses não mudam.', 'cedu-wp-analytics' ),
			'ips-downloads'
		);
		$itens  = array(
			array(
				'rotulo' => __( 'Registros com IP completo e mais de 12 meses', 'cedu-wp-analytics' ),
				'valor'  => Formato::numero( $antigos ),
				'estado' => $antigos ? 'aviso' : 'ok',
			),
		);
		$ultima = end( $historico );
		if ( $ultima ) {
			$quem    = get_userdata( (int) $ultima['usuario'] );
			$itens[] = array(
				'rotulo' => __( 'Último encurtamento', 'cedu-wp-analytics' ),
				/* translators: 1: data, 2: pessoa, 3: quantidade. */
				'valor'  => sprintf( __( '%1$s, por %2$s: %3$s registros', 'cedu-wp-analytics' ), wp_date( 'd/m/Y H:i', (int) $ultima['quando'] ), $quem ? $quem->display_name : '—', Formato::numero( (int) $ultima['n'] ) ),
				'estado' => 'info',
			);
		}
		Visao::itens( $itens );
		if ( $antigos ) {
			/* translators: %s: quantidade. */
			$confirmar = sprintf( __( 'Encurtar o IP de %s registros de download com mais de 12 meses? Isso altera a tabela do Download Monitor e não pode ser desfeito. Recomenda-se ter um backup recente do banco.', 'cedu-wp-analytics' ), Formato::numero( $antigos ) );
			echo '<p class="cwpa-acao"><button type="button" class="button" data-cwpa-acao="downloads/encurtar-ips" data-cwpa-confirmar="' . esc_attr( $confirmar ) . '">' . esc_html__( 'Encurtar os IPs antigos', 'cedu-wp-analytics' ) . '</button> <span class="cwpa-acao-status" role="status" aria-live="polite"></span></p>';
		}
		Visao::fechar_cartao();
	}

	/**
	 * KPIs, gráfico mensal e mais baixados.
	 *
	 * @return void
	 */
	private function download_monitor(): void {
		$robo   = Fonte::sql_robo();
		$humano = "NOT {$robo}";
		$r      = self::consultar(
			"SELECT COUNT(*) total, SUM({$robo}) robos, SUM({$humano} AND download_date >= NOW() - INTERVAL 30 DAY) dias_30,
			SUM({$humano} AND download_date >= NOW() - INTERVAL 12 MONTH) meses_12,
			COUNT(DISTINCT IF({$humano} AND download_date >= NOW() - INTERVAL 12 MONTH, user_ip, NULL)) visitantes,
			SUM({$humano} AND user_id > 0) logados, MIN(download_date) desde FROM %i"
		)[0];

		$total   = (int) $r['total'];
		$robos   = (int) $r['robos'];
		$humanos = $total - $robos;

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Downloads registrados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $humanos ),
					/* translators: %s: data. */
					'detalhe' => $r['desde'] ? sprintf( __( 'sem robôs, desde %s', 'cedu-wp-analytics' ), mysql2date( 'd/m/Y', $r['desde'] ) ) : '',
				),
				array(
					'rotulo' => __( 'Últimos 30 dias', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( (int) $r['dias_30'] ),
				),
				array(
					'rotulo'  => __( 'Últimos 12 meses', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) $r['meses_12'] ),
					/* translators: %s: visitantes distintos. */
					'detalhe' => sprintf( __( 'de %s visitantes distintos', 'cedu-wp-analytics' ), Formato::numero( (int) $r['visitantes'] ) ),
				),
				array(
					'rotulo'  => __( 'Robôs', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $robos ),
					/* translators: %s: porcentagem. */
					'detalhe' => sprintf( __( '%s%% do registro, fora das contas', 'cedu-wp-analytics' ), Formato::numero( $total ? 100 * $robos / $total : 0 ) ),
					'tom'     => $total && $robos / $total > 0.3 ? 'aviso' : 'ok',
				),
				array(
					'rotulo'  => __( 'Por usuários logados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) $r['logados'] ),
					'detalhe' => __( 'o resto é anônimo', 'cedu-wp-analytics' ),
				),
			)
		);

		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		$meses   = array();
		$rotulos = array();
		for ( $i = 23; $i >= 0; $i-- ) {
			$mes                            = $base->modify( "-{$i} months" );
			$meses[ $mes->format( 'Y-m' ) ] = array( 0, 0 );
			$rotulos[]                      = $mes->format( 'm/Y' );
		}
		foreach ( self::consultar( "SELECT DATE_FORMAT(download_date, '%%Y-%%m') mes, SUM({$humano}) humanos, SUM({$robo}) robos FROM %i GROUP BY mes" ) as $l ) {
			if ( isset( $meses[ $l['mes'] ] ) ) {
				$meses[ $l['mes'] ] = array( (int) $l['humanos'], (int) $l['robos'] );
			}
		}

		$top   = self::consultar(
			"SELECT download_id id, COUNT(*) n FROM %i WHERE {$humano} AND download_date >= NOW() - INTERVAL 12 MONTH GROUP BY download_id ORDER BY n DESC LIMIT 10"
		);
		$nomes = Fonte::materiais();

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Downloads por mês', 'cedu-wp-analytics' ), __( 'Últimos 24 meses. Robôs aparecem à parte e ficam fora das outras contas.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'downloads-meses',
			__( 'Downloads por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Pessoas', 'cedu-wp-analytics' ),
					'valores' => array_column( $meses, 0 ),
				),
				array(
					'rotulo'  => __( 'Robôs', 'cedu-wp-analytics' ),
					'valores' => array_column( $meses, 1 ),
				),
			)
		);
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Mais baixados', 'cedu-wp-analytics' ), __( 'Últimos 12 meses, sem robôs.', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $l ) use ( $nomes ) {
					return array(
						/* translators: %d: id do material removido. */
						'rotulo' => $nomes[ (int) $l['id'] ] ?? sprintf( __( 'Material removido (#%d)', 'cedu-wp-analytics' ), (int) $l['id'] ),
						'valor'  => (int) $l['n'],
						'link'   => isset( $nomes[ (int) $l['id'] ] ) ? (string) get_edit_post_link( (int) $l['id'], 'raw' ) : '',
					);
				},
				$top
			)
		);
		Visao::fechar_cartao();
		echo '</div>';
	}

	/**
	 * Leituras dos PDFs incorporados (EmbedPress): por PDF e por dispositivo.
	 *
	 * @return void
	 */
	private function embedpress(): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabelas do EmbedPress, só leitura.
		$pdfs = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT title, embed_type, SUM(total_views) leituras, SUM(total_impressions) exibicoes FROM %i GROUP BY title, embed_type ORDER BY leituras DESC LIMIT 15', Fonte::tabela_embedpress() ), ARRAY_A );
		$disp = Fonte::existe( Fonte::tabela_embedpress_navegadores() )
			? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT device_type d, COUNT(*) n FROM %i GROUP BY device_type ORDER BY n DESC', Fonte::tabela_embedpress_navegadores() ), ARRAY_A )
			: array();
		// phpcs:enable

		$nomes_disp = array(
			'desktop' => __( 'Computador', 'cedu-wp-analytics' ),
			'mobile'  => __( 'Celular', 'cedu-wp-analytics' ),
			'tablet'  => __( 'Tablet', 'cedu-wp-analytics' ),
			'unknown' => __( 'Desconhecido', 'cedu-wp-analytics' ),
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Conteúdos incorporados mais lidos', 'cedu-wp-analytics' ), __( 'Registro do EmbedPress: "leituras" são aberturas do visualizador; entre parênteses, quantas vezes ele apareceu na tela.', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $l ) {
					return array(
						'rotulo'  => html_entity_decode( (string) $l['title'], ENT_QUOTES, 'UTF-8' ) . ' (' . $l['embed_type'] . ')',
						'valor'   => (int) $l['leituras'],
						'detalhe' => Formato::numero( (int) $l['leituras'] ) . ' (' . Formato::numero( (int) $l['exibicoes'] ) . ')',
					);
				},
				$pdfs
			)
		);
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Dispositivo de quem lê', 'cedu-wp-analytics' ), __( 'Sessões registradas pelo EmbedPress.', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $l ) use ( $nomes_disp ) {
					return array(
						'rotulo' => $nomes_disp[ $l['d'] ] ?? (string) $l['d'],
						'valor'  => (int) $l['n'],
					);
				},
				$disp
			)
		);
		Visao::fechar_cartao();
		echo '</div>';
	}
}
