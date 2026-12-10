<?php
/**
 * Módulo: Início (visão geral).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Ambiente as Fonte_Ambiente;
use CeduWPA\Fontes\Downloads as Fonte_Downloads;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Conteudos;
use CeduWPA\Listas\Lista_Plugins;

/**
 * Indicadores principais, alertas e tendências.
 */
final class Visao_Geral extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'visao-geral';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Início', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Os números principais do portal e o que precisa de atenção.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$plugins  = ( new Lista_Plugins() )->resumo();
		$tipos    = $this->conteudo_por_tipo();
		$midia    = Fonte_Ambiente::midia();
		$recentes = $this->recentes( 30 );
		$usuarios = count_users();
		$temas    = $this->temas_pendentes();
		$core     = $this->core_pendente();

		$pendentes = $plugins['pendentes'] + $temas + ( $core ? 1 : 0 );

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Usuários', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $usuarios['total_users'] ),
					'detalhe' => __( 'contas cadastradas', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Conteúdos publicados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( array_sum( array_column( $tipos, 'valor' ) ) ),
					/* translators: %s: quantidade de tipos de conteúdo. */
					'detalhe' => sprintf( _n( 'em %s tipo de conteúdo', 'em %s tipos de conteúdo', count( $tipos ), 'cedu-wp-analytics' ), Formato::numero( count( $tipos ) ) ),
				),
				array(
					'rotulo'  => __( 'Biblioteca de mídia', 'cedu-wp-analytics' ),
					'valor'   => Formato::bytes( $midia['bytes'] ),
					/* translators: %s: quantidade de anexos. */
					'detalhe' => sprintf( __( '%s anexos', 'cedu-wp-analytics' ), Formato::numero( $midia['anexos'] ) ),
				),
				array(
					'rotulo'  => __( 'Novos usuários', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $recentes['usuarios'] ),
					'detalhe' => __( 'nos últimos 30 dias', 'cedu-wp-analytics' ),
					'link'    => Registro::url( 'usuarios' ),
				),
				array(
					'rotulo'  => __( 'Publicações recentes', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $recentes['publicacoes'] ),
					'detalhe' => __( 'nos últimos 30 dias', 'cedu-wp-analytics' ),
					'link'    => Registro::url( 'conteudo' ),
				),
				array(
					'rotulo'  => __( 'Atualizações pendentes', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $pendentes ),
					'detalhe' => __( 'WordPress, plugins e temas', 'cedu-wp-analytics' ),
					'tom'     => $pendentes > 0 ? 'aviso' : 'ok',
					'link'    => Registro::url( 'plugins-tema' ),
				),
				array(
					'rotulo'  => __( 'Downloads', 'cedu-wp-analytics' ),
					'valor'   => null === $recentes['downloads'] ? '—' : Formato::numero( $recentes['downloads'] ),
					'detalhe' => __( 'nos últimos 30 dias, sem robôs', 'cedu-wp-analytics' ),
					'link'    => null === $recentes['downloads'] ? '' : Registro::url( 'downloads' ),
				),
			)
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';

		Visao::abrir_cartao( __( 'Alertas', 'cedu-wp-analytics' ) );
		Visao::alertas( $this->alertas( $plugins, $temas, $core ) );
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Conteúdo publicado por tipo', 'cedu-wp-analytics' ) );
		Visao::barras( $tipos );
		Visao::fechar_cartao();

		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';

		list( $meses, $rotulos ) = $this->ultimos_meses( 12 );

		Visao::abrir_cartao( __( 'Publicações por mês', 'cedu-wp-analytics' ), __( 'Conteúdos publicados nos últimos 12 meses, de todos os tipos públicos.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'publicacoes',
			__( 'Publicações por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Publicações', 'cedu-wp-analytics' ),
					'valores' => $this->publicacoes_por_mes( $meses ),
				),
			)
		);
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Novos usuários por mês', 'cedu-wp-analytics' ), __( 'Contas criadas nos últimos 12 meses.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'usuarios',
			__( 'Novos usuários por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Novos usuários', 'cedu-wp-analytics' ),
					'valores' => $this->usuarios_por_mes( $meses ),
				),
			)
		);
		Visao::fechar_cartao();

		echo '</div>';
	}

	/**
	 * Tipos de conteúdo públicos com a quantidade publicada.
	 *
	 * @return array<int,array{rotulo:string,valor:int}>
	 */
	private function conteudo_por_tipo(): array {
		$itens = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $tipo ) {
			if ( ! in_array( $tipo->name, Lista_Conteudos::nomes_tipos(), true ) ) {
				continue;
			}
			$contagem = wp_count_posts( $tipo->name );
			$total    = (int) ( $contagem->publish ?? 0 );
			if ( $total > 0 ) {
				$itens[] = array(
					'rotulo' => Lista_Conteudos::rotulo_tipo( $tipo->name, (string) $tipo->labels->name ),
					'valor'  => $total,
				);
			}
		}
		usort(
			$itens,
			static function ( $a, $b ) {
				return $b['valor'] <=> $a['valor'];
			}
		);
		return $itens;
	}

	/**
	 * Os últimos N meses, do mais antigo ao atual.
	 *
	 * @param int $quantidade Meses.
	 * @return array{0:string[],1:string[]} Chaves AAAA-MM e rótulos MM/AAAA.
	 */
	private function ultimos_meses( int $quantidade ): array {
		$chaves  = array();
		$rotulos = array();
		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		for ( $i = $quantidade - 1; $i >= 0; $i-- ) {
			$mes       = $base->modify( "-{$i} months" );
			$chaves[]  = $mes->format( 'Y-m' );
			$rotulos[] = $mes->format( 'm/Y' );
		}
		return array( $chaves, $rotulos );
	}

	/**
	 * Publicações por mês.
	 *
	 * @param string[] $meses Chaves AAAA-MM.
	 * @return int[]
	 */
	private function publicacoes_por_mes( array $meses ): array {
		global $wpdb;

		$tipos = Lista_Conteudos::nomes_tipos();
		if ( ! $tipos ) {
			return array_fill( 0, count( $meses ), 0 );
		}
		$marcadores = implode( ',', array_fill( 0, count( $tipos ), '%s' ) );
		$inicio     = $meses[0] . '-01 00:00:00';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- agregação por mês sem API equivalente; marcadores gerados acima.
		$linhas = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(post_date, '%%Y-%%m') AS mes, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($marcadores) AND post_date >= %s GROUP BY mes", array_merge( $tipos, array( $inicio ) ) ), OBJECT_K );

		return array_map(
			static function ( $mes ) use ( $linhas ) {
				return isset( $linhas[ $mes ] ) ? (int) $linhas[ $mes ]->total : 0;
			},
			$meses
		);
	}

	/**
	 * Novos usuários por mês.
	 *
	 * @param string[] $meses Chaves AAAA-MM.
	 * @return int[]
	 */
	private function usuarios_por_mes( array $meses ): array {
		global $wpdb;
		$inicio = get_gmt_from_date( $meses[0] . '-01 00:00:00' );
		// Converte a data UTC de cadastro para o fuso do site antes de agrupar.
		$deslocamento = (int) round( wp_timezone()->getOffset( new \DateTimeImmutable( 'now' ) ) / MINUTE_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- agregação por mês sem API equivalente.
		$linhas = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(DATE_ADD(user_registered, INTERVAL %d MINUTE), '%%Y-%%m') AS mes, COUNT(*) AS total FROM {$wpdb->users} WHERE user_registered >= %s GROUP BY mes", $deslocamento, $inicio ), OBJECT_K );

		return array_map(
			static function ( $mes ) use ( $linhas ) {
				return isset( $linhas[ $mes ] ) ? (int) $linhas[ $mes ]->total : 0;
			},
			$meses
		);
	}

	/**
	 * Quantidade de temas com atualização.
	 *
	 * @return int
	 */
	private function temas_pendentes(): int {
		$atualizacoes = get_site_transient( 'update_themes' );
		return is_object( $atualizacoes ) && isset( $atualizacoes->response ) ? count( (array) $atualizacoes->response ) : 0;
	}

	/**
	 * Nova versão do WordPress, se houver.
	 *
	 * @return string
	 */
	private function core_pendente(): string {
		$core = get_site_transient( 'update_core' );
		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $oferta ) {
				if ( isset( $oferta->response ) && 'upgrade' === $oferta->response ) {
					return (string) $oferta->current;
				}
			}
		}
		return '';
	}

	/**
	 * Alertas reunidos dos outros módulos.
	 *
	 * @param array  $plugins Resumo dos plugins.
	 * @param int    $temas   Temas com atualização.
	 * @param string $core    Nova versão do WordPress.
	 * @return array
	 */
	private function alertas( array $plugins, int $temas, string $core ): array {
		$ambiente = Registro::url( 'ambiente' );
		$pag_plug = Registro::url( 'plugins-tema' );
		$alertas  = array();

		if ( $plugins['pendentes'] > 0 ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: %s: quantidade de plugins. */
				'texto'  => sprintf( _n( '%s plugin com atualização pendente.', '%s plugins com atualização pendente.', $plugins['pendentes'], 'cedu-wp-analytics' ), Formato::numero( $plugins['pendentes'] ) ),
				'link'   => $pag_plug,
			);
		}
		if ( $temas > 0 ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: %s: quantidade de temas. */
				'texto'  => sprintf( _n( '%s tema com atualização pendente.', '%s temas com atualização pendente.', $temas, 'cedu-wp-analytics' ), Formato::numero( $temas ) ),
				'link'   => $pag_plug,
			);
		}
		if ( $plugins['parados'] > 0 ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: %s: quantidade de plugins. */
				'texto'  => sprintf( _n( '%s plugin sem atualização no wordpress.org há mais de dois anos.', '%s plugins sem atualização no wordpress.org há mais de dois anos.', $plugins['parados'], 'cedu-wp-analytics' ), Formato::numero( $plugins['parados'] ) ),
				'link'   => $pag_plug,
			);
		}
		foreach ( Fonte_Ambiente::alertas() as $item ) {
			if ( $core && 'WordPress' === $item['rotulo'] ) {
				$alertas[] = array(
					'estado' => 'aviso',
					'texto'  => $item['dica'],
					'link'   => $ambiente,
				);
				continue;
			}
			$alertas[] = array(
				'estado' => $item['estado'],
				'texto'  => $item['rotulo'] . ': ' . $item['valor'] . ( $item['dica'] ? ' — ' . $item['dica'] : '' ),
				'link'   => $ambiente,
			);
		}

		$alertas = array_merge( $alertas, $this->alertas_privacidade() );

		usort(
			$alertas,
			static function ( $a, $b ) {
				return ( 'alerta' === $b['estado'] ) <=> ( 'alerta' === $a['estado'] );
			}
		);

		return $alertas;
	}
	/**
	 * Movimento dos últimos dias: novos usuários, publicações e downloads (null sem Download Monitor).
	 *
	 * @param int $dias Dias.
	 * @return array{usuarios:int,publicacoes:int,downloads:int|null}
	 */
	private function recentes( int $dias ): array {
		global $wpdb;
		$desde = gmdate( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS );
		$tipos = Lista_Conteudos::nomes_tipos();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- contagem simples, uma vez por tela.
		$usuarios    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->users} WHERE user_registered >= %s", $desde ) );
		$publicacoes = 0;
		if ( $tipos ) {
			$marcadores = implode( ',', array_fill( 0, count( $tipos ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- marcadores gerados acima.
			$publicacoes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($marcadores) AND post_date_gmt >= %s", array_merge( $tipos, array( $desde ) ) ) );
		}
		$downloads = null;
		if ( Fonte_Downloads::disponivel() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- condição fixa do código.
			$downloads = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE download_date >= NOW() - INTERVAL %d DAY AND NOT ' . Fonte_Downloads::sql_robo(), Fonte_Downloads::tabela_log(), $dias ) );
		}
		return compact( 'usuarios', 'publicacoes', 'downloads' );
	}

	/**
	 * Alertas de privacidade: pedidos de titulares parados e IPs completos antigos nos downloads.
	 *
	 * @return array
	 */
	private function alertas_privacidade(): array {
		global $wpdb;
		$alertas = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- contagem simples dos pedidos de privacidade (tipo user_request do WordPress).
		$parados = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'user_request' AND post_status IN ('request-pending','request-confirmed') AND post_date_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 15 * DAY_IN_SECONDS ) ) );
		if ( $parados > 0 ) {
			$alertas[] = array(
				'estado' => 'alerta',
				/* translators: %s: quantidade de pedidos. */
				'texto'  => sprintf( _n( '%s pedido de dados pessoais (LGPD) aberto há mais de 15 dias.', '%s pedidos de dados pessoais (LGPD) abertos há mais de 15 dias.', $parados, 'cedu-wp-analytics' ), Formato::numero( $parados ) ),
				'link'   => admin_url( 'export-personal-data.php' ),
			);
		}

		$ips = Fonte_Downloads::ips_antigos();
		if ( $ips > 0 ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: 1: quantidade de registros, 2: meses. */
				'texto'  => sprintf( _n( '%1$s registro de download com mais de %2$s meses ainda guarda o IP completo.', '%1$s registros de download com mais de %2$s meses ainda guardam o IP completo.', $ips, 'cedu-wp-analytics' ), Formato::numero( $ips ), Formato::numero( Fonte_Downloads::MESES_IP ) ),
				'link'   => Registro::url( 'downloads', 'ips-downloads' ),
			);
		}
		return $alertas;
	}
}
