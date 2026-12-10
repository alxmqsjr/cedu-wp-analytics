<?php
/**
 * Módulo do Cemaden Educação: acervo pedagógico.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Midia;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Conteudos;
use CeduWPA\Modulos\Modulo;

/**
 * Atividades da Rede, Jornadas pedagógicas, Midiateca, Notícias e Eventos históricos.
 */
final class Modulo_Acervo extends Modulo {

	const DIAS_PARADO = 180;

	/** {@inheritDoc} */
	public function slug(): string {
		return 'acervo';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Acervo pedagógico', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function titulo_menu(): string {
		return __( 'Acervo', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Atividades da Rede, Jornadas pedagógicas, Midiateca, Notícias, Glossário e os eventos que ficaram no banco.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		$listas = array( new Lista_Atividades_Rede() );
		if ( Lista_Eventos::total() > 0 ) {
			$listas[] = new Lista_Eventos();
		}
		return $listas;
	}

	/**
	 * Contagem por status de um tipo.
	 *
	 * @param string $tipo Tipo de conteúdo.
	 * @return array<string,int>
	 */
	private static function por_status( string $tipo ): array {
		$contagem = (array) wp_count_posts( $tipo );
		return array_map( 'intval', $contagem );
	}

	/**
	 * Uso dos termos de uma taxonomia nos conteúdos publicados de um tipo.
	 *
	 * @param string $tipo      Tipo de conteúdo.
	 * @param string $taxonomia Taxonomia.
	 * @param int    $limite    Máximo de termos.
	 * @return array<int,array{rotulo:string,valor:int}>
	 */
	private static function termos( string $tipo, string $taxonomia, int $limite = 12 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- agregação por termo, uma vez por tela.
		$linhas = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.name rotulo, COUNT(*) valor FROM {$wpdb->term_relationships} tr
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = %s AND p.post_status = 'publish'
				GROUP BY t.term_id ORDER BY valor DESC LIMIT %d",
				$taxonomia,
				$tipo,
				$limite
			),
			ARRAY_A
		);
		return array_map(
			static function ( $l ) {
				return array(
					'rotulo' => html_entity_decode( (string) $l['rotulo'], ENT_QUOTES, 'UTF-8' ),
					'valor'  => (int) $l['valor'],
				);
			},
			$linhas
		);
	}

	/**
	 * Mais vistos de um tipo pelo primeiro contador de visualização.
	 *
	 * @param string $tipo Tipo de conteúdo.
	 * @return array
	 */
	private static function mais_vistos( string $tipo ): array {
		global $wpdb;
		$chave = array_key_first( Lista_Conteudos::contadores() );
		if ( null === $chave ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ranking de uma meta.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.ID id, p.post_title rotulo, CAST(m.meta_value AS UNSIGNED) valor FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s AND p.post_status = 'publish' ORDER BY valor DESC LIMIT 10", $chave, $tipo ), ARRAY_A );
		return array_map(
			static function ( $l ) {
				return array(
					'rotulo' => html_entity_decode( (string) $l['rotulo'], ENT_QUOTES, 'UTF-8' ),
					'valor'  => (int) $l['valor'],
					'link'   => \CeduWPA\Formato::link_post( (int) $l['id'] ),
				);
			},
			$linhas
		);
	}

	/**
	 * Conta valores de uma coluna das linhas e devolve barras ordenadas.
	 *
	 * @param array  $linhas  Linhas.
	 * @param string $coluna  Coluna.
	 * @param string $vazio   Rótulo para vazio.
	 * @param bool   $por_chave Ordenar pela chave (anos) em vez do total.
	 * @return array
	 */
	private static function contar( array $linhas, string $coluna, string $vazio, bool $por_chave = false ): array {
		$conta = array();
		foreach ( $linhas as $l ) {
			$valor           = '' !== (string) $l[ $coluna ] ? (string) $l[ $coluna ] : $vazio;
			$conta[ $valor ] = ( $conta[ $valor ] ?? 0 ) + 1;
		}
		if ( $por_chave ) {
			krsort( $conta );
		} else {
			arsort( $conta );
		}
		$saida = array();
		foreach ( $conta as $rotulo => $valor ) {
			$saida[] = array(
				'rotulo' => (string) $rotulo,
				'valor'  => $valor,
			);
		}
		return $saida;
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$atividades = ( new Lista_Atividades_Rede() )->consultar( array(), 'ano', 'desc', 0, 100000 )['linhas'];
		$publicadas = array_values(
			array_filter(
				$atividades,
				static function ( $l ) {
					return __( 'Publicada', 'cedu-wp-analytics' ) === $l['situacao'];
				}
			)
		);
		$sem_imagem = count(
			array_filter(
				$publicadas,
				static function ( $l ) {
					return ! $l['imagem'];
				}
			)
		);

		$jornadas  = self::por_status( 'jornada' );
		$ativ_jorn = self::por_status( 'atividade' );
		$midiateca = self::por_status( 'midiateca' );
		$noticias  = self::por_status( 'post' );
		$eventos   = Lista_Eventos::total();
		$parados   = self::noticias_paradas();
		$arquivos  = $this->arquivos_midiateca();

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Atividades da Rede', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( count( $publicadas ) ),
					/* translators: 1: rascunhos, 2: sem imagem. */
					'detalhe' => sprintf( __( '%1$s rascunhos; %2$s publicadas sem imagem', 'cedu-wp-analytics' ), Formato::numero( count( $atividades ) - count( $publicadas ) ), Formato::numero( $sem_imagem ) ),
					'link'    => '#cwpa-atividades',
				),
				array(
					'rotulo'  => __( 'Jornadas pedagógicas', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $jornadas['publish'] ?? 0 ),
					/* translators: %s: atividades. */
					'detalhe' => sprintf( __( '%s atividades de jornada publicadas', 'cedu-wp-analytics' ), Formato::numero( $ativ_jorn['publish'] ?? 0 ) ),
					'link'    => '#cwpa-jornadas',
				),
				array(
					'rotulo'  => __( 'Midiateca', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $midiateca['publish'] ?? 0 ),
					'detalhe' => $arquivos,
					'link'    => '#cwpa-midiateca',
				),
				array(
					'rotulo'  => __( 'Notícias', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $noticias['publish'] ?? 0 ),
					/* translators: 1: rascunhos, 2: parados, 3: dias. */
					'detalhe' => sprintf( __( '%1$s rascunhos, %2$s parados há mais de %3$s dias', 'cedu-wp-analytics' ), Formato::numero( $noticias['draft'] ?? 0 ), Formato::numero( $parados ), self::DIAS_PARADO ),
					'tom'     => $parados > 0 ? 'aviso' : 'ok',
					'link'    => '#cwpa-noticias',
				),
				array(
					'rotulo'  => __( 'Eventos (histórico)', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $eventos ),
					'detalhe' => __( 'plugin de eventos removido', 'cedu-wp-analytics' ),
				),
			)
		);

		echo '<h2 id="cwpa-atividades" class="cwpa-secao">' . esc_html__( 'Atividades da Rede', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Por ano', 'cedu-wp-analytics' ), __( 'Publicadas. Ano da data de início; sem ela, o da publicação.', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $publicadas, 'ano', '?', true ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por jornada', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $publicadas, 'jornada', __( '(sem jornada)', 'cedu-wp-analytics' ) ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por público', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $publicadas, 'publico', __( '(não informado)', 'cedu-wp-analytics' ) ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por UF da instituição', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $publicadas, 'uf', __( '(sem instituição ligada)', 'cedu-wp-analytics' ) ) );
		Visao::fechar_cartao();
		echo '</div>';

		echo '<h2 id="cwpa-jornadas" class="cwpa-secao">' . esc_html__( 'Jornadas pedagógicas', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Atividades por jornada', 'cedu-wp-analytics' ), __( 'Atividades de jornada publicadas, pela jornada a que pertencem.', 'cedu-wp-analytics' ) );
		Visao::barras( $this->atividades_por_jornada() );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Atividades por nível', 'cedu-wp-analytics' ) );
		Visao::barras( self::termos( 'atividade', 'nivel' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Jornadas mais vistas', 'cedu-wp-analytics' ), __( 'Pelo contador de visualizações (subconta desde out/2026).', 'cedu-wp-analytics' ) );
		Visao::barras( self::mais_vistos( 'jornada' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Atividades de jornada mais vistas', 'cedu-wp-analytics' ) );
		Visao::barras( self::mais_vistos( 'atividade' ) );
		Visao::fechar_cartao();
		echo '</div>';

		echo '<h2 id="cwpa-midiateca" class="cwpa-secao">' . esc_html__( 'Midiateca', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Por formato', 'cedu-wp-analytics' ) );
		Visao::barras( self::termos( 'midiateca', 'formato', 20 ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por categoria', 'cedu-wp-analytics' ) );
		Visao::barras( self::termos( 'midiateca', 'category' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por ano de publicação', 'cedu-wp-analytics' ) );
		Visao::barras( self::por_ano( 'midiateca' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Mais vistos', 'cedu-wp-analytics' ), __( 'Pelo contador de visualizações (subconta desde out/2026).', 'cedu-wp-analytics' ) );
		Visao::barras( self::mais_vistos( 'midiateca' ) );
		Visao::fechar_cartao();
		echo '</div>';

		echo '<h2 id="cwpa-noticias" class="cwpa-secao">' . esc_html__( 'Notícias', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->grafico_noticias();
		Visao::abrir_cartao( __( 'Por categoria', 'cedu-wp-analytics' ) );
		Visao::barras( self::termos( 'post', 'category' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por edição da campanha', 'cedu-wp-analytics' ) );
		Visao::barras( self::termos( 'post', 'edicao' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Mais vistas', 'cedu-wp-analytics' ), __( 'Pelo contador de visualizações (subconta desde out/2026).', 'cedu-wp-analytics' ) );
		Visao::barras( self::mais_vistos( 'post' ) );
		Visao::fechar_cartao();
		echo '</div>';

		$this->glossario_eventos();

		echo '<p class="cwpa-nota">';
		/* translators: %s: link para a lista de conteúdos. */
		printf( esc_html__( 'Para listar e exportar notícias ou itens da Midiateca com filtros, use a lista de conteúdos na página %s.', 'cedu-wp-analytics' ), '<a href="' . esc_url( admin_url( 'admin.php?page=cedu-wpa-conteudo#lista-conteudos' ) ) . '">' . esc_html__( 'Conteúdo', 'cedu-wp-analytics' ) . '</a>' );
		echo '</p>';

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}

	/**
	 * Notícias em rascunho sem edição há mais de DIAS_PARADO dias.
	 *
	 * @return int
	 */
	private static function noticias_paradas(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- contagem simples.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'draft' AND post_modified_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - self::DIAS_PARADO * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Publicados por ano de um tipo.
	 *
	 * @param string $tipo Tipo.
	 * @return array
	 */
	private static function por_ano( string $tipo ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- agregação simples.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT YEAR(post_date) rotulo, COUNT(*) valor FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' GROUP BY rotulo ORDER BY rotulo DESC", $tipo ), ARRAY_A );
		return array_map(
			static function ( $l ) {
				return array(
					'rotulo' => (string) $l['rotulo'],
					'valor'  => (int) $l['valor'],
				);
			},
			$linhas
		);
	}

	/**
	 * Atividades de jornada publicadas por jornada (meta "atividade" guarda o id da jornada).
	 *
	 * @return array
	 */
	private function atividades_por_jornada(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- agregação simples.
		$linhas = (array) $wpdb->get_results( "SELECT j.post_title rotulo, COUNT(*) valor FROM {$wpdb->posts} a JOIN {$wpdb->postmeta} m ON m.post_id = a.ID AND m.meta_key = 'atividade' JOIN {$wpdb->posts} j ON j.ID = m.meta_value AND j.post_type = 'jornada' WHERE a.post_type = 'atividade' AND a.post_status = 'publish' GROUP BY j.ID ORDER BY valor DESC", ARRAY_A );
		return array_map(
			static function ( $l ) {
				return array(
					'rotulo' => html_entity_decode( (string) $l['rotulo'], ENT_QUOTES, 'UTF-8' ),
					'valor'  => (int) $l['valor'],
				);
			},
			$linhas
		);
	}

	/**
	 * Resumo dos arquivos anexados à Midiateca (pelo índice de mídia).
	 *
	 * @return string
	 */
	private function arquivos_midiateca(): string {
		global $wpdb;
		if ( ! Midia::varrida_em() ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(bytes) b FROM %i WHERE pai_tipo = 'midiateca'", Midia::tabela() ), ARRAY_A );
		/* translators: 1: arquivos, 2: tamanho. */
		return sprintf( __( '%1$s arquivos anexados, %2$s', 'cedu-wp-analytics' ), Formato::numero( (int) $r['n'] ), Formato::bytes( (int) $r['b'] ) );
	}

	/**
	 * Notícias publicadas por mês, últimos 24 meses.
	 *
	 * @return void
	 */
	private function grafico_noticias(): void {
		global $wpdb;
		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		$meses   = array();
		$rotulos = array();
		for ( $i = 23; $i >= 0; $i-- ) {
			$mes                            = $base->modify( "-{$i} months" );
			$meses[ $mes->format( 'Y-m' ) ] = 0;
			$rotulos[]                      = $mes->format( 'm/Y' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- agregação simples.
		$linhas = (array) $wpdb->get_results( "SELECT DATE_FORMAT(post_date, '%Y-%m') mes, COUNT(*) n FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' GROUP BY mes", ARRAY_A );
		foreach ( $linhas as $l ) {
			if ( isset( $meses[ $l['mes'] ] ) ) {
				$meses[ $l['mes'] ] = (int) $l['n'];
			}
		}
		Visao::abrir_cartao( __( 'Publicadas por mês', 'cedu-wp-analytics' ), __( 'Últimos 24 meses.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'noticias-meses',
			__( 'Notícias por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Notícias', 'cedu-wp-analytics' ),
					'valores' => array_values( $meses ),
				),
			)
		);
		Visao::fechar_cartao();
	}
	/**
	 * Glossário (verbetes por ano e mais vistos) e eventos históricos (por ano, passados e futuros).
	 *
	 * @return void
	 */
	private function glossario_eventos(): void {
		global $wpdb;
		$verbetes = post_type_exists( 'glossario' ) ? self::por_status( 'glossario' ) : array();
		$eventos  = Lista_Eventos::total();
		if ( empty( $verbetes['publish'] ) && ! $eventos ) {
			return;
		}
		echo '<h2 id="cwpa-glossario" class="cwpa-secao">' . esc_html__( 'Glossário e eventos', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		if ( ! empty( $verbetes['publish'] ) ) {
			/* translators: %s: quantidade de verbetes publicados. */
			Visao::abrir_cartao( sprintf( __( 'Glossário: verbetes criados por ano (%s publicados)', 'cedu-wp-analytics' ), Formato::numero( (int) $verbetes['publish'] ) ) );
			Visao::barras( self::por_ano( 'glossario' ) );
			Visao::fechar_cartao();
			Visao::abrir_cartao( __( 'Glossário: verbetes mais vistos', 'cedu-wp-analytics' ), __( 'Pelo contador de visualizações (subconta desde out/2026).', 'cedu-wp-analytics' ) );
			Visao::barras( self::mais_vistos( 'glossario' ) );
			Visao::fechar_cartao();
		}
		if ( $eventos ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tipo sem registro (plugin removido).
			$linhas  = (array) $wpdb->get_results( "SELECT LEFT(m.meta_value, 4) ano, SUM(m.meta_value < NOW()) passados, SUM(m.meta_value >= NOW()) futuros FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_EventStartDate' WHERE p.post_type = 'tribe_events' AND p.post_status = 'publish' GROUP BY ano ORDER BY ano", ARRAY_A );
			$futuros = (int) array_sum( array_column( $linhas, 'futuros' ) );
			Visao::abrir_cartao( __( 'Eventos publicados por ano de início', 'cedu-wp-analytics' ), $futuros ? sprintf( /* translators: %s: quantidade. */ _n( '%s evento ainda por acontecer.', '%s eventos ainda por acontecer.', $futuros, 'cedu-wp-analytics' ), Formato::numero( $futuros ) ) : __( 'Nenhum evento futuro: todos já aconteceram.', 'cedu-wp-analytics' ) );
			Visao::barras(
				array_map(
					static function ( $l ) {
						return array(
							'rotulo' => (string) $l['ano'],
							'valor'  => (int) $l['passados'] + (int) $l['futuros'],
						);
					},
					$linhas
				)
			);
			Visao::fechar_cartao();
		}
		echo '</div>';
	}
}
