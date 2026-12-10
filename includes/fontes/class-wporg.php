<?php
/**
 * Informações dos plugins no diretório wordpress.org.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

/**
 * Consulta o wordpress.org (uma vez por dia, pelo WP-Cron, ou pelo botão do painel)
 * e guarda a data da última atualização de cada plugin.
 *
 * Plugins com o cabeçalho "Update URI" apontando para fora do wordpress.org não são
 * consultados: o nome deles não sai do servidor.
 */
final class Wporg {

	const OPCAO = 'cedu_wpa_wporg';

	/**
	 * Informações guardadas, indexadas pelo slug.
	 *
	 * @return array{consultado_em:int,plugins:array}
	 */
	public static function dados(): array {
		$dados = get_option( self::OPCAO, array() );
		return array(
			'consultado_em' => (int) ( $dados['consultado_em'] ?? 0 ),
			'plugins'       => (array) ( $dados['plugins'] ?? array() ),
		);
	}

	/**
	 * Slug no wordpress.org a partir do arquivo do plugin ("pasta/arquivo.php").
	 *
	 * @param string $arquivo Arquivo do plugin.
	 * @return string
	 */
	public static function slug( string $arquivo ): string {
		return false !== strpos( $arquivo, '/' ) ? dirname( $arquivo ) : basename( $arquivo, '.php' );
	}

	/**
	 * Diz se o plugin declara outro servidor de atualização.
	 *
	 * @param array $cabecalho Cabeçalho do plugin (get_plugins()).
	 * @return bool
	 */
	public static function fora_do_wporg( array $cabecalho ): bool {
		$uri = (string) ( $cabecalho['UpdateURI'] ?? '' );
		if ( '' === $uri ) {
			return false;
		}
		$host = (string) wp_parse_url( $uri, PHP_URL_HOST );
		return ! in_array( $host, array( 'wordpress.org', 'w.org' ), true );
	}

	/**
	 * Consulta o wordpress.org para todos os plugins instalados.
	 *
	 * @return int Quantidade de plugins consultados.
	 */
	public static function atualizar(): int {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		$plugins     = array();
		$consultados = 0;

		foreach ( get_plugins() as $arquivo => $cabecalho ) {
			$slug = self::slug( $arquivo );
			if ( self::fora_do_wporg( $cabecalho ) ) {
				$plugins[ $slug ] = array( 'situacao' => 'fora' );
				continue;
			}

			$resposta = plugins_api(
				'plugin_information',
				array(
					'slug'   => $slug,
					'fields' => array(
						'last_updated'    => true,
						'tested'          => true,
						'requires'        => true,
						'requires_php'    => true,
						'active_installs' => false,
						'sections'        => false,
						'description'     => false,
						'screenshots'     => false,
						'tags'            => false,
						'banners'         => false,
						'icons'           => false,
						'ratings'         => false,
						'contributors'    => false,
						'versions'        => false,
						'reviews'         => false,
						'downloaded'      => false,
						'homepage'        => false,
						'donate_link'     => false,
						'compatibility'   => false,
					),
				)
			);
			++$consultados;

			if ( is_wp_error( $resposta ) ) {
				$dados_erro       = $resposta->get_error_data();
				$fechado          = is_object( $dados_erro ) && ! empty( $dados_erro->error ) && 'closed' === ( $dados_erro->error ?? '' );
				$plugins[ $slug ] = array( 'situacao' => $fechado ? 'fechado' : 'nao_encontrado' );
				continue;
			}

			$ultima = isset( $resposta->last_updated ) ? strtotime( (string) $resposta->last_updated ) : false;

			$plugins[ $slug ] = array(
				'situacao'   => 'publicado',
				'versao'     => (string) ( $resposta->version ?? '' ),
				'atualizado' => $ultima ? (int) $ultima : 0,
				'testado'    => (string) ( $resposta->tested ?? '' ),
				'requer_php' => (string) ( $resposta->requires_php ?? '' ),
			);
		}

		update_option(
			self::OPCAO,
			array(
				'consultado_em' => time(),
				'plugins'       => $plugins,
			),
			false
		);

		return $consultados;
	}
}
