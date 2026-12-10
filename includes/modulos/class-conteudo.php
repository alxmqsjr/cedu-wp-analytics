<?php
/**
 * Módulo: Conteúdo.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Conteudos;
use CeduWPA\Listas\Lista_Termos;

/**
 * Conteúdo por tipo, status e autor; rascunhos parados, imagem destacada, revisões, taxonomias e visualizações.
 */
final class Conteudo extends Modulo {

	const DIAS_PARADO = 180;

	/** {@inheritDoc} */
	public function slug(): string {
		return 'conteudo';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Conteúdo', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'O que está publicado e por quem, o que está parado ou desatualizado, o que falta (imagem, resumo, categoria), o que é mais visto e os comentários.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Conteudos(), new Lista_Termos() );
	}

	/**
	 * Lista de marcadores %s para os tipos.
	 *
	 * @param array $itens Itens.
	 * @return string
	 */
	private static function marcadores( array $itens ): string {
		return implode( ',', array_fill( 0, max( 1, count( $itens ) ), '%s' ) );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		global $wpdb;

		$tipos  = Lista_Conteudos::tipos();
		$nomes  = array_keys( $tipos );
		$in     = self::marcadores( $nomes );
		$limite = gmdate( 'Y-m-d H:i:s', time() - self::DIAS_PARADO * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- marcadores montados acima; valores em prepare.
		$por_tipo = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_type tipo, post_status status, COUNT(*) total, SUM(post_status = 'draft' AND post_modified_gmt < %s) parados,
				SUM(post_status = 'publish' AND NOT EXISTS(SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id')) sem_imagem
				FROM {$wpdb->posts} p WHERE post_type IN ({$in}) AND post_status IN ('publish','draft','pending','private','future') GROUP BY post_type, post_status",
				array_merge( array( $limite ), $nomes )
			),
			ARRAY_A
		);
		$revisoes = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		// Ranking de autores só com os tipos editoriais: cadastros e inscrições são de participantes.
		$editoriais = array_values( array_diff( $nomes, Lista_Conteudos::tipos_participantes() ) );
		$in_edit    = self::marcadores( $editoriais );
		$autores    = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(u.display_name, '') autor, COUNT(*) total FROM {$wpdb->posts} p LEFT JOIN {$wpdb->users} u ON u.ID = p.post_author
				WHERE p.post_type IN ({$in_edit}) AND p.post_status = 'publish' AND p.post_date >= %s GROUP BY autor ORDER BY total DESC LIMIT 10",
				array_merge( $editoriais, array( gmdate( 'Y-m-d', strtotime( '-12 months' ) ) ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		$publicados = 0;
		$rascunhos  = 0;
		$parados    = 0;
		$sem_imagem = 0;
		$barras     = array();
		foreach ( $por_tipo as $l ) {
			if ( 'publish' === $l['status'] ) {
				$publicados += (int) $l['total'];
				$barras[]    = array(
					'rotulo' => $tipos[ $l['tipo'] ] ?? $l['tipo'],
					'valor'  => (int) $l['total'],
				);
				// Só conta "sem imagem" nos tipos que aceitam imagem destacada.
				if ( post_type_supports( $l['tipo'], 'thumbnail' ) ) {
					$sem_imagem += (int) $l['sem_imagem'];
				}
			}
			if ( 'draft' === $l['status'] ) {
				$rascunhos += (int) $l['total'];
				$parados   += (int) $l['parados'];
			}
		}
		usort(
			$barras,
			static function ( $a, $b ) {
				return $b['valor'] <=> $a['valor'];
			}
		);

		$termos_sem_uso = 0;
		$termos         = get_terms(
			array(
				'taxonomy'   => array_keys( Lista_Termos::taxonomias() ),
				'hide_empty' => false,
				'fields'     => 'count',
			)
		);
		$todos_termos   = is_numeric( $termos ) ? (int) $termos : 0;
		$usados         = get_terms(
			array(
				'taxonomy'   => array_keys( Lista_Termos::taxonomias() ),
				'hide_empty' => true,
				'fields'     => 'count',
			)
		);
		$termos_sem_uso = $todos_termos - ( is_numeric( $usados ) ? (int) $usados : 0 );

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Publicados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $publicados ),
					/* translators: %s: quantidade de tipos. */
					'detalhe' => sprintf( __( 'em %s tipos públicos', 'cedu-wp-analytics' ), Formato::numero( count( $tipos ) ) ),
				),
				array(
					'rotulo'  => __( 'Rascunhos', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $rascunhos ),
					/* translators: 1: quantidade de rascunhos parados, 2: dias. */
					'detalhe' => sprintf( __( '%1$s parados há mais de %2$s dias', 'cedu-wp-analytics' ), Formato::numero( $parados ), self::DIAS_PARADO ),
					'tom'     => $parados > 0 ? 'aviso' : 'ok',
				),
				array(
					'rotulo'  => __( 'Sem imagem destacada', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $sem_imagem ),
					'detalhe' => __( 'publicados, nos tipos que aceitam imagem', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Revisões guardadas', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $revisoes ),
					/* translators: %s: limite configurado. */
					'detalhe' => defined( 'WP_POST_REVISIONS' ) ? sprintf( __( 'limite por conteúdo: %s', 'cedu-wp-analytics' ), is_bool( WP_POST_REVISIONS ) ? ( WP_POST_REVISIONS ? __( 'sem limite', 'cedu-wp-analytics' ) : '0' ) : (string) WP_POST_REVISIONS ) : __( 'sem limite configurado', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Termos sem uso', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $termos_sem_uso ),
					/* translators: %s: total de termos. */
					'detalhe' => sprintf( __( 'de %s termos', 'cedu-wp-analytics' ), Formato::numero( $todos_termos ) ),
					'link'    => '#lista-termos',
				),
			)
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Publicados por tipo', 'cedu-wp-analytics' ) );
		Visao::barras( $barras );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Quem mais publicou', 'cedu-wp-analytics' ), __( 'Autores com mais conteúdos publicados nos últimos 12 meses, sem os tipos preenchidos por participantes (cadastros e inscrições).', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $a ) {
					return array(
						'rotulo' => '' !== $a['autor'] ? $a['autor'] : __( '(autor removido)', 'cedu-wp-analytics' ),
						'valor'  => (int) $a['total'],
					);
				},
				$autores
			)
		);
		Visao::fechar_cartao();
		echo '</div>';

		$this->visualizacoes();
		$this->publicacoes( $editoriais, $tipos );
		$this->comentarios();

		echo '<h2 id="cwpa-listas-conteudo" class="cwpa-secao">' . esc_html__( 'Todos os conteúdos e termos', 'cedu-wp-analytics' ) . '</h2>';
		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}

	/**
	 * Ranking dos contadores de visualização.
	 *
	 * @return void
	 */
	private function visualizacoes(): void {
		global $wpdb;
		$contadores = Lista_Conteudos::contadores();
		if ( ! $contadores ) {
			return;
		}

		/**
		 * Aviso sobre a confiabilidade dos contadores (texto do perfil do site).
		 *
		 * @param string $aviso Aviso.
		 */
		$aviso = (string) apply_filters( 'cedu_wpa_aviso_contadores', __( 'Os contadores são gravados por plugins do site a cada visita. Com cache de página, eles deixam de contar parte das visitas.', 'cedu-wp-analytics' ) );

		echo '<div class="cwpa-grade cwpa-grade-2">';
		foreach ( $contadores as $chave => $rotulo ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- soma e ranking de uma meta, uma vez por tela.
			$top = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID id, p.post_title titulo, p.post_type tipo, CAST(m.meta_value AS UNSIGNED) total FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_status = 'publish' ORDER BY total DESC LIMIT 10", $chave ), ARRAY_A );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- idem.
			$soma  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(CAST(meta_value AS UNSIGNED)) FROM {$wpdb->postmeta} WHERE meta_key = %s", $chave ) );
			$itens = array();
			foreach ( $top as $t ) {
				$itens[] = array(
					'rotulo' => html_entity_decode( (string) $t['titulo'], ENT_QUOTES, 'UTF-8' ),
					'valor'  => (int) $t['total'],
					'link'   => Formato::link_post( (int) $t['id'] ),
				);
			}
			/* translators: 1: nome do contador, 2: soma. */
			Visao::abrir_cartao( sprintf( __( 'Mais vistos: %1$s (total %2$s)', 'cedu-wp-analytics' ), $rotulo, Formato::numero( $soma ) ), $aviso );
			Visao::barras( $itens );
			Visao::fechar_cartao();
		}
		echo '</div>';
	}
	/**
	 * Últimos 12 meses como chaves Y-m e rótulos m/Y.
	 *
	 * @return array{0:string[],1:string[]}
	 */
	private static function meses(): array {
		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		$meses   = array();
		$rotulos = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$mes       = $base->modify( "-{$i} months" );
			$meses[]   = $mes->format( 'Y-m' );
			$rotulos[] = $mes->format( 'm/Y' );
		}
		return array( $meses, $rotulos );
	}

	/**
	 * Publicações: ritmo por tipo, tempo do rascunho à publicação e o que merece revisão.
	 *
	 * @param string[]             $editoriais Tipos editoriais (sem os de participantes).
	 * @param array<string,string> $tipos      Tipo => rótulo.
	 * @return void
	 */
	private function publicacoes( array $editoriais, array $tipos ): void {
		global $wpdb;
		if ( ! $editoriais ) {
			return;
		}
		list( $meses, $rotulos ) = self::meses();
		$in                      = self::marcadores( $editoriais );
		$um_ano                  = gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- marcadores montados acima; valores em prepare.
		$por_mes = (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT post_type tipo, DATE_FORMAT(post_date, '%%Y-%%m') mes, COUNT(*) n FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$in}) AND post_date >= %s GROUP BY tipo, mes", array_merge( $editoriais, array( $meses[0] . '-01' ) ) ),
			ARRAY_A
		);
		// Primeira revisão (o primeiro salvamento) até a data de publicação.
		$tempos  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.post_type tipo, TIMESTAMPDIFF(HOUR, MIN(r.post_date), p.post_date) horas FROM {$wpdb->posts} p
				JOIN {$wpdb->posts} r ON r.post_parent = p.ID AND r.post_type = 'revision'
				WHERE p.post_status = 'publish' AND p.post_type IN ({$in}) AND p.post_date_gmt >= %s GROUP BY p.ID HAVING horas > 0",
				array_merge( $editoriais, array( $um_ano ) )
			),
			ARRAY_A
		);
		$revisao = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(post_modified_gmt < %s) desatualizados,
				SUM(post_type = 'post' AND post_excerpt = '') sem_resumo,
				SUM(post_type IN ('post','page') AND CHAR_LENGTH(TRIM(REGEXP_REPLACE(post_content, '<[^>]*>', ''))) < 300 AND NOT EXISTS(SELECT 1 FROM {$wpdb->postmeta} e WHERE e.post_id = p.ID AND e.meta_key = '_elementor_data')) curtos
				FROM {$wpdb->posts} p WHERE post_status = 'publish' AND post_type IN ({$in})",
				array_merge( array( $um_ano ), $editoriais )
			),
			ARRAY_A
		);
		$curtos  = (array) $wpdb->get_results(
			"SELECT ID id, post_title titulo, CHAR_LENGTH(TRIM(REGEXP_REPLACE(post_content, '<[^>]*>', ''))) n FROM {$wpdb->posts} p
				WHERE post_status = 'publish' AND post_type IN ('post','page') AND NOT EXISTS(SELECT 1 FROM {$wpdb->postmeta} e WHERE e.post_id = p.ID AND e.meta_key = '_elementor_data')
				HAVING n < 300 ORDER BY n ASC LIMIT 10",
			ARRAY_A
		);
		$padrao  = (int) get_option( 'default_category' );
		$sem_cat = in_array( 'post', $editoriais, true ) && $padrao ? (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND NOT EXISTS(
					SELECT 1 FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id
					WHERE r.object_id = p.ID AND x.taxonomy = 'category' AND x.term_id <> %d)",
				$padrao
			)
		) : 0;
		// phpcs:enable

		echo '<h2 id="cwpa-publicacoes" class="cwpa-secao">' . esc_html__( 'Publicações', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';

		// Ritmo por tipo: os quatro tipos com mais publicações e "outros".
		$serie = array();
		foreach ( $por_mes as $l ) {
			$serie[ $l['tipo'] ][ $l['mes'] ] = (int) $l['n'];
		}
		uasort(
			$serie,
			static function ( $a, $b ) {
				return array_sum( $b ) <=> array_sum( $a );
			}
		);
		$series = array();
		$outros = array();
		$n      = 0;
		foreach ( $serie as $tipo => $valores ) {
			if ( $n++ >= 4 ) {
				foreach ( $valores as $mes => $v ) {
					$outros[ $mes ] = ( $outros[ $mes ] ?? 0 ) + $v;
				}
				continue;
			}
			$series[] = array(
				'rotulo'  => $tipos[ $tipo ] ?? $tipo,
				'valores' => array_map(
					static function ( $mes ) use ( $valores ) {
						return $valores[ $mes ] ?? 0;
					},
					$meses
				),
			);
		}
		if ( $outros ) {
			$series[] = array(
				'rotulo'  => __( 'Outros', 'cedu-wp-analytics' ),
				'valores' => array_map(
					static function ( $mes ) use ( $outros ) {
						return $outros[ $mes ] ?? 0;
					},
					$meses
				),
			);
		}
		Visao::abrir_cartao( __( 'Publicações por mês e tipo', 'cedu-wp-analytics' ), __( 'Últimos 12 meses, sem os tipos preenchidos por participantes.', 'cedu-wp-analytics' ) );
		if ( $series ) {
			Visao::grafico( 'publicacoes-tipo', __( 'Publicações por mês e tipo', 'cedu-wp-analytics' ), 'bar', $rotulos, $series );
		} else {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nada publicado nos últimos 12 meses.', 'cedu-wp-analytics' ) . '</p>';
		}
		Visao::fechar_cartao();

		// Mediana de dias do primeiro salvamento até a publicação.
		$por_tipo = array();
		foreach ( $tempos as $t ) {
			$por_tipo[ $t['tipo'] ][] = (int) $t['horas'];
		}
		$barras = array();
		foreach ( $por_tipo as $tipo => $horas ) {
			sort( $horas );
			$meio     = intdiv( count( $horas ), 2 );
			$mediana  = count( $horas ) % 2 ? $horas[ $meio ] : ( $horas[ $meio - 1 ] + $horas[ $meio ] ) / 2;
			$barras[] = array(
				'rotulo'  => $tipos[ $tipo ] ?? $tipo,
				'valor'   => round( $mediana / 24, 1 ),
				/* translators: %s: quantidade de conteúdos. */
				'detalhe' => sprintf( _n( '%s conteúdo', '%s conteúdos', count( $horas ), 'cedu-wp-analytics' ), Formato::numero( count( $horas ) ) ),
			);
		}
		usort(
			$barras,
			static function ( $a, $b ) {
				return $b['valor'] <=> $a['valor'];
			}
		);
		Visao::abrir_cartao( __( 'Do rascunho à publicação (dias)', 'cedu-wp-analytics' ), __( 'Mediana de dias entre o primeiro salvamento e a publicação, nos conteúdos publicados nos últimos 12 meses que têm histórico de revisões. Conteúdos importados ou publicados de primeira não entram.', 'cedu-wp-analytics' ) );
		if ( $barras ) {
			Visao::barras( $barras );
		} else {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Sem histórico de revisões suficiente.', 'cedu-wp-analytics' ) . '</p>';
		}
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Merecem revisão', 'cedu-wp-analytics' ), __( 'Conteúdos publicados, sem os tipos preenchidos por participantes.', 'cedu-wp-analytics' ) );
		$itens = array(
			array(
				'rotulo' => __( 'Sem atualização há mais de um ano', 'cedu-wp-analytics' ),
				'valor'  => Formato::numero( (int) ( $revisao['desatualizados'] ?? 0 ) ),
				'estado' => 'info',
				'dica'   => __( 'Vale conferir se informações, links e datas ainda estão certos. Na lista abaixo, ordene por "Modificado".', 'cedu-wp-analytics' ),
			),
			array(
				'rotulo' => __( 'Posts e páginas quase vazios (menos de 300 caracteres de texto)', 'cedu-wp-analytics' ),
				'valor'  => Formato::numero( (int) ( $revisao['curtos'] ?? 0 ) ),
				'estado' => (int) ( $revisao['curtos'] ?? 0 ) > 0 ? 'aviso' : 'ok',
				'dica'   => __( 'Páginas montadas no Elementor ficam de fora, porque o texto delas não fica no conteúdo do post.', 'cedu-wp-analytics' ),
			),
		);
		if ( in_array( 'post', $editoriais, true ) ) {
			$itens[] = array(
				'rotulo' => __( 'Posts sem resumo', 'cedu-wp-analytics' ),
				'valor'  => Formato::numero( (int) ( $revisao['sem_resumo'] ?? 0 ) ),
				'estado' => 'info',
				'dica'   => __( 'Sem resumo, listagens e buscadores usam o começo do texto.', 'cedu-wp-analytics' ),
			);
			$itens[] = array(
				'rotulo' => __( 'Posts só na categoria padrão', 'cedu-wp-analytics' ),
				'valor'  => Formato::numero( $sem_cat ),
				'estado' => $sem_cat > 0 ? 'aviso' : 'ok',
				/* translators: %s: nome da categoria padrão. */
				'dica'   => sprintf( __( 'Categoria padrão: %s.', 'cedu-wp-analytics' ), $padrao ? get_cat_name( $padrao ) : '—' ),
			);
		}
		Visao::itens( $itens );
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Posts e páginas mais curtos', 'cedu-wp-analytics' ), __( 'Caracteres de texto, sem marcação. Outros tipos (Midiateca, por exemplo) guardam o conteúdo em campos próprios e não entram. O título abre a página.', 'cedu-wp-analytics' ) );
		if ( $curtos ) {
			Visao::barras(
				array_map(
					static function ( $c ) {
						return array(
							'rotulo' => html_entity_decode( (string) $c['titulo'], ENT_QUOTES, 'UTF-8' ),
							'valor'  => (int) $c['n'],
							'link'   => Formato::link_post( (int) $c['id'] ),
						);
					},
					$curtos
				)
			);
		} else {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhum conteúdo quase vazio.', 'cedu-wp-analytics' ) . '</p>';
		}
		Visao::fechar_cartao();
		echo '</div>';
	}

	/**
	 * Comentários: situação, ritmo e os conteúdos mais comentados.
	 *
	 * @return void
	 */
	private function comentarios(): void {
		global $wpdb;
		$contagem = wp_count_comments();
		if ( ! $contagem->total_comments && ! $contagem->spam && ! $contagem->trash ) {
			return;
		}
		list( $meses, $rotulos ) = self::meses();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- agregações sem API equivalente.
		$por_mes = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(comment_date, '%%Y-%%m') mes, COUNT(*) n FROM {$wpdb->comments} WHERE comment_approved IN ('0','1') AND comment_type IN ('comment','') AND comment_date >= %s GROUP BY mes", $meses[0] . '-01' ), OBJECT_K );
		$top     = (array) $wpdb->get_results( "SELECT ID id, post_title titulo, comment_count n FROM {$wpdb->posts} WHERE comment_count > 0 AND post_status = 'publish' ORDER BY comment_count DESC LIMIT 10", ARRAY_A );
		// phpcs:enable

		echo '<h2 id="cwpa-comentarios" class="cwpa-secao">' . esc_html__( 'Comentários', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Situação', 'cedu-wp-analytics' ) );
		Visao::itens(
			array(
				array(
					'rotulo' => __( 'Aprovados', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( (int) $contagem->approved ),
					'estado' => 'ok',
				),
				array(
					'rotulo' => __( 'Aguardando moderação', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( (int) $contagem->moderated ),
					'estado' => $contagem->moderated > 0 ? 'aviso' : 'ok',
				),
				array(
					'rotulo' => __( 'Spam', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( (int) $contagem->spam ),
					'estado' => 'info',
				),
				array(
					'rotulo' => __( 'Na lixeira', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( (int) $contagem->trash ),
					'estado' => 'info',
				),
			)
		);
		echo '<p class="cwpa-acao"><a class="button" href="' . esc_url( admin_url( 'edit-comments.php?comment_status=moderated' ) ) . '">' . esc_html__( 'Abrir a moderação', 'cedu-wp-analytics' ) . '</a></p>';
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Comentários por mês', 'cedu-wp-analytics' ), __( 'Recebidos nos últimos 12 meses (aprovados e pendentes).', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'comentarios-mes',
			__( 'Comentários por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Comentários', 'cedu-wp-analytics' ),
					'valores' => array_map(
						static function ( $mes ) use ( $por_mes ) {
							return isset( $por_mes[ $mes ] ) ? (int) $por_mes[ $mes ]->n : 0;
						},
						$meses
					),
				),
			)
		);
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Mais comentados', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $t ) {
					return array(
						'rotulo' => html_entity_decode( (string) $t['titulo'], ENT_QUOTES, 'UTF-8' ),
						'valor'  => (int) $t['n'],
						'link'   => Formato::link_post( (int) $t['id'] ),
					);
				},
				$top
			)
		);
		Visao::fechar_cartao();
		echo '</div>';
	}
}
