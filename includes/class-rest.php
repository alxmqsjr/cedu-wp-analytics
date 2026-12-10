<?php
/**
 * Rotas REST do painel (namespace cedu-wpa/v1).
 *
 * Todas exigem manage_options. O JavaScript manda o nonce wp_rest na querystring
 * (_wpnonce), o que também evita que algum cache de página guarde a resposta.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Indice;
use CeduWPA\Exportacao\Exportador;
use CeduWPA\Fontes\Integridade;
use CeduWPA\Fontes\Midia;
use CeduWPA\Fontes\Wporg;
use CeduWPA\Google\Coleta;
use CeduWPA\Modulos\Registro;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controlador REST.
 */
final class Rest {

	const ESPACO = 'cedu-wpa/v1';

	/**
	 * Registra as rotas.
	 *
	 * @return void
	 */
	public static function registrar_rotas(): void {
		$permissao = array( Plugin::class, 'pode' );

		register_rest_route(
			self::ESPACO,
			'/listas/(?P<lista>[a-z0-9_-]+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'listar' ),
				'permission_callback' => $permissao,
				'args'                => array(
					'filtros'    => array(
						'type'    => 'string',
						'default' => '{}',
					),
					'ordem'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'direcao'    => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'pagina'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'por_pagina' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
						'default' => 25,
					),
				),
			)
		);

		register_rest_route(
			self::ESPACO,
			'/exportacoes',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'iniciar_exportacao' ),
				'permission_callback' => $permissao,
				'args'                => array(
					'lista'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'formato'    => array(
						'type'     => 'string',
						'enum'     => Exportador::FORMATOS,
						'required' => true,
					),
					'filtros'    => array(
						'type'    => 'string',
						'default' => '{}',
					),
					'ordem'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'direcao'    => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'colunas'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'required' => true,
					),
					'anonimizar' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::ESPACO,
			'/exportacoes/(?P<id>\d+)/lote',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'processar_lote' ),
				'permission_callback' => $permissao,
			)
		);

		register_rest_route(
			self::ESPACO,
			'/relatorios',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'salvar_relatorio' ),
				'permission_callback' => $permissao,
				'args'                => array(
					'nome'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'lista'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'filtros'    => array(
						'type'    => 'string',
						'default' => '{}',
					),
					'ordem'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'direcao'    => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'colunas'    => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'string' ),
						'required' => true,
					),
					'formato'    => array(
						'type'    => 'string',
						'enum'    => Exportador::FORMATOS,
						'default' => 'xlsx',
					),
					'anonimizar' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::ESPACO,
			'/downloads/encurtar-ips',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'encurtar_ips' ),
				'permission_callback' => $permissao,
			)
		);

		register_rest_route(
			self::ESPACO,
			'/wporg',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'atualizar_wporg' ),
				'permission_callback' => $permissao,
			)
		);

		register_rest_route(
			self::ESPACO,
			'/campanhas/reindexar',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'reindexar_campanhas' ),
				'permission_callback' => $permissao,
			)
		);

		register_rest_route(
			self::ESPACO,
			'/midia/varrer',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'varrer_midia' ),
				'permission_callback' => $permissao,
			)
		);

		register_rest_route(
			self::ESPACO,
			'/seguranca/arquivos',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'verificar_arquivos' ),
				'permission_callback' => $permissao,
			)
		);

		foreach ( array(
			'testar'  => 'testar_google',
			'coletar' => 'coletar_google',
		) as $acao => $metodo ) {
			register_rest_route(
				self::ESPACO,
				'/google/' . $acao,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $metodo ),
					'permission_callback' => $permissao,
				)
			);
		}
	}

	/**
	 * POST /campanhas/reindexar: refaz o índice de campanhas.
	 *
	 * @return WP_REST_Response
	 */
	public static function reindexar_campanhas(): WP_REST_Response {
		return new WP_REST_Response( array( 'linhas' => Indice::reconstruir() ) );
	}

	/**
	 * POST /midia/varrer: refaz o índice da biblioteca de mídia.
	 *
	 * @return WP_REST_Response
	 */
	public static function varrer_midia(): WP_REST_Response {
		return new WP_REST_Response( array( 'concluida' => Midia::varrer_tudo() ) );
	}

	/**
	 * POST /seguranca/arquivos: refaz a verificação de arquivos.
	 *
	 * @return WP_REST_Response
	 */
	public static function verificar_arquivos(): WP_REST_Response {
		$r = Integridade::verificar();
		return new WP_REST_Response( array( 'achados' => count( $r['achados'] ) ) );
	}

	/**
	 * POST /google/testar: testa a conexão com o GA4 e o Search Console.
	 *
	 * @return WP_REST_Response
	 */
	public static function testar_google(): WP_REST_Response {
		return new WP_REST_Response( array( 'resultado' => Coleta::testar() ) );
	}

	/**
	 * POST /google/coletar: coleta os últimos dias e continua a carga histórica.
	 *
	 * @return WP_REST_Response
	 */
	public static function coletar_google(): WP_REST_Response {
		if ( ! Coleta::diaria() ) {
			Coleta::carga();
		}
		return new WP_REST_Response( array( 'erros' => Coleta::estado()['erros'] ) );
	}

	/**
	 * GET /listas/{lista}: uma página da lista com filtros e ordenação.
	 *
	 * @param WP_REST_Request $requisicao Requisição.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function listar( WP_REST_Request $requisicao ) {
		$lista = Registro::lista( (string) $requisicao['lista'] );
		if ( ! $lista ) {
			return new WP_Error( 'cedu_wpa_lista', __( 'Lista não encontrada.', 'cedu-wp-analytics' ), array( 'status' => 404 ) );
		}

		$filtros                 = $lista->sanear_filtros( json_decode( (string) $requisicao['filtros'], true ) );
		list( $ordem, $direcao ) = $lista->sanear_ordem( (string) $requisicao['ordem'], (string) $requisicao['direcao'] );
		$por_pagina              = (int) $requisicao['por_pagina'];
		$pagina                  = (int) $requisicao['pagina'];

		$resultado = $lista->consultar( $filtros, $ordem, $direcao, ( $pagina - 1 ) * $por_pagina, $por_pagina );

		// A tela (só administradores) recebe nomes e e-mails; CPF, gênero, raça/cor, IP e navegador só saem pela exportação, com registro.
		$publicas = array_filter(
			$lista->colunas(),
			static function ( $coluna ) {
				return 'sensivel' !== ( $coluna['privacidade'] ?? 'publico' ) || ! empty( $coluna['tela'] );
			}
		);
		$linhas   = array_map(
			static function ( $linha ) use ( $publicas ) {
				return array_intersect_key( (array) $linha, $publicas );
			},
			array_values( $resultado['linhas'] )
		);

		return new WP_REST_Response(
			array(
				'total'   => $resultado['total'],
				'pagina'  => $pagina,
				'linhas'  => $linhas,
				'ordem'   => $ordem,
				'direcao' => $direcao,
			)
		);
	}

	/**
	 * POST /exportacoes: cria uma exportação.
	 *
	 * @param WP_REST_Request $requisicao Requisição.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function iniciar_exportacao( WP_REST_Request $requisicao ) {
		$lista = Registro::lista( (string) $requisicao['lista'] );
		if ( ! $lista ) {
			return new WP_Error( 'cedu_wpa_lista', __( 'Lista não encontrada.', 'cedu-wp-analytics' ), array( 'status' => 404 ) );
		}

		$filtros = $lista->sanear_filtros( json_decode( (string) $requisicao['filtros'], true ) );
		$ordem   = $lista->sanear_ordem( (string) $requisicao['ordem'], (string) $requisicao['direcao'] );
		$colunas = array_map( 'sanitize_key', (array) $requisicao['colunas'] );

		$resultado = Exportador::iniciar( $lista, $filtros, $ordem, $colunas, (string) $requisicao['formato'], (bool) $requisicao['anonimizar'] );

		return is_wp_error( $resultado ) ? $resultado : new WP_REST_Response( $resultado, 201 );
	}

	/**
	 * POST /exportacoes/{id}/lote: processa o próximo lote.
	 *
	 * @param WP_REST_Request $requisicao Requisição.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function processar_lote( WP_REST_Request $requisicao ) {
		$resultado = Exportador::processar_lote( (int) $requisicao['id'] );
		return is_wp_error( $resultado ) ? $resultado : new WP_REST_Response( $resultado );
	}

	/**
	 * POST /relatorios: salva um relatório.
	 *
	 * @param WP_REST_Request $requisicao Requisição.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function salvar_relatorio( WP_REST_Request $requisicao ) {
		$id = Relatorios::salvar(
			array(
				'nome'       => (string) $requisicao['nome'],
				'lista'      => (string) $requisicao['lista'],
				'filtros'    => json_decode( (string) $requisicao['filtros'], true ),
				'ordem'      => (string) $requisicao['ordem'],
				'direcao'    => (string) $requisicao['direcao'],
				'colunas'    => (array) $requisicao['colunas'],
				'formato'    => (string) $requisicao['formato'],
				'anonimizar' => (bool) $requisicao['anonimizar'],
			)
		);
		return is_wp_error( $id ) ? $id : new WP_REST_Response( array( 'id' => $id ), 201 );
	}

	/**
	 * POST /downloads/encurtar-ips: encurta o IP dos downloads com mais de 12 meses.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function encurtar_ips() {
		if ( ! Fontes\Downloads::disponivel() ) {
			return new WP_Error( 'cedu_wpa_downloads', __( 'O Download Monitor não está disponível.', 'cedu-wp-analytics' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( Fontes\Downloads::encurtar_ips_antigos() );
	}

	/**
	 * POST /wporg: consulta de novo o wordpress.org para os plugins instalados.
	 *
	 * @return WP_REST_Response
	 */
	public static function atualizar_wporg(): WP_REST_Response {
		return new WP_REST_Response( array( 'consultados' => Wporg::atualizar() ) );
	}
}
