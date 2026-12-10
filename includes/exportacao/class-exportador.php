<?php
/**
 * Exportação em lotes, com registro de cada exportação.
 *
 * Fluxo: iniciar() cria o registro e conta as linhas; processar_lote() é chamado
 * repetidamente pelo navegador (barra de progresso) e guarda cada lote numa tabela
 * de partes; baixar() monta o arquivo a partir das partes e o entrega pelo PHP.
 *
 * Nenhum arquivo é gravado no disco: o nginx de produção ignora .htaccess, e um
 * arquivo em uploads/ ficaria público para quem adivinhasse o nome.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Exportacao;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Instalador;
use CeduWPA\Listas\Lista;
use CeduWPA\Modulos\Registro;
use CeduWPA\Plugin;
use WP_Error;

/**
 * Exportador de listas.
 */
final class Exportador {

	const LOTE             = 500;
	const ACAO_BAIXAR      = 'cedu_wpa_baixar';
	const VALIDADE_PARTES  = 2 * HOUR_IN_SECONDS;
	const RETENCAO_LOG_ANO = 5;
	const FORMATOS         = array( 'xlsx', 'csv' );

	/**
	 * Cria uma exportação.
	 *
	 * @param Lista  $lista     Lista.
	 * @param array  $filtros   Filtros saneados.
	 * @param array  $ordem     array( coluna, direção ) saneados.
	 * @param array  $pedidas   Ids das colunas pedidas.
	 * @param string $formato   xlsx ou csv.
	 * @param bool   $anonimizar Exportação anonimizada.
	 * @return array|WP_Error
	 */
	public static function iniciar( Lista $lista, array $filtros, array $ordem, array $pedidas, string $formato, bool $anonimizar ) {
		global $wpdb;

		if ( ! in_array( $formato, self::FORMATOS, true ) ) {
			return new WP_Error( 'cedu_wpa_formato', __( 'Formato inválido.', 'cedu-wp-analytics' ), array( 'status' => 400 ) );
		}

		$colunas = self::colunas_exportadas( $lista, $pedidas, $anonimizar );
		if ( ! $colunas ) {
			return new WP_Error( 'cedu_wpa_colunas', __( 'Escolha pelo menos uma coluna que possa ser exportada.', 'cedu-wp-analytics' ), array( 'status' => 400 ) );
		}

		$pessoais = (bool) array_filter(
			$colunas,
			static function ( $c ) {
				return 'publico' !== ( $c['privacidade'] ?? 'publico' );
			}
		);

		$total = $lista->contar( $filtros );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- tabela própria do plugin.
		$wpdb->insert(
			Instalador::tabela( 'exportacoes' ),
			array(
				'usuario_id'     => get_current_user_id(),
				'lista'          => $lista->id(),
				'formato'        => $formato,
				'filtros'        => wp_json_encode(
					array(
						'filtros' => $filtros,
						'ordem'   => $ordem[0],
						'direcao' => $ordem[1],
					)
				),
				'colunas'        => wp_json_encode( array_keys( $colunas ) ),
				'anonimizada'    => $anonimizar ? 1 : 0,
				'dados_pessoais' => $pessoais ? 1 : 0,
				'status'         => 'gerando',
				'total'          => $total,
				'processadas'    => 0,
				'criada_em'      => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%s' )
		);

		if ( ! $wpdb->insert_id ) {
			return new WP_Error( 'cedu_wpa_bd', __( 'Não foi possível registrar a exportação.', 'cedu-wp-analytics' ), array( 'status' => 500 ) );
		}

		return array(
			'id'    => (int) $wpdb->insert_id,
			'total' => $total,
			'lote'  => self::LOTE,
		);
	}

	/**
	 * Processa o próximo lote de uma exportação do usuário atual.
	 *
	 * @param int $id Id da exportação.
	 * @return array|WP_Error
	 */
	public static function processar_lote( int $id ) {
		global $wpdb;

		$registro = self::registro_do_usuario( $id );
		if ( is_wp_error( $registro ) ) {
			return $registro;
		}

		if ( 'gerando' === $registro->status ) {
			$lista = Registro::lista( $registro->lista );
			if ( ! $lista ) {
				return new WP_Error( 'cedu_wpa_lista', __( 'Lista não encontrada.', 'cedu-wp-analytics' ), array( 'status' => 404 ) );
			}

			$parametros = json_decode( $registro->filtros, true );
			$ids        = json_decode( $registro->colunas, true );
			$colunas    = self::colunas_exportadas( $lista, (array) $ids, (bool) $registro->anonimizada );
			$offset     = (int) $registro->processadas;

			$resultado = $lista->consultar(
				(array) ( $parametros['filtros'] ?? array() ),
				(string) ( $parametros['ordem'] ?? '' ),
				(string) ( $parametros['direcao'] ?? 'asc' ),
				$offset,
				self::LOTE,
				true
			);

			$linhas = array();
			foreach ( $resultado['linhas'] as $linha ) {
				$saida = array();
				foreach ( $colunas as $cid => $coluna ) {
					$saida[] = self::valor( $coluna, $linha[ $cid ] ?? null, (bool) $registro->anonimizada );
				}
				$linhas[] = $saida;
			}

			$tabela_partes = Instalador::tabela( 'exportacao_partes' );
			if ( $linhas ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- tabela própria do plugin.
				$wpdb->insert(
					$tabela_partes,
					array(
						'exportacao_id' => $id,
						'ordem'         => intdiv( $offset, self::LOTE ),
						'linhas'        => wp_json_encode( $linhas ),
					),
					array( '%d', '%d', '%s' )
				);
			}

			$processadas = $offset + count( $linhas );
			$concluida   = ! $linhas || count( $linhas ) < self::LOTE || $processadas >= (int) $registro->total;

			$dados = array( 'processadas' => $processadas );
			if ( $concluida ) {
				$dados['status']       = 'pronta';
				$dados['concluida_em'] = current_time( 'mysql' );
				// O total final é o que de fato foi exportado.
				$dados['total'] = $processadas;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
			$wpdb->update( Instalador::tabela( 'exportacoes' ), $dados, array( 'id' => $id ) );

			$registro = self::registro_do_usuario( $id );
			if ( is_wp_error( $registro ) ) {
				return $registro;
			}
		}

		$pronta = in_array( $registro->status, array( 'pronta', 'baixada' ), true );

		return array(
			'id'          => $id,
			'status'      => $registro->status,
			'processadas' => (int) $registro->processadas,
			'total'       => (int) $registro->total,
			'concluida'   => $pronta,
			'url'         => $pronta ? self::url_download( $id ) : '',
		);
	}

	/**
	 * URL de download (admin-post com nonce).
	 *
	 * @param int $id Id da exportação.
	 * @return string
	 */
	public static function url_download( int $id ): string {
		return add_query_arg(
			array(
				'action'   => self::ACAO_BAIXAR,
				'id'       => $id,
				'_wpnonce' => wp_create_nonce( self::ACAO_BAIXAR . '_' . $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Entrega o arquivo (gancho admin_post_cedu_wpa_baixar).
	 *
	 * @return void
	 */
	public static function baixar(): void {
		global $wpdb;

		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( self::ACAO_BAIXAR . '_' . $id );

		if ( ! Plugin::pode() ) {
			wp_die( esc_html__( 'Você não tem permissão para baixar esta exportação.', 'cedu-wp-analytics' ), 403 );
		}

		$registro = self::registro_do_usuario( $id );
		if ( is_wp_error( $registro ) ) {
			wp_die( esc_html( $registro->get_error_message() ), 404 );
		}
		if ( ! in_array( $registro->status, array( 'pronta', 'baixada' ), true ) ) {
			wp_die( esc_html__( 'Esta exportação não está disponível. As exportações ficam disponíveis por duas horas; gere de novo.', 'cedu-wp-analytics' ), 410 );
		}

		$lista = Registro::lista( $registro->lista );
		if ( ! $lista ) {
			wp_die( esc_html__( 'Lista não encontrada.', 'cedu-wp-analytics' ), 404 );
		}

		$ids        = (array) json_decode( $registro->colunas, true );
		$colunas    = self::colunas_exportadas( $lista, $ids, (bool) $registro->anonimizada );
		$parametros = (array) json_decode( $registro->filtros, true );

		$tabela_partes = Instalador::tabela( 'exportacao_partes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$partes = $wpdb->get_col( $wpdb->prepare( 'SELECT linhas FROM %i WHERE exportacao_id = %d ORDER BY ordem ASC', $tabela_partes, $id ) );

		if ( ! $partes && (int) $registro->total > 0 ) {
			wp_die( esc_html__( 'Esta exportação não está mais disponível. As exportações ficam disponíveis por duas horas; gere de novo.', 'cedu-wp-analytics' ), 410 );
		}

		$linhas = array();
		foreach ( $partes as $parte ) {
			$lote = json_decode( $parte, true );
			if ( is_array( $lote ) ) {
				array_push( $linhas, ...$lote );
			}
		}

		$cabecalho = array_map(
			static function ( $c ) {
				return $c['rotulo'];
			},
			array_values( $colunas )
		);

		$metadados = self::metadados( $lista, $registro, $parametros, $colunas, count( $linhas ) );
		$nome      = sanitize_file_name( 'cedu-' . $lista->id() . '-' . wp_date( 'Ymd-His' ) . '.' . $registro->formato );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$wpdb->update(
			Instalador::tabela( 'exportacoes' ),
			array(
				'status'     => 'baixada',
				'baixada_em' => current_time( 'mysql' ),
			),
			array( 'id' => $id )
		);

		nocache_headers();
		header( 'X-Content-Type-Options: nosniff' );

		if ( 'csv' === $registro->formato ) {
			Escritor_Csv::enviar( $nome, $cabecalho, $linhas );
		} else {
			Escritor_Xlsx::enviar( $nome, $lista->titulo(), $cabecalho, $linhas, $metadados, array_values( $colunas ) );
		}
		exit;
	}

	/**
	 * Aba de metadados: o que foi exportado, com quais filtros, quando e por quem.
	 *
	 * @param Lista  $lista      Lista.
	 * @param object $registro   Registro da exportação.
	 * @param array  $parametros Filtros e ordem.
	 * @param array  $colunas    Colunas exportadas.
	 * @param int    $quantidade Linhas no arquivo.
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function metadados( Lista $lista, $registro, array $parametros, array $colunas, int $quantidade ): array {
		$usuario = get_userdata( (int) $registro->usuario_id );
		$filtros = $lista->descrever_filtros( (array) ( $parametros['filtros'] ?? array() ) );
		$ordem   = (string) ( $parametros['ordem'] ?? '' );

		$linhas = array(
			array( __( 'Relatório', 'cedu-wp-analytics' ), $lista->titulo() ),
			array( __( 'Site', 'cedu-wp-analytics' ), home_url( '/' ) ),
			array( __( 'Gerado em', 'cedu-wp-analytics' ), wp_date( 'd/m/Y H:i:s' ) ),
			array( __( 'Gerado por', 'cedu-wp-analytics' ), $usuario ? $usuario->display_name . ' (' . $usuario->user_login . ')' : '' ),
			array( __( 'Linhas', 'cedu-wp-analytics' ), (string) $quantidade ),
			array( __( 'Anonimizada', 'cedu-wp-analytics' ), $registro->anonimizada ? __( 'Sim', 'cedu-wp-analytics' ) : __( 'Não', 'cedu-wp-analytics' ) ),
			array( __( 'Inclui dados pessoais', 'cedu-wp-analytics' ), $registro->dados_pessoais ? __( 'Sim', 'cedu-wp-analytics' ) : __( 'Não', 'cedu-wp-analytics' ) ),
			array( __( 'Ordenação', 'cedu-wp-analytics' ), ( $lista->colunas()[ $ordem ]['rotulo'] ?? $ordem ) . ( 'desc' === ( $parametros['direcao'] ?? '' ) ? ' ↓' : ' ↑' ) ),
			array( __( 'Filtros', 'cedu-wp-analytics' ), $filtros ? '' : __( 'Nenhum', 'cedu-wp-analytics' ) ),
		);
		foreach ( $filtros as $rotulo => $valor ) {
			$linhas[] = array( '   ' . $rotulo, $valor );
		}
		$linhas[] = array( __( 'Colunas', 'cedu-wp-analytics' ), implode( ', ', wp_list_pluck( $colunas, 'rotulo' ) ) );
		$linhas[] = array( __( 'Exportação nº', 'cedu-wp-analytics' ), (string) $registro->id );
		$linhas[] = array( __( 'Gerado com', 'cedu-wp-analytics' ), 'CEdu WP Analytics ' . \CeduWPA\VERSAO );

		return $linhas;
	}

	/**
	 * Colunas efetivamente exportadas, na ordem da lista.
	 *
	 * Na exportação anonimizada, saem as colunas pessoais e sensíveis, exceto as
	 * marcadas para pseudonimizar (que viram um código estável).
	 *
	 * @param Lista $lista      Lista.
	 * @param array $pedidas    Ids pedidos.
	 * @param bool  $anonimizar Anonimizar.
	 * @return array<string,array>
	 */
	public static function colunas_exportadas( Lista $lista, array $pedidas, bool $anonimizar ): array {
		$pedidas = array_map( 'strval', $pedidas );
		$saida   = array();
		foreach ( $lista->colunas() as $id => $coluna ) {
			if ( ! in_array( (string) $id, $pedidas, true ) ) {
				continue;
			}
			$privada = 'publico' !== ( $coluna['privacidade'] ?? 'publico' );
			if ( $anonimizar && $privada && empty( $coluna['pseudonimizar'] ) ) {
				continue;
			}
			$saida[ $id ] = $coluna;
		}
		return $saida;
	}

	/**
	 * Valor de uma célula para exportação.
	 *
	 * @param array $coluna     Definição da coluna.
	 * @param mixed $valor      Valor bruto.
	 * @param bool  $anonimizar Anonimizar.
	 * @return mixed
	 */
	private static function valor( array $coluna, $valor, bool $anonimizar ) {
		if ( null === $valor || '' === $valor ) {
			return '';
		}
		if ( $anonimizar && ! empty( $coluna['pseudonimizar'] ) ) {
			return substr( hash_hmac( 'sha256', (string) $valor, wp_salt( 'auth' ) ), 0, 12 );
		}

		switch ( $coluna['tipo'] ?? 'texto' ) {
			case 'numero':
				return (int) $valor;
			case 'decimal':
				return round( (float) $valor, 2 );
			case 'bool':
				return $valor ? __( 'Sim', 'cedu-wp-analytics' ) : __( 'Não', 'cedu-wp-analytics' );
			case 'data':
				return (string) $valor;
			default:
				return is_scalar( $valor ) ? (string) $valor : wp_json_encode( $valor );
		}
	}

	/**
	 * Registro da exportação, só se pertencer ao usuário atual.
	 *
	 * @param int $id Id.
	 * @return object|WP_Error
	 */
	private static function registro_do_usuario( int $id ) {
		global $wpdb;
		$tabela = Instalador::tabela( 'exportacoes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$registro = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND usuario_id = %d', $tabela, $id, get_current_user_id() ) );
		if ( ! $registro ) {
			return new WP_Error( 'cedu_wpa_exportacao', __( 'Exportação não encontrada.', 'cedu-wp-analytics' ), array( 'status' => 404 ) );
		}
		return $registro;
	}

	/**
	 * Limpeza periódica: apaga partes vencidas e registros com mais de 5 anos.
	 *
	 * @return void
	 */
	public static function limpar(): void {
		global $wpdb;

		$exportacoes = Instalador::tabela( 'exportacoes' );
		$partes      = Instalador::tabela( 'exportacao_partes' );
		$limite      = wp_date( 'Y-m-d H:i:s', time() - self::VALIDADE_PARTES );
		$retencao    = wp_date( 'Y-m-d H:i:s', strtotime( '-' . self::RETENCAO_LOG_ANO . ' years' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabelas próprias do plugin.
		$wpdb->query( $wpdb->prepare( 'DELETE p FROM %i p JOIN %i e ON e.id = p.exportacao_id WHERE e.criada_em < %s', $partes, $exportacoes, $limite ) );
		$wpdb->query( $wpdb->prepare( 'DELETE p FROM %i p LEFT JOIN %i e ON e.id = p.exportacao_id WHERE e.id IS NULL', $partes, $exportacoes ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET status = 'expirada' WHERE status IN ('gerando','pronta') AND criada_em < %s", $exportacoes, $limite ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE criada_em < %s', $exportacoes, $retencao ) );
		// phpcs:enable
	}
}
