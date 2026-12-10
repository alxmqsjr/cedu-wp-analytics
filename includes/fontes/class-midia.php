<?php
/**
 * Índice da biblioteca de mídia: tamanho, tipo e uso de cada anexo.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Instalador;

/**
 * Tabela cedu_wpa_midia, preenchida em lotes (o tamanho no disco pode exigir ler cada arquivo).
 *
 * O tamanho vem dos metadados do anexo; se não houver, do arquivo no disco. Os arquivos nunca são
 * alterados nem apagados. Anexos novos ou removidos atualizam a linha na hora.
 */
final class Midia {

	const LOTE         = 300;
	const OPCAO_DATA   = 'cedu_wpa_midia_varrida_em';
	const OPCAO_CURSOR = 'cedu_wpa_midia_cursor';
	const EVENTO       = 'cedu_wpa_varrer_midia';

	/**
	 * Nome completo da tabela.
	 *
	 * @return string
	 */
	public static function tabela(): string {
		return Instalador::tabela( 'midia' );
	}

	/**
	 * Esquema (usado pelo Instalador).
	 *
	 * @param string $charset Charset e collation.
	 * @return string
	 */
	public static function esquema( string $charset ): string {
		$tabela = self::tabela();
		return "CREATE TABLE {$tabela} (
			id bigint(20) unsigned NOT NULL,
			titulo varchar(255) DEFAULT NULL,
			arquivo varchar(500) DEFAULT NULL,
			extensao varchar(10) DEFAULT NULL,
			mime varchar(100) DEFAULT NULL,
			grupo varchar(20) DEFAULT NULL,
			data datetime DEFAULT NULL,
			pai_id bigint(20) unsigned DEFAULT NULL,
			pai_tipo varchar(20) DEFAULT NULL,
			pai_titulo varchar(255) DEFAULT NULL,
			bytes bigint(20) unsigned DEFAULT NULL,
			existe tinyint(1) DEFAULT NULL,
			sem_alt tinyint(1) DEFAULT NULL,
			largura int(10) unsigned DEFAULT NULL,
			altura int(10) unsigned DEFAULT NULL,
			verificado_em datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY grupo (grupo),
			KEY data (data),
			KEY bytes (bytes)
		) {$charset};";
	}

	/**
	 * Liga a atualização imediata de anexos novos, editados e removidos.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_action( 'add_attachment', array( self::class, 'atualizar_um' ) );
		add_action( 'edit_attachment', array( self::class, 'atualizar_um' ) );
		add_action( 'delete_attachment', array( self::class, 'remover_um' ) );
		add_action( self::EVENTO, array( self::class, 'varrer_tudo' ) );
	}

	/**
	 * Grupo do tipo MIME.
	 *
	 * @param string $mime MIME.
	 * @return string
	 */
	public static function grupo( string $mime ): string {
		if ( 'application/pdf' === $mime ) {
			return 'pdf';
		}
		$base = strtok( $mime, '/' );
		if ( in_array( $base, array( 'image', 'video', 'audio' ), true ) ) {
			return $base;
		}
		if ( preg_match( '/word|excel|spreadsheet|presentation|powerpoint|opendocument|text\//', $mime ) ) {
			return 'documento';
		}
		if ( preg_match( '/zip|rar|7z|tar|gzip/', $mime ) ) {
			return 'compactado';
		}
		return 'outro';
	}

	/**
	 * Rótulos dos grupos.
	 *
	 * @return array<string,string>
	 */
	public static function grupos(): array {
		return array(
			'image'      => __( 'Imagem', 'cedu-wp-analytics' ),
			'pdf'        => __( 'PDF', 'cedu-wp-analytics' ),
			'video'      => __( 'Vídeo', 'cedu-wp-analytics' ),
			'audio'      => __( 'Áudio', 'cedu-wp-analytics' ),
			'documento'  => __( 'Documento', 'cedu-wp-analytics' ),
			'compactado' => __( 'Compactado', 'cedu-wp-analytics' ),
			'outro'      => __( 'Outro', 'cedu-wp-analytics' ),
		);
	}

	/**
	 * Monta a linha de um anexo.
	 *
	 * @param \WP_Post $post Anexo.
	 * @return array
	 */
	private static function linha( \WP_Post $post ): array {
		$meta    = wp_get_attachment_metadata( $post->ID );
		$meta    = is_array( $meta ) ? $meta : array();
		$caminho = get_attached_file( $post->ID, true );
		$existe  = $caminho && file_exists( $caminho );
		$bytes   = isset( $meta['filesize'] ) ? (int) $meta['filesize'] : ( $existe ? (int) filesize( $caminho ) : null );

		// As miniaturas geradas também ocupam espaço: soma o que os metadados informam.
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $tamanho ) {
			if ( isset( $tamanho['filesize'] ) && null !== $bytes ) {
				$bytes += (int) $tamanho['filesize'];
			}
		}

		$pai  = $post->post_parent ? get_post( $post->post_parent ) : null;
		$mime = (string) $post->post_mime_type;
		$rel  = (string) get_post_meta( $post->ID, '_wp_attached_file', true );

		return array(
			'id'            => $post->ID,
			'titulo'        => mb_substr( html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ), 0, 250 ),
			'arquivo'       => mb_substr( $rel, 0, 500 ),
			'extensao'      => strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) ),
			'mime'          => $mime,
			'grupo'         => self::grupo( $mime ),
			'data'          => $post->post_date,
			'pai_id'        => $pai ? $pai->ID : null,
			'pai_tipo'      => $pai ? $pai->post_type : null,
			'pai_titulo'    => $pai ? mb_substr( html_entity_decode( $pai->post_title, ENT_QUOTES, 'UTF-8' ), 0, 250 ) : null,
			'bytes'         => $bytes,
			'existe'        => $existe ? 1 : 0,
			'sem_alt'       => 0 === strpos( $mime, 'image/' ) ? ( '' === trim( (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ) ) ? 1 : 0 ) : null,
			'largura'       => isset( $meta['width'] ) ? (int) $meta['width'] : null,
			'altura'        => isset( $meta['height'] ) ? (int) $meta['height'] : null,
			'verificado_em' => current_time( 'mysql' ),
		);
	}

	/**
	 * Grava a linha de um anexo.
	 *
	 * @param int $id Id do anexo.
	 * @return void
	 */
	public static function atualizar_um( $id ): void {
		global $wpdb;
		$post = get_post( (int) $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$wpdb->replace( self::tabela(), self::linha( $post ) );
	}

	/**
	 * Remove a linha de um anexo apagado.
	 *
	 * @param int $id Id do anexo.
	 * @return void
	 */
	public static function remover_um( $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$wpdb->delete( self::tabela(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Processa um lote da varredura, a partir do último id visto.
	 *
	 * @param bool $recomecar Começa do primeiro anexo.
	 * @return array{feitos:int,total:int,concluida:bool}
	 */
	public static function varrer_lote( bool $recomecar = false ): array {
		global $wpdb;

		$cursor = $recomecar ? 0 : (int) get_option( self::OPCAO_CURSOR, 0 );
		if ( 0 === $cursor ) {
			// Começo de uma varredura: tira da tabela os anexos que não existem mais.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
			$wpdb->query( $wpdb->prepare( "DELETE m FROM %i m LEFT JOIN {$wpdb->posts} p ON p.ID = m.id AND p.post_type = 'attachment' WHERE p.ID IS NULL", self::tabela() ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ids em ordem, em lotes.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID > %d ORDER BY ID LIMIT %d", $cursor, self::LOTE ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- total para o progresso.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'" );

		update_meta_cache( 'post', $ids );
		foreach ( $ids as $id ) {
			self::atualizar_um( $id );
		}

		$concluida = count( $ids ) < self::LOTE;
		if ( $concluida ) {
			update_option( self::OPCAO_CURSOR, 0, false );
			update_option( self::OPCAO_DATA, time(), false );
			$feitos = $total;
		} else {
			$ultimo = (int) end( $ids );
			update_option( self::OPCAO_CURSOR, $ultimo, false );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- progresso.
			$feitos = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND ID <= %d", $ultimo ) );
		}

		return array(
			'feitos'    => $feitos,
			'total'     => $total,
			'concluida' => $concluida,
		);
	}

	/**
	 * Varre por até 40 segundos, continuando de onde a última parou. Se não terminar, agenda a continuação.
	 *
	 * @return bool Se a varredura terminou.
	 */
	public static function varrer_tudo(): bool {
		$inicio = time();
		do {
			$fim = self::varrer_lote();
		} while ( ! $fim['concluida'] && time() - $inicio < 40 );
		if ( ! $fim['concluida'] ) {
			self::agendar();
		}
		return $fim['concluida'];
	}

	/**
	 * Agenda a continuação da varredura no WP-Cron (se ainda não estiver agendada).
	 *
	 * @return void
	 */
	public static function agendar(): void {
		if ( ! wp_next_scheduled( self::EVENTO ) ) {
			wp_schedule_single_event( time() + 5, self::EVENTO );
		}
	}

	/**
	 * Data da última varredura completa (timestamp) ou 0.
	 *
	 * @return int
	 */
	public static function varrida_em(): int {
		return (int) get_option( self::OPCAO_DATA, 0 );
	}
}
