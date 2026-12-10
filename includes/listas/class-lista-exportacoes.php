<?php
/**
 * Lista: registro de exportações.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Instalador;
use CeduWPA\Modulos\Registro;

/**
 * Quem exportou o quê, quando e com quais filtros.
 */
final class Lista_Exportacoes extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'exportacoes';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Registro de exportações', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Toda exportação feita no painel, por qualquer administrador. O registro é guardado por cinco anos; os arquivos não ficam no servidor.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'id'             => array(
				'rotulo' => __( 'Nº', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'criada_em'      => array(
				'rotulo' => __( 'Data', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'usuario'        => array(
				'rotulo'        => __( 'Administrador', 'cedu-wp-analytics' ),
				'tipo'          => 'texto',
				'privacidade'   => 'pessoal',
				'tela'          => true, // Nome do administrador que exportou: aparece na tela por prestação de contas.
				'pseudonimizar' => true,
			),
			'lista'          => array(
				'rotulo' => __( 'Lista', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'formato'        => array(
				'rotulo' => __( 'Formato', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'filtros'        => array(
				'rotulo' => __( 'Filtros', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'colunas'        => array(
				'rotulo'  => __( 'Colunas', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'linhas'         => array(
				'rotulo' => __( 'Linhas', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'anonimizada'    => array(
				'rotulo' => __( 'Anonimizada', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'dados_pessoais' => array(
				'rotulo' => __( 'Com dados pessoais', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'status'         => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'baixada_em'     => array(
				'rotulo'  => __( 'Baixada em', 'cedu-wp-analytics' ),
				'tipo'    => 'data',
				'visivel' => false,
			),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		$sim_nao = array(
			'1' => __( 'Sim', 'cedu-wp-analytics' ),
			'0' => __( 'Não', 'cedu-wp-analytics' ),
		);
		return array(
			'busca'          => array(
				'rotulo'  => __( 'Buscar', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'usuario', 'lista', 'filtros' ),
			),
			'de'             => array(
				'rotulo' => __( 'De', 'cedu-wp-analytics' ),
				'tipo'   => 'data_de',
				'coluna' => 'criada_em',
			),
			'ate'            => array(
				'rotulo' => __( 'Até', 'cedu-wp-analytics' ),
				'tipo'   => 'data_ate',
				'coluna' => 'criada_em',
			),
			'dados_pessoais' => array(
				'rotulo' => __( 'Com dados pessoais', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'id', 'desc' );
	}

	/**
	 * Rótulos das situações.
	 *
	 * @return array<string,string>
	 */
	private static function situacoes(): array {
		return array(
			'gerando'  => __( 'Incompleta', 'cedu-wp-analytics' ),
			'pronta'   => __( 'Gerada, não baixada', 'cedu-wp-analytics' ),
			'baixada'  => __( 'Baixada', 'cedu-wp-analytics' ),
			'expirada' => __( 'Expirada', 'cedu-wp-analytics' ),
		);
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		global $wpdb;
		$tabela = Instalador::tabela( 'exportacoes' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$registros = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $tabela, 5000 ) );

		$situacoes = self::situacoes();
		$nomes     = array();
		$saida     = array();

		foreach ( (array) $registros as $r ) {
			$uid = (int) $r->usuario_id;
			if ( ! isset( $nomes[ $uid ] ) ) {
				$usuario       = get_userdata( $uid );
				$nomes[ $uid ] = $usuario ? $usuario->display_name . ' (' . $usuario->user_login . ')' : '#' . $uid;
			}

			$lista      = Registro::lista( (string) $r->lista );
			$parametros = (array) json_decode( (string) $r->filtros, true );
			$filtros    = $lista ? $lista->descrever_filtros( (array) ( $parametros['filtros'] ?? array() ) ) : array();
			$texto      = array();
			foreach ( $filtros as $rotulo => $valor ) {
				$texto[] = $rotulo . ': ' . $valor;
			}

			$colunas = (array) json_decode( (string) $r->colunas, true );
			if ( $lista ) {
				$definicoes = $lista->colunas();
				$colunas    = array_map(
					static function ( $id ) use ( $definicoes ) {
						return $definicoes[ $id ]['rotulo'] ?? $id;
					},
					$colunas
				);
			}

			$saida[] = array(
				'id'             => (int) $r->id,
				'criada_em'      => (string) $r->criada_em,
				'usuario'        => $nomes[ $uid ],
				'lista'          => $lista ? $lista->titulo() : (string) $r->lista,
				'formato'        => strtoupper( (string) $r->formato ),
				'filtros'        => $texto ? implode( '; ', $texto ) : __( 'Nenhum', 'cedu-wp-analytics' ),
				'colunas'        => implode( ', ', $colunas ),
				'linhas'         => (int) $r->total,
				'anonimizada'    => (bool) $r->anonimizada,
				'dados_pessoais' => (bool) $r->dados_pessoais,
				'status'         => $situacoes[ $r->status ] ?? (string) $r->status,
				'baixada_em'     => (string) $r->baixada_em,
			);
		}

		return $saida;
	}
}
