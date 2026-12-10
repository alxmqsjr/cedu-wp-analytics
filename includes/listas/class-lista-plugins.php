<?php
/**
 * Lista: plugins instalados.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Listas;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Formato;
use CeduWPA\Fontes\Wporg;

/**
 * Plugins comuns, obrigatórios (mu-plugins) e drop-ins, com atualizações e situação no wordpress.org.
 */
final class Lista_Plugins extends Lista {

	/**
	 * Dias sem atualização no wordpress.org a partir dos quais o plugin é considerado parado.
	 */
	const DIAS_PARADO = 730;

	/** {@inheritDoc} */
	public function id(): string {
		return 'plugins';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Plugins', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( '"Parado" é um plugin sem atualização no wordpress.org há mais de dois anos. Plugins que declaram outro servidor de atualização (Update URI) não são consultados.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		return array(
			'nome'        => array(
				'rotulo' => __( 'Plugin', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'tipo'        => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'situacao'    => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'versao'      => array(
				'rotulo' => __( 'Versão', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'nova_versao' => array(
				'rotulo' => __( 'Atualização disponível', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'wporg'       => array(
				'rotulo' => __( 'No wordpress.org', 'cedu-wp-analytics' ),
				'tipo'   => 'texto',
			),
			'atualizado'  => array(
				'rotulo' => __( 'Última versão publicada em', 'cedu-wp-analytics' ),
				'tipo'   => 'data',
			),
			'dias'        => array(
				'rotulo' => __( 'Dias sem atualização', 'cedu-wp-analytics' ),
				'tipo'   => 'numero',
			),
			'parado'      => array(
				'rotulo' => __( 'Parado', 'cedu-wp-analytics' ),
				'tipo'   => 'bool',
			),
			'testado'     => array(
				'rotulo'  => __( 'Testado até o WordPress', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'auto'        => array(
				'rotulo'  => __( 'Atualização automática', 'cedu-wp-analytics' ),
				'tipo'    => 'bool',
				'visivel' => false,
			),
			'autor'       => array(
				'rotulo'  => __( 'Autor', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
				'visivel' => false,
			),
			'arquivo'     => array(
				'rotulo'  => __( 'Arquivo', 'cedu-wp-analytics' ),
				'tipo'    => 'texto',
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
			'busca'    => array(
				'rotulo'  => __( 'Buscar', 'cedu-wp-analytics' ),
				'tipo'    => 'busca',
				'colunas' => array( 'nome', 'autor', 'arquivo' ),
			),
			'situacao' => array(
				'rotulo' => __( 'Situação', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					__( 'Ativo', 'cedu-wp-analytics' )   => __( 'Ativo', 'cedu-wp-analytics' ),
					__( 'Inativo', 'cedu-wp-analytics' ) => __( 'Inativo', 'cedu-wp-analytics' ),
				),
			),
			'tipo'     => array(
				'rotulo' => __( 'Tipo', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => array(
					__( 'Comum', 'cedu-wp-analytics' )   => __( 'Comum', 'cedu-wp-analytics' ),
					__( 'Obrigatório (mu-plugin)', 'cedu-wp-analytics' ) => __( 'Obrigatório (mu-plugin)', 'cedu-wp-analytics' ),
					__( 'Drop-in', 'cedu-wp-analytics' ) => __( 'Drop-in', 'cedu-wp-analytics' ),
				),
			),
			'pendente' => array(
				'rotulo' => __( 'Com atualização pendente', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'coluna' => 'pendente',
				'opcoes' => $sim_nao,
			),
			'parado'   => array(
				'rotulo' => __( 'Parado', 'cedu-wp-analytics' ),
				'tipo'   => 'select',
				'opcoes' => $sim_nao,
			),
		);
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'nome', 'asc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$atualizacoes = get_site_transient( 'update_plugins' );
		$respostas    = is_object( $atualizacoes ) && isset( $atualizacoes->response ) ? (array) $atualizacoes->response : array();
		$automaticas  = (array) get_site_option( 'auto_update_plugins', array() );
		$wporg        = Wporg::dados()['plugins'];
		$agora        = time();
		$saida        = array();

		$grupos = array(
			__( 'Comum', 'cedu-wp-analytics' )   => get_plugins(),
			__( 'Obrigatório (mu-plugin)', 'cedu-wp-analytics' ) => get_mu_plugins(),
			__( 'Drop-in', 'cedu-wp-analytics' ) => get_dropins(),
		);

		foreach ( $grupos as $tipo => $plugins ) {
			$comum = __( 'Comum', 'cedu-wp-analytics' ) === $tipo;
			foreach ( $plugins as $arquivo => $cabecalho ) {
				$ativo = ! $comum || is_plugin_active( $arquivo );
				$nova  = $comum && isset( $respostas[ $arquivo ]->new_version ) ? (string) $respostas[ $arquivo ]->new_version : '';
				$info  = $comum ? ( $wporg[ Wporg::slug( $arquivo ) ] ?? null ) : null;

				$situacao_wporg = '';
				$atualizado     = '';
				$dias           = null;
				if ( $comum ) {
					if ( ! $info ) {
						$situacao_wporg = __( 'Não consultado', 'cedu-wp-analytics' );
					} elseif ( 'fora' === $info['situacao'] ) {
						$situacao_wporg = __( 'Fora do wordpress.org (Update URI)', 'cedu-wp-analytics' );
					} elseif ( 'publicado' === $info['situacao'] ) {
						$situacao_wporg = __( 'Publicado', 'cedu-wp-analytics' );
						if ( ! empty( $info['atualizado'] ) ) {
							$atualizado = Formato::data( (int) $info['atualizado'] );
							$dias       = (int) floor( ( $agora - (int) $info['atualizado'] ) / DAY_IN_SECONDS );
						}
					} else {
						$situacao_wporg = __( 'Não encontrado ou fechado', 'cedu-wp-analytics' );
					}
				}

				$saida[] = array(
					'nome'        => wp_strip_all_tags( (string) ( $cabecalho['Name'] ?? $arquivo ) ),
					'tipo'        => $tipo,
					'situacao'    => $ativo ? __( 'Ativo', 'cedu-wp-analytics' ) : __( 'Inativo', 'cedu-wp-analytics' ),
					'versao'      => (string) ( $cabecalho['Version'] ?? '' ),
					'nova_versao' => $nova,
					'pendente'    => '' !== $nova,
					'wporg'       => $situacao_wporg,
					'atualizado'  => $atualizado,
					'dias'        => $dias,
					'parado'      => null !== $dias && $dias > self::DIAS_PARADO,
					'testado'     => (string) ( $info['testado'] ?? '' ),
					'auto'        => $comum && in_array( $arquivo, $automaticas, true ),
					'autor'       => wp_strip_all_tags( (string) ( $cabecalho['Author'] ?? '' ) ),
					'arquivo'     => (string) $arquivo,
				);
			}
		}

		return $saida;
	}

	/**
	 * Resumo para os indicadores: total, ativos, pendentes e parados.
	 *
	 * @return array{total:int,ativos:int,pendentes:int,parados:int}
	 */
	public function resumo(): array {
		$linhas = array_filter(
			$this->linhas(),
			static function ( $l ) {
				return __( 'Comum', 'cedu-wp-analytics' ) === $l['tipo'];
			}
		);
		return array(
			'total'     => count( $linhas ),
			'ativos'    => count( wp_list_filter( $linhas, array( 'situacao' => __( 'Ativo', 'cedu-wp-analytics' ) ) ) ),
			'pendentes' => count( wp_list_filter( $linhas, array( 'pendente' => true ) ) ),
			'parados'   => count( wp_list_filter( $linhas, array( 'parado' => true ) ) ),
		);
	}
}
