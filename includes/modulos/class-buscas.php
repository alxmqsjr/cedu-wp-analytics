<?php
/**
 * Módulo: Buscas e páginas não encontradas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Downloads;
use CeduWPA\Formato;
use CeduWPA\Fotos;
use CeduWPA\Registros;

/**
 * Busca interna (termos e termos sem resultado) e 404 (endereços, origem e robôs), a partir dos registros próprios.
 */
final class Buscas extends Modulo {

	const DIAS = 90;

	/** {@inheritDoc} */
	public function slug(): string {
		return 'buscas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Buscas e páginas não encontradas', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function titulo_menu(): string {
		return __( 'Buscas e 404', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'O que as pessoas procuram no site e não encontram, e os endereços quebrados mais acessados. São contagens diárias, sem IP; robôs ficam fora.', 'cedu-wp-analytics' );
	}

	/**
	 * Ranking como barras.
	 *
	 * @param string $tipo Tipo.
	 * @return array
	 */
	private static function barras( string $tipo ): array {
		return array_map(
			static function ( $l ) {
				return array(
					'rotulo' => (string) $l['chave'],
					'valor'  => (int) $l['total'],
				);
			},
			Fotos::ranking( $tipo, self::DIAS, 20 )
		);
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$soma   = static function ( string $tipo ): int {
			return (int) array_sum( array_column( Fotos::ranking( $tipo, self::DIAS, 100000 ), 'total' ) );
		};
		$buscas = $soma( 'busca' );
		$vazias = $soma( 'busca_vazia' );
		$e404   = $soma( '404' );
		$robos  = $soma( '404_robo' );
		$dias   = Fotos::dias( 'busca' );
		$desde  = $dias ? (string) end( $dias )['dia'] : '';

		Visao::kpis(
			array(
				array(
					/* translators: %s: dias. */
					'rotulo'  => sprintf( __( 'Buscas em %s dias', 'cedu-wp-analytics' ), self::DIAS ),
					'valor'   => Formato::numero( $buscas ),
					/* translators: %s: data. */
					'detalhe' => $desde ? sprintf( __( 'registro desde %s', 'cedu-wp-analytics' ), mysql2date( 'd/m/Y', $desde ) ) : __( 'nenhuma busca registrada ainda', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Sem resultado', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $vazias ),
					/* translators: %s: porcentagem. */
					'detalhe' => sprintf( __( '%s%% das buscas', 'cedu-wp-analytics' ), Formato::numero( $buscas ? 100 * $vazias / $buscas : 0 ) ),
					'tom'     => $buscas && $vazias / $buscas > 0.2 ? 'aviso' : 'neutro',
				),
				array(
					'rotulo' => __( 'Páginas não encontradas (404)', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( $e404 ),
				),
				array(
					'rotulo'  => __( '404 de robôs', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $robos ),
					'detalhe' => __( 'contados à parte, sem endereço', 'cedu-wp-analytics' ),
				),
			)
		);

		echo '<p class="cwpa-nota">' . esc_html(
			sprintf(
				/* translators: 1: dias guardados. */
				__( 'Com o cache de página do servidor, uma busca ou um 404 repetidos podem ser servidos do cache sem passar pelo WordPress: os números são um piso. Termos com e-mail ou números longos (CPF, telefone) são trocados por um marcador. Os registros são apagados depois de %1$s dias.', 'cedu-wp-analytics' ),
				Registros::DIAS_GUARDADOS
			)
		) . '</p>';

		$meses   = Fotos::por_mes( array( 'busca', 'busca_vazia', '404' ), 12 );
		$rotulos = array();
		$serie   = array(
			'busca'       => array(),
			'busca_vazia' => array(),
			'404'         => array(),
		);
		for ( $i = 11; $i >= 0; $i-- ) {
			$mes       = gmdate( 'Y-m', strtotime( gmdate( 'Y-m-01' ) . " -{$i} months" ) );
			$rotulos[] = substr( $mes, 5, 2 ) . '/' . substr( $mes, 0, 4 );
			foreach ( array_keys( $serie ) as $tipo ) {
				$serie[ $tipo ][] = $meses[ $tipo ][ $mes ] ?? 0;
			}
		}

		Visao::abrir_cartao( __( 'Por mês', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'buscas-meses',
			__( 'Buscas e 404 por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Buscas', 'cedu-wp-analytics' ),
					'valores' => $serie['busca'],
				),
				array(
					'rotulo'  => __( 'Sem resultado', 'cedu-wp-analytics' ),
					'valores' => $serie['busca_vazia'],
				),
				array(
					'rotulo'  => __( '404', 'cedu-wp-analytics' ),
					'valores' => $serie['404'],
				),
			)
		);
		Visao::fechar_cartao();

		echo '<div class="cwpa-grade cwpa-grade-2">';
		/* translators: %s: dias. */
		Visao::abrir_cartao( sprintf( __( 'Termos mais buscados (%s dias)', 'cedu-wp-analytics' ), self::DIAS ) );
		Visao::barras( self::barras( 'busca' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Buscas sem resultado', 'cedu-wp-analytics' ), __( 'Pauta de conteúdo: o que as pessoas esperavam encontrar e o site não tem (ou tem com outro nome).', 'cedu-wp-analytics' ) );
		Visao::barras( self::barras( 'busca_vazia' ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Endereços não encontrados mais acessados', 'cedu-wp-analytics' ), __( 'Candidatos a redirecionamento (no plugin Redirection, se estiver ativo).', 'cedu-wp-analytics' ) );
		Visao::barras( self::barras( '404' ) );
		if ( defined( 'REDIRECTION_VERSION' ) ) {
			echo '<p class="cwpa-acao"><a class="button" href="' . esc_url( admin_url( 'tools.php?page=redirection.php' ) ) . '">' . esc_html__( 'Abrir o Redirection', 'cedu-wp-analytics' ) . '</a></p>';
		}
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'De onde vêm os 404', 'cedu-wp-analytics' ), __( 'Só o domínio da página anterior. "Link do próprio site" indica link quebrado no conteúdo.', 'cedu-wp-analytics' ) );
		Visao::barras( self::barras( '404_origem' ) );
		Visao::fechar_cartao();
		echo '</div>';

		$this->redirecionamentos();
	}
	/**
	 * Redirecionamentos do plugin Redirection: os mais usados, os sem uso, as cadeias e os destinos que não existem.
	 *
	 * @return void
	 */
	private function redirecionamentos(): void {
		global $wpdb;
		$tabela = $wpdb->prefix . 'redirection_items';
		if ( ! Downloads::existe( $tabela ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela de outro plugin.
		$itens = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, url, action_type, action_data, last_count, last_access, status FROM %i WHERE match_type = 'url' AND regex = 0", $tabela ), ARRAY_A );
		if ( ! $itens ) {
			return;
		}

		$ativos    = array_filter(
			$itens,
			static function ( $i ) {
				return 'enabled' === $i['status'];
			}
		);
		$origens   = array();
		$um_ano    = gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS );
		$nunca     = 0;
		$parados   = 0;
		$cadeias   = array();
		$quebrados = array();
		foreach ( $ativos as $i ) {
			$origens[ untrailingslashit( strtolower( (string) $i['url'] ) ) ] = $i;
			$nunca   += 0 === (int) $i['last_count'] ? 1 : 0;
			$parados += (int) $i['last_count'] > 0 && $i['last_access'] < $um_ano ? 1 : 0;
		}
		foreach ( $ativos as $i ) {
			if ( 'url' !== $i['action_type'] ) {
				continue;
			}
			$caminho = self::caminho_local( (string) $i['action_data'] );
			if ( null === $caminho ) {
				continue; // Destino em outro site: não é conferido.
			}
			if ( isset( $origens[ untrailingslashit( strtolower( $caminho ) ) ] ) ) {
				$cadeias[] = $i;
			} elseif ( ! self::destino_existe( $caminho ) ) {
				$quebrados[] = $i;
			}
		}
		$mostra = static function ( array $lista ): array {
			return array_map(
				static function ( $i ) {
					return array(
						'rotulo' => (string) $i['url'],
						'valor'  => '→ ' . self::encurtar( (string) $i['action_data'] ),
						'estado' => 'aviso',
					);
				},
				array_slice( $lista, 0, 10 )
			);
		};

		echo '<h2 id="cwpa-redirecionamentos" class="cwpa-secao">' . esc_html__( 'Redirecionamentos', 'cedu-wp-analytics' ) . '</h2>';
		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Situação', 'cedu-wp-analytics' ), __( 'Redirecionamentos simples do plugin Redirection (sem expressão regular).', 'cedu-wp-analytics' ) );
		Visao::itens(
			array(
				array(
					'rotulo' => __( 'Ativos', 'cedu-wp-analytics' ),
					/* translators: %s: quantidade de desativados. */
					'valor'  => Formato::numero( count( $ativos ) ) . ' ' . sprintf( __( '(%s desativados)', 'cedu-wp-analytics' ), Formato::numero( count( $itens ) - count( $ativos ) ) ),
					'estado' => 'info',
				),
				array(
					'rotulo' => __( 'Nunca usados', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( $nunca ),
					'estado' => 'info',
					'dica'   => __( 'Ninguém chegou pelo endereço antigo. Não é problema, mas podem ser revistos.', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo' => __( 'Sem uso há mais de um ano', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( $parados ),
					'estado' => 'info',
				),
				array(
					'rotulo' => __( 'Em cadeia', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( count( $cadeias ) ),
					'estado' => $cadeias ? 'aviso' : 'ok',
					'dica'   => __( 'O destino é outro endereço redirecionado: o visitante passa por dois saltos. Aponte direto para o destino final.', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo' => __( 'Destino não encontrado', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( count( $quebrados ) ),
					'estado' => $quebrados ? 'alerta' : 'ok',
					'dica'   => __( 'O destino é um endereço do próprio site que não corresponde a nenhum conteúdo, termo ou arquivo. Confira antes de mudar: alguns endereços são gerados por plugins.', 'cedu-wp-analytics' ),
				),
			)
		);
		echo '<p class="cwpa-acao"><a class="button" href="' . esc_url( admin_url( 'tools.php?page=redirection.php' ) ) . '">' . esc_html__( 'Abrir o Redirection', 'cedu-wp-analytics' ) . '</a></p>';
		Visao::fechar_cartao();

		usort(
			$ativos,
			static function ( $a, $b ) {
				return (int) $b['last_count'] <=> (int) $a['last_count'];
			}
		);
		Visao::abrir_cartao( __( 'Mais usados', 'cedu-wp-analytics' ), __( 'Acessos desde que o redirecionamento foi criado (contagem do Redirection).', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $i ) {
					return array(
						'rotulo'    => (string) $i['url'],
						'valor'     => (int) $i['last_count'],
						'subtitulo' => '→ ' . self::encurtar( (string) $i['action_data'] ),
					);
				},
				array_slice(
					array_filter(
						$ativos,
						static function ( $i ) {
							return (int) $i['last_count'] > 0;
						}
					),
					0,
					10
				)
			)
		);
		Visao::fechar_cartao();

		if ( $cadeias ) {
			Visao::abrir_cartao( __( 'Redirecionamentos em cadeia', 'cedu-wp-analytics' ) );
			Visao::itens( $mostra( $cadeias ) );
			Visao::fechar_cartao();
		}
		if ( $quebrados ) {
			Visao::abrir_cartao( __( 'Destinos não encontrados', 'cedu-wp-analytics' ) );
			Visao::itens( $mostra( $quebrados ) );
			Visao::fechar_cartao();
		}
		echo '</div>';
	}

	/**
	 * Destino para exibir: os do próprio site viram caminho relativo (sem http://dominio/pasta).
	 *
	 * @param string $destino Destino do redirecionamento.
	 * @return string
	 */
	private static function encurtar( string $destino ): string {
		if ( null === self::caminho_local( $destino ) || ! wp_parse_url( $destino, PHP_URL_HOST ) ) {
			return $destino;
		}
		$consulta = (string) wp_parse_url( $destino, PHP_URL_QUERY );
		return self::caminho_local( $destino ) . ( '' === $consulta ? '' : '?' . $consulta );
	}

	/**
	 * Caminho de um destino do próprio site, relativo ao endereço do site (null se for outro site).
	 *
	 * @param string $destino Destino do redirecionamento.
	 * @return string|null
	 */
	private static function caminho_local( string $destino ): ?string {
		$casa = wp_parse_url( home_url( '/' ) );
		$url  = wp_parse_url( $destino );
		if ( ! $url ) {
			return null;
		}
		if ( isset( $url['host'] ) && strtolower( $url['host'] ) !== strtolower( (string) ( $casa['host'] ?? '' ) ) ) {
			return null;
		}
		$caminho = (string) ( $url['path'] ?? '/' );
		$base    = untrailingslashit( (string) ( $casa['path'] ?? '' ) );
		if ( isset( $url['host'] ) && '' !== $base && 0 === strpos( $caminho, $base ) ) {
			$caminho = substr( $caminho, strlen( $base ) );
		}
		return '' === $caminho ? '/' : $caminho;
	}

	/**
	 * Se um caminho do site corresponde a um conteúdo, termo, arquivo de tipo ou arquivo enviado.
	 *
	 * @param string $caminho Caminho relativo ao endereço do site.
	 * @return bool
	 */
	private static function destino_existe( string $caminho ): bool {
		if ( '/' === $caminho || '' === trim( $caminho, '/' ) ) {
			return true;
		}
		$uploads          = wp_get_upload_dir();
		$base             = (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH );
		$casa             = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$relativo_uploads = substr( $base, strlen( $casa ) );
		if ( '' !== $relativo_uploads && 0 === strpos( $caminho, $relativo_uploads ) ) {
			return file_exists( $uploads['basedir'] . substr( $caminho, strlen( $relativo_uploads ) ) );
		}
		if ( url_to_postid( home_url( $caminho ) ) ) {
			return true;
		}
		$partes = array_values( array_filter( explode( '/', trim( $caminho, '/' ) ) ) );
		$ultimo = (string) end( $partes );
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $tipo ) {
			if ( $tipo->has_archive && in_array( is_string( $tipo->has_archive ) ? $tipo->has_archive : $tipo->rewrite['slug'] ?? $tipo->name, $partes, true ) ) {
				return true;
			}
		}
		foreach ( get_taxonomies( array( 'public' => true ) ) as $taxonomia ) {
			if ( get_term_by( 'slug', $ultimo, $taxonomia ) ) {
				return true;
			}
		}
		return (bool) get_page_by_path( trim( $caminho, '/' ), OBJECT, get_post_types( array( 'public' => true ) ) );
	}
}
