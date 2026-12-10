<?php
/**
 * Relatórios salvos: uma lista com filtros, ordem e colunas, para abrir ou exportar de novo.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Exportacao\Exportador;
use CeduWPA\Modulos\Registro;
use WP_Error;

/**
 * Os relatórios são compartilhados entre os administradores; cada um guarda quem o criou.
 * Guardam só a definição (nunca as linhas): os dados são lidos de novo a cada abertura.
 */
final class Relatorios {

	const ACAO_EXCLUIR = 'cedu_wpa_excluir_relatorio';
	const LIMITE_NOME  = 120;

	/**
	 * Nome da tabela.
	 *
	 * @return string
	 */
	public static function tabela(): string {
		return Instalador::tabela( 'relatorios' );
	}

	/**
	 * SQL de criação (dbDelta).
	 *
	 * @param string $charset Charset e collation.
	 * @return string
	 */
	public static function esquema( string $charset ): string {
		$t = self::tabela();
		return "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			nome varchar(191) NOT NULL DEFAULT '',
			lista varchar(64) NOT NULL DEFAULT '',
			filtros longtext NOT NULL,
			ordem varchar(64) NOT NULL DEFAULT '',
			direcao varchar(4) NOT NULL DEFAULT 'asc',
			colunas longtext NOT NULL,
			formato varchar(8) NOT NULL DEFAULT 'xlsx',
			anonimizar tinyint(1) NOT NULL DEFAULT 0,
			criado_por bigint(20) unsigned NOT NULL DEFAULT 0,
			criado_em datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY lista (lista)
		) {$charset};";
	}

	/**
	 * Ganchos (exclusão por formulário).
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_action( 'admin_post_' . self::ACAO_EXCLUIR, array( self::class, 'excluir_por_formulario' ) );
	}

	/**
	 * Salva um relatório novo, validando tudo contra a definição da lista.
	 *
	 * @param array $dados nome, lista, filtros (array), ordem, direcao, colunas, formato, anonimizar.
	 * @return int|WP_Error Id.
	 */
	public static function salvar( array $dados ) {
		global $wpdb;

		$lista = Registro::lista( sanitize_key( (string) ( $dados['lista'] ?? '' ) ) );
		if ( ! $lista ) {
			return new WP_Error( 'cedu_wpa_relatorio', __( 'Lista não encontrada.', 'cedu-wp-analytics' ), array( 'status' => 404 ) );
		}
		$nome = mb_substr( trim( sanitize_text_field( (string) ( $dados['nome'] ?? '' ) ) ), 0, self::LIMITE_NOME );
		if ( '' === $nome ) {
			return new WP_Error( 'cedu_wpa_relatorio', __( 'Dê um nome ao relatório.', 'cedu-wp-analytics' ), array( 'status' => 400 ) );
		}
		$colunas = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $dados['colunas'] ?? array() ) ), array_keys( $lista->colunas() ) ) );
		if ( ! $colunas ) {
			return new WP_Error( 'cedu_wpa_relatorio', __( 'Escolha pelo menos uma coluna.', 'cedu-wp-analytics' ), array( 'status' => 400 ) );
		}
		$ordem   = $lista->sanear_ordem( (string) ( $dados['ordem'] ?? '' ), (string) ( $dados['direcao'] ?? 'asc' ) );
		$formato = in_array( $dados['formato'] ?? '', Exportador::FORMATOS, true ) ? $dados['formato'] : 'xlsx';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- tabela própria.
		$ok = $wpdb->insert(
			self::tabela(),
			array(
				'nome'       => $nome,
				'lista'      => $lista->id(),
				'filtros'    => (string) wp_json_encode( $lista->sanear_filtros( (array) ( $dados['filtros'] ?? array() ) ) ),
				'ordem'      => $ordem[0],
				'direcao'    => $ordem[1],
				'colunas'    => (string) wp_json_encode( $colunas ),
				'formato'    => $formato,
				'anonimizar' => empty( $dados['anonimizar'] ) ? 0 : 1,
				'criado_por' => get_current_user_id(),
				'criado_em'  => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'cedu_wpa_relatorio', __( 'Não foi possível salvar o relatório.', 'cedu-wp-analytics' ), array( 'status' => 500 ) );
	}

	/**
	 * Normaliza uma linha do banco.
	 *
	 * @param array $l Linha.
	 * @return array
	 */
	private static function linha( array $l ): array {
		$l['id']         = (int) $l['id'];
		$l['filtros']    = (array) json_decode( (string) $l['filtros'], true );
		$l['colunas']    = (array) json_decode( (string) $l['colunas'], true );
		$l['anonimizar'] = (bool) $l['anonimizar'];
		$l['criado_por'] = (int) $l['criado_por'];
		return $l;
	}

	/**
	 * Um relatório.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public static function obter( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$l = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::tabela(), $id ), ARRAY_A );
		return is_array( $l ) ? self::linha( $l ) : null;
	}

	/**
	 * Todos os relatórios, do mais novo para o mais antigo.
	 *
	 * @return array[]
	 */
	public static function todos(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC', self::tabela() ), ARRAY_A );
		return array_map( array( self::class, 'linha' ), $linhas );
	}

	/**
	 * Exclui um relatório.
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public static function excluir( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		return (bool) $wpdb->delete( self::tabela(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Endereço da tela onde a lista do relatório aparece, já com o relatório aplicado.
	 *
	 * @param array $relatorio Relatório.
	 * @param bool  $exportar  Abrir já o diálogo de exportação.
	 * @return string Vazio se a lista não existe mais.
	 */
	public static function url( array $relatorio, bool $exportar = false ): string {
		foreach ( Registro::modulos() as $modulo ) {
			if ( isset( $modulo->listas()[ $relatorio['lista'] ] ) ) {
				$args = array( 'cwpa_relatorio' => $relatorio['id'] );
				if ( $exportar ) {
					$args['cwpa_exportar'] = 1;
				}
				return add_query_arg( $args, $modulo->url() ) . '#lista-' . $relatorio['lista'];
			}
		}
		return '';
	}

	/**
	 * Relatório pedido na URL da tela atual, para o JavaScript aplicar.
	 *
	 * @return array|null
	 */
	public static function da_url(): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- só leitura, numa tela que já exige manage_options.
		$id = isset( $_GET['cwpa_relatorio'] ) ? absint( $_GET['cwpa_relatorio'] ) : 0;
		if ( ! $id ) {
			return null;
		}
		$r = self::obter( $id );
		if ( ! $r ) {
			return null;
		}
		$lista = Registro::lista( $r['lista'] );
		if ( ! $lista ) {
			return null;
		}
		$saida = array(
			'id'         => $r['id'],
			'nome'       => $r['nome'],
			'lista'      => $r['lista'],
			'filtros'    => $lista->sanear_filtros( $r['filtros'] ),
			'ordem'      => $r['ordem'],
			'direcao'    => $r['direcao'],
			'colunas'    => $r['colunas'],
			'formato'    => $r['formato'],
			'anonimizar' => $r['anonimizar'],
			'exportar'   => ! empty( $_GET['cwpa_exportar'] ),
		);
		// phpcs:enable
		return $saida;
	}

	/**
	 * Exclusão pelo botão da tela Relatórios (admin-post, com nonce).
	 *
	 * @return void
	 */
	public static function excluir_por_formulario(): void {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! Plugin::pode() || ! check_admin_referer( self::ACAO_EXCLUIR . '_' . $id ) ) {
			wp_die( esc_html__( 'Sem permissão.', 'cedu-wp-analytics' ), 403 );
		}
		self::excluir( $id );
		wp_safe_redirect( add_query_arg( 'cwpa_excluido', 1, admin_url( 'admin.php?page=cedu-wpa-relatorios' ) ) );
		exit;
	}

	/**
	 * Relatórios criados por um usuário (exportador de dados pessoais do WordPress).
	 *
	 * @param int $usuario Id.
	 * @return array[]
	 */
	public static function de_usuario( int $usuario ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, nome, lista, criado_em FROM %i WHERE criado_por = %d', self::tabela(), $usuario ), ARRAY_A );
	}
}
