<?php
/**
 * Dados do ambiente: versões, limites, banco, armazenamento e configuração.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Formato;

/**
 * Coleta de informações do servidor e do WordPress.
 *
 * Cada item é um array com rotulo, valor, estado (ok|info|aviso|alerta) e dica.
 */
final class Ambiente {

	const LIMITE_AUTOLOAD = 800 * KB_IN_BYTES; // Mesmo limite do Site Health.
	const CACHE_MIDIA     = 'cedu_wpa_midia_total';

	/**
	 * Grupos de itens para a página Ambiente.
	 *
	 * @return array<string,array<int,array>>
	 */
	public static function resumo(): array {
		return array(
			__( 'Versões', 'cedu-wp-analytics' )        => self::versoes(),
			__( 'Limites do PHP', 'cedu-wp-analytics' ) => self::limites(),
			__( 'Banco de dados', 'cedu-wp-analytics' ) => self::banco(),
			__( 'Armazenamento', 'cedu-wp-analytics' )  => self::armazenamento(),
			__( 'Configuração', 'cedu-wp-analytics' )   => self::configuracao(),
		);
	}

	/**
	 * Itens com aviso ou alerta, para a Visão geral.
	 *
	 * @return array<int,array>
	 */
	public static function alertas(): array {
		$saida = array();
		foreach ( self::resumo() as $itens ) {
			foreach ( $itens as $item ) {
				if ( in_array( $item['estado'], array( 'aviso', 'alerta' ), true ) ) {
					$saida[] = $item;
				}
			}
		}
		return $saida;
	}

	/**
	 * Monta um item.
	 *
	 * @param string $rotulo Rótulo.
	 * @param string $valor  Valor.
	 * @param string $estado ok|info|aviso|alerta.
	 * @param string $dica   Explicação.
	 * @return array
	 */
	private static function item( string $rotulo, string $valor, string $estado = 'info', string $dica = '' ): array {
		return array(
			'rotulo' => $rotulo,
			'valor'  => $valor,
			'estado' => $estado,
			'dica'   => $dica,
		);
	}

	/**
	 * Versões do WordPress, PHP, banco e servidor web.
	 *
	 * @return array
	 */
	private static function versoes(): array {
		global $wp_version;

		$itens = array();

		$core      = get_site_transient( 'update_core' );
		$nova_core = '';
		if ( is_object( $core ) && ! empty( $core->updates ) ) {
			foreach ( $core->updates as $oferta ) {
				if ( isset( $oferta->response ) && 'upgrade' === $oferta->response ) {
					$nova_core = (string) $oferta->current;
					break;
				}
			}
		}
		$itens[] = self::item(
			'WordPress',
			$wp_version . ( $nova_core ? ' → ' . $nova_core : '' ),
			$nova_core ? 'aviso' : 'ok',
			/* translators: %s: nova versão do WordPress. */
			$nova_core ? sprintf( __( 'Há uma atualização do WordPress disponível (%s).', 'cedu-wp-analytics' ), $nova_core ) : ''
		);

		$itens[] = self::item(
			'PHP',
			PHP_VERSION,
			version_compare( PHP_VERSION, '8.1', '<' ) ? 'alerta' : 'ok',
			version_compare( PHP_VERSION, '8.1', '<' ) ? __( 'Versão do PHP sem suporte de segurança. Atualize para 8.1 ou superior.', 'cedu-wp-analytics' ) : ''
		);

		$itens[] = self::item( __( 'Banco de dados', 'cedu-wp-analytics' ), self::servidor_banco() );

		$servidor = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$itens[]  = self::item( __( 'Servidor web', 'cedu-wp-analytics' ), $servidor ? $servidor : __( 'não informado', 'cedu-wp-analytics' ) );

		$itens[] = self::item( __( 'Interface do PHP', 'cedu-wp-analytics' ), PHP_SAPI );

		return $itens;
	}

	/**
	 * Nome e versão do servidor de banco (MySQL ou MariaDB).
	 *
	 * @return string
	 */
	public static function servidor_banco(): string {
		global $wpdb;
		$info = (string) $wpdb->db_server_info();
		if ( preg_match( '/(\d+\.\d+\.\d+)-MariaDB/i', $info, $m ) ) {
			return 'MariaDB ' . $m[1];
		}
		return 'MySQL ' . $wpdb->db_version();
	}

	/**
	 * Limites do PHP e do WordPress.
	 *
	 * @return array
	 */
	private static function limites(): array {
		$memoria = (string) ini_get( 'memory_limit' );
		$tempo   = (int) ini_get( 'max_execution_time' );

		return array(
			self::item(
				'memory_limit',
				$memoria,
				( '-1' !== $memoria && Formato::ini_bytes( $memoria ) < 128 * MB_IN_BYTES ) ? 'aviso' : 'ok',
				__( 'Memória máxima de cada requisição do PHP. O recomendado é pelo menos 128M.', 'cedu-wp-analytics' )
			),
			self::item( 'WP_MEMORY_LIMIT', (string) WP_MEMORY_LIMIT ),
			self::item( 'WP_MAX_MEMORY_LIMIT', (string) WP_MAX_MEMORY_LIMIT, 'info', __( 'Memória usada no painel administrativo.', 'cedu-wp-analytics' ) ),
			self::item(
				'max_execution_time',
				0 === $tempo ? __( 'sem limite', 'cedu-wp-analytics' ) : $tempo . ' s',
				( $tempo > 0 && $tempo < 30 ) ? 'aviso' : 'ok'
			),
			self::item( 'upload_max_filesize', (string) ini_get( 'upload_max_filesize' ) ),
			self::item( 'post_max_size', (string) ini_get( 'post_max_size' ) ),
			self::item( 'max_input_vars', (string) ini_get( 'max_input_vars' ) ),
		);
	}

	/**
	 * Tamanho do banco, autoload e transients.
	 *
	 * @return array
	 */
	private static function banco(): array {
		global $wpdb;

		$tabelas  = Banco::tabelas();
		$tamanho  = array_sum( wp_list_pluck( $tabelas, 'total' ) );
		$autoload = Banco::tamanho_autoload();

		$agora = time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- contagens de leitura, sem API equivalente.
		$transients = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( '_transient_timeout_' ) . '%'
			)
		);
		$vencidos   = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$agora
			)
		);
		// phpcs:enable

		return array(
			self::item( __( 'Tamanho do banco', 'cedu-wp-analytics' ), Formato::bytes( $tamanho ) . ' · ' . sprintf( /* translators: %s: quantidade de tabelas. */ _n( '%s tabela', '%s tabelas', count( $tabelas ), 'cedu-wp-analytics' ), Formato::numero( count( $tabelas ) ) ), 'info', __( 'No MySQL 8, o tamanho das tabelas pode estar defasado em até 24 horas (estatísticas em cache).', 'cedu-wp-analytics' ) ),
			self::item(
				__( 'Options carregadas em toda página (autoload)', 'cedu-wp-analytics' ),
				Formato::bytes( $autoload ),
				$autoload > self::LIMITE_AUTOLOAD ? 'aviso' : 'ok',
				__( 'Acima de 800 KB, o carregamento das options começa a pesar em todas as páginas.', 'cedu-wp-analytics' )
			),
			self::item(
				__( 'Transients', 'cedu-wp-analytics' ),
				/* translators: 1: total, 2: vencidos. */
				sprintf( __( '%1$s com validade, %2$s vencidos', 'cedu-wp-analytics' ), Formato::numero( $transients ), Formato::numero( $vencidos ) ),
				$vencidos > 500 ? 'aviso' : 'ok',
				__( 'Transients vencidos são apagados pelo WordPress uma vez por dia.', 'cedu-wp-analytics' )
			),
			self::item( __( 'Conjunto de caracteres', 'cedu-wp-analytics' ), $wpdb->charset . ' / ' . ( $wpdb->collate ? $wpdb->collate : __( 'padrão', 'cedu-wp-analytics' ) ) ),
			self::item( __( 'Prefixo das tabelas', 'cedu-wp-analytics' ), $wpdb->prefix ),
		);
	}

	/**
	 * Espaço em disco e mídia.
	 *
	 * @return array
	 */
	private static function armazenamento(): array {
		$itens = array();

		$livre = self::espaco_livre();
		if ( null !== $livre ) {
			$itens[] = self::item(
				__( 'Espaço livre no disco', 'cedu-wp-analytics' ),
				Formato::bytes( $livre ),
				$livre < 2 * GB_IN_BYTES ? 'alerta' : ( $livre < 10 * GB_IN_BYTES ? 'aviso' : 'ok' ),
				__( 'Espaço livre na partição do WordPress.', 'cedu-wp-analytics' )
			);
		} else {
			$itens[] = self::item( __( 'Espaço livre no disco', 'cedu-wp-analytics' ), __( 'indisponível neste servidor', 'cedu-wp-analytics' ) );
		}

		$midia   = self::midia();
		$itens[] = self::item(
			__( 'Biblioteca de mídia', 'cedu-wp-analytics' ),
			/* translators: 1: tamanho, 2: quantidade de anexos. */
			sprintf( __( '%1$s em %2$s anexos', 'cedu-wp-analytics' ), Formato::bytes( $midia['bytes'] ), Formato::numero( $midia['anexos'] ) ),
			'info',
			__( 'Soma do tamanho dos arquivos originais registrado em cada anexo (sem as miniaturas). Atualizado a cada 12 horas.', 'cedu-wp-analytics' )
		);

		$uploads = wp_get_upload_dir();
		$itens[] = self::item( __( 'Pasta de uploads', 'cedu-wp-analytics' ), wp_normalize_path( $uploads['basedir'] ) );

		return $itens;
	}

	/**
	 * Espaço livre, quando o servidor permite consultar.
	 *
	 * @return float|null
	 */
	private static function espaco_livre(): ?float {
		if ( ! function_exists( 'disk_free_space' ) || '' !== (string) ini_get( 'open_basedir' ) ) {
			return null;
		}
		$desativadas = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		if ( in_array( 'disk_free_space', $desativadas, true ) ) {
			return null;
		}
		$livre = disk_free_space( ABSPATH );
		return false === $livre ? null : (float) $livre;
	}

	/**
	 * Soma do tamanho dos anexos (metadado filesize), com cache de 12 horas.
	 *
	 * @return array{bytes:float,anexos:int}
	 */
	public static function midia(): array {
		$cache = get_transient( self::CACHE_MIDIA );
		if ( is_array( $cache ) ) {
			return $cache;
		}

		global $wpdb;
		$bytes  = 0.0;
		$anexos = 0;
		$ultimo = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- leitura em lotes; o resultado vai para um transient.
			$lote = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_metadata' AND meta_id > %d ORDER BY meta_id ASC LIMIT 1000",
					$ultimo
				)
			);
			foreach ( $lote as $linha ) {
				$ultimo = (int) $linha->meta_id;
				$meta   = maybe_unserialize( $linha->meta_value );
				if ( is_array( $meta ) && isset( $meta['filesize'] ) ) {
					$bytes += (float) $meta['filesize'];
				}
			}
			$cheio = 1000 === count( $lote );
		} while ( $cheio );

		$contagem = wp_count_posts( 'attachment' );
		$anexos   = (int) ( $contagem->inherit ?? 0 ) + (int) ( $contagem->private ?? 0 );

		$resultado = array(
			'bytes'  => $bytes,
			'anexos' => $anexos,
		);
		set_transient( self::CACHE_MIDIA, $resultado, 12 * HOUR_IN_SECONDS );

		return $resultado;
	}

	/**
	 * Constantes e opções de configuração relevantes para segurança e operação.
	 *
	 * @return array
	 */
	private static function configuracao(): array {
		$debug    = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$exibir   = $debug && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
		$editar   = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
		$mods     = defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS;
		$sem_cron = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$https    = 0 === strpos( home_url(), 'https://' );
		$atraso   = Cron::atrasados();

		$sim = __( 'Sim', 'cedu-wp-analytics' );
		$nao = __( 'Não', 'cedu-wp-analytics' );

		return array(
			self::item( 'WP_DEBUG', $debug ? $sim : $nao, 'info' ),
			self::item(
				__( 'Erros exibidos na tela', 'cedu-wp-analytics' ),
				$exibir ? $sim : $nao,
				$exibir ? 'alerta' : 'ok',
				__( 'Com WP_DEBUG ligado e WP_DEBUG_DISPLAY ligado, mensagens de erro (com caminhos do servidor) aparecem para os visitantes.', 'cedu-wp-analytics' )
			),
			self::item( 'WP_DEBUG_LOG', ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) ? $sim : $nao ),
			self::item(
				__( 'Editor de arquivos do painel desligado (DISALLOW_FILE_EDIT)', 'cedu-wp-analytics' ),
				$editar ? $sim : $nao,
				$editar ? 'ok' : 'aviso',
				__( 'O editor de temas e plugins do painel permite alterar código PHP pelo navegador. É recomendado desligá-lo.', 'cedu-wp-analytics' )
			),
			self::item( __( 'Instalação e atualização pelo painel bloqueadas (DISALLOW_FILE_MODS)', 'cedu-wp-analytics' ), $mods ? $sim : $nao ),
			self::item(
				__( 'Endereço com HTTPS', 'cedu-wp-analytics' ),
				$https ? $sim : $nao,
				$https ? 'ok' : 'alerta'
			),
			self::item(
				__( 'WP-Cron pelas visitas', 'cedu-wp-analytics' ),
				$sem_cron ? __( 'Desligado (cron do servidor)', 'cedu-wp-analytics' ) : __( 'Ligado', 'cedu-wp-analytics' ),
				'info'
			),
			self::item(
				__( 'Eventos do WP-Cron atrasados (mais de 1 hora)', 'cedu-wp-analytics' ),
				Formato::numero( $atraso ),
				$atraso > 0 ? 'aviso' : 'ok',
				__( 'Eventos que deveriam ter rodado há mais de uma hora. Veja a lista de eventos do WP-Cron abaixo.', 'cedu-wp-analytics' )
			),
			self::item( __( 'Cache de objetos persistente', 'cedu-wp-analytics' ), wp_using_ext_object_cache() ? $sim : $nao ),
			self::item( __( 'Tipo de ambiente', 'cedu-wp-analytics' ), wp_get_environment_type() ),
			self::item( __( 'Fuso horário', 'cedu-wp-analytics' ), wp_timezone_string() ),
			self::item( __( 'Idioma', 'cedu-wp-analytics' ), get_locale() ),
		);
	}
}
