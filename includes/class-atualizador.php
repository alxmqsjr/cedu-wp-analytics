<?php
/**
 * Atualização pelo painel do WordPress a partir das tags do repositório no GitHub.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * O cabeçalho "Update URI" aponta para o GitHub, então o WordPress não confunde o plugin com
 * outro de mesmo nome no wordpress.org e pergunta a este filtro se há versão nova.
 *
 * A versão nova é a maior tag vX.Y.Z do repositório. O pacote é o zip que o GitHub gera da tag
 * (github.com/…/archive/refs/tags/vX.Y.Z.zip); a pasta de dentro dele é renomeada para a pasta
 * em que o plugin está instalado, para o WordPress não perder o plugin ativo. As notas da janela
 * "Ver detalhes" vêm do Changelog do readme.txt da tag. A consulta fica guardada por 1 hora, não
 * envia dados do site e o resultado aparece na linha do plugin na tela Plugins.
 */
final class Atualizador {

	const REPOSITORIO = 'alxmqsjr/cedu-wp-analytics';
	const SLUG        = 'cedu-wp-analytics';
	const TRANSIENTE  = 'cedu_wpa_atualizacao';
	const NOTAS       = 'cedu_wpa_atualizacao_notas';

	/**
	 * Motivo da última consulta ao GitHub que falhou.
	 *
	 * @var string
	 */
	private static $erro = '';

	/**
	 * Liga os filtros de atualização.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'verificar' ), 10, 3 );
		add_filter( 'plugins_api', array( self::class, 'detalhes' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( self::class, 'renomear_pasta' ), 10, 4 );
		// "Verificar novamente" em Painel › Atualizações também refaz a consulta ao GitHub. Prioridade 1:
		// o WordPress consulta os plugins neste mesmo gancho, na prioridade 10, e precisa achar o cache já limpo.
		add_action( 'load-update-core.php', array( self::class, 'forcar' ), 1 );
		add_filter( 'plugin_row_meta', array( self::class, 'situacao' ), 10, 2 );
	}

	/**
	 * Responde ao WordPress se há versão nova deste plugin.
	 *
	 * @param array|false $atualizacao Resposta de outro filtro, ou false.
	 * @param array       $dados       Cabeçalho do plugin.
	 * @param string      $arquivo     Arquivo do plugin, relativo à pasta de plugins.
	 * @return array|false
	 */
	public static function verificar( $atualizacao, $dados, $arquivo ) {
		unset( $dados );
		if ( plugin_basename( ARQUIVO ) !== $arquivo ) {
			return $atualizacao;
		}
		$versao = self::ultima();
		if ( ! $versao ) {
			return $atualizacao;
		}
		// O WordPress compara a versão: se não for maior que a instalada, nada é oferecido.
		return array(
			'id'           => 'github.com/' . self::REPOSITORIO,
			'slug'         => self::SLUG,
			'plugin'       => $arquivo,
			'version'      => $versao['versao'],
			'url'          => $versao['pagina'],
			'package'      => $versao['pacote'],
			'requires'     => '6.6',
			'requires_php' => '8.1',
		);
	}

	/**
	 * Janela "Ver detalhes" da atualização.
	 *
	 * @param false|object|array $resultado Resultado de outro filtro.
	 * @param string             $acao      Ação pedida.
	 * @param object             $args      Argumentos (slug).
	 * @return false|object|array
	 */
	public static function detalhes( $resultado, $acao, $args ) {
		if ( 'plugin_information' !== $acao || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $resultado;
		}
		$versao = self::ultima();
		if ( ! $versao ) {
			return $resultado;
		}
		return (object) array(
			'name'          => 'CEdu WP Analytics',
			'slug'          => self::SLUG,
			'version'       => $versao['versao'],
			'author'        => '<a href="https://github.com/alxmqsjr">Alexandre Marques</a>',
			'homepage'      => 'https://github.com/' . self::REPOSITORIO,
			'requires'      => '6.6',
			'requires_php'  => '8.1',
			'download_link' => $versao['pacote'],
			'sections'      => array(
				'changelog' => self::notas( $versao['tag'] ),
			),
		);
	}

	/**
	 * Na atualização deste plugin, dá à pasta do zip ("cedu-wp-analytics-1.2.0") o nome da pasta instalada.
	 *
	 * @param string|WP_Error $origem       Pasta extraída.
	 * @param string          $origem_bruta Pasta onde o zip foi extraído.
	 * @param object          $atualizador  Instância do atualizador.
	 * @param array           $extra        Dados da atualização (plugin).
	 * @return string|WP_Error
	 */
	public static function renomear_pasta( $origem, $origem_bruta, $atualizador, $extra ) {
		unset( $atualizador );
		if ( is_wp_error( $origem ) || plugin_basename( ARQUIVO ) !== ( $extra['plugin'] ?? '' ) ) {
			return $origem;
		}
		global $wp_filesystem;
		if ( ! $wp_filesystem || ! $wp_filesystem->exists( trailingslashit( $origem ) . basename( ARQUIVO ) ) ) {
			return new WP_Error( 'cedu_wpa_pacote', __( 'O pacote baixado não contém o CEdu WP Analytics.', 'cedu-wp-analytics' ) );
		}
		$destino = trailingslashit( $origem_bruta ) . dirname( plugin_basename( ARQUIVO ) ) . '/';
		if ( trailingslashit( $origem ) === $destino ) {
			return $origem;
		}
		if ( ! $wp_filesystem->move( $origem, $destino, true ) ) {
			return new WP_Error( 'cedu_wpa_pacote', __( 'Não foi possível preparar a pasta da atualização.', 'cedu-wp-analytics' ) );
		}
		return $destino;
	}

	/**
	 * Esquece a consulta guardada quando um administrador pede "Verificar novamente".
	 *
	 * @return void
	 */
	public static function forcar(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só apaga o cache; o próprio WordPress trata o pedido.
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) {
			delete_site_transient( self::TRANSIENTE );
			// Sem isto o WordPress ignora um segundo clique dado menos de 1 minuto depois do primeiro.
			delete_site_transient( 'update_plugins' );
		}
	}

	/**
	 * Na tela Plugins, mostra quando o GitHub foi consultado e o resultado, com um link para consultar de novo.
	 *
	 * @param array  $links   Links da linha do plugin.
	 * @param string $arquivo Arquivo do plugin.
	 * @return array
	 */
	public static function situacao( $links, $arquivo ) {
		if ( plugin_basename( ARQUIVO ) !== $arquivo || ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}
		$guardada = get_site_transient( self::TRANSIENTE );
		if ( is_array( $guardada ) && ! empty( $guardada['quando'] ) ) {
			$quando = wp_date( 'd/m/Y H:i', (int) $guardada['quando'] );
			if ( ! empty( $guardada['versao']['versao'] ) ) {
				/* translators: 1: versão, 2: data e hora. */
				$texto = sprintf( __( 'Última versão no GitHub: %1$s (consultado em %2$s)', 'cedu-wp-analytics' ), $guardada['versao']['versao'], $quando );
			} else {
				/* translators: 1: data e hora, 2: motivo. */
				$texto = sprintf( __( 'Não foi possível consultar o GitHub em %1$s: %2$s', 'cedu-wp-analytics' ), $quando, (string) ( $guardada['erro'] ?? '' ) );
			}
			$links[] = esc_html( $texto );
		}
		$links[] = '<a href="' . esc_url( self_admin_url( 'update-core.php?force-check=1' ) ) . '">' . esc_html__( 'Procurar atualização agora', 'cedu-wp-analytics' ) . '</a>';
		return $links;
	}

	/**
	 * Maior versão publicada, guardada por 1 hora.
	 *
	 * Pergunta à API do GitHub; se ela recusar (o limite é de 60 consultas por hora por endereço IP,
	 * dividido com outros sites do mesmo servidor), lê o feed de tags, que não tem esse limite.
	 *
	 * @return array|null Chaves: versao, tag, pacote, pagina.
	 */
	public static function ultima(): ?array {
		$guardada = get_site_transient( self::TRANSIENTE );
		if ( is_array( $guardada ) ) {
			return $guardada['versao'] ?? null;
		}

		self::$erro = '';
		$resposta   = self::pedir( 'https://api.github.com/repos/' . self::REPOSITORIO . '/tags?per_page=100' );
		$versao     = null === $resposta ? null : self::escolher( json_decode( $resposta, true ) );
		if ( ! $versao ) {
			$feed   = self::pedir( 'https://github.com/' . self::REPOSITORIO . '/tags.atom' );
			$versao = null === $feed ? null : self::escolher( self::tags_do_feed( $feed ) );
		}
		set_site_transient(
			self::TRANSIENTE,
			array(
				'versao' => $versao,
				'quando' => time(),
				'erro'   => $versao ? '' : ( '' !== self::$erro ? self::$erro : __( 'nenhuma tag vX.Y.Z encontrada', 'cedu-wp-analytics' ) ),
			),
			HOUR_IN_SECONDS
		);
		return $versao;
	}

	/**
	 * Nomes das tags do feed Atom do GitHub, no formato da resposta da API.
	 *
	 * @param string $feed XML do feed.
	 * @return array
	 */
	public static function tags_do_feed( string $feed ): array {
		// O título de cada item é o nome da release; a tag é o fim do <id> ("…/Repository/123/v1.2.0").
		preg_match_all( '#<entry>\s*<id>[^<]*/([^/<]+)</id>#', $feed, $m );
		return array_map(
			static function ( $nome ) {
				return array( 'name' => html_entity_decode( $nome, ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
			},
			$m[1]
		);
	}

	/**
	 * Escolhe a maior tag vX.Y.Z da resposta da API.
	 *
	 * @param mixed $tags Resposta decodificada.
	 * @return array|null
	 */
	public static function escolher( $tags ): ?array {
		if ( ! is_array( $tags ) ) {
			return null;
		}
		$melhor = null;
		foreach ( $tags as $tag ) {
			$nome = is_array( $tag ) ? (string) ( $tag['name'] ?? '' ) : '';
			if ( ! preg_match( '/^v(\d+\.\d+\.\d+)$/', $nome, $m ) ) {
				continue;
			}
			if ( null === $melhor || version_compare( $m[1], $melhor[1], '>' ) ) {
				$melhor = array( $nome, $m[1] );
			}
		}
		if ( null === $melhor ) {
			return null;
		}
		return array(
			'versao' => $melhor[1],
			'tag'    => $melhor[0],
			'pacote' => 'https://github.com/' . self::REPOSITORIO . '/archive/refs/tags/' . $melhor[0] . '.zip',
			'pagina' => 'https://github.com/' . self::REPOSITORIO . '/tree/' . $melhor[0],
		);
	}

	/**
	 * Notas da versão: o Changelog do readme.txt da tag, em HTML (guardado por 12 horas).
	 *
	 * @param string $tag Tag vX.Y.Z.
	 * @return string
	 */
	private static function notas( string $tag ): string {
		$guardadas = get_site_transient( self::NOTAS );
		if ( is_array( $guardadas ) && ( $guardadas['tag'] ?? '' ) === $tag ) {
			return (string) $guardadas['html'];
		}
		$readme = self::pedir( 'https://raw.githubusercontent.com/' . self::REPOSITORIO . '/' . rawurlencode( $tag ) . '/readme.txt' );
		$html   = null === $readme ? '' : self::changelog( $readme );
		if ( '' === $html ) {
			$html = '<p><a href="https://github.com/' . esc_attr( self::REPOSITORIO ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Veja as mudanças no repositório.', 'cedu-wp-analytics' ) . '</a></p>';
		}
		set_site_transient(
			self::NOTAS,
			array(
				'tag'  => $tag,
				'html' => $html,
			),
			12 * HOUR_IN_SECONDS
		);
		return $html;
	}

	/**
	 * Converte a seção "== Changelog ==" de um readme.txt em HTML. O texto é escapado antes;
	 * só os títulos (= 1.2.0 =) e os itens (* texto) viram marcação.
	 *
	 * @param string $readme Conteúdo do readme.txt.
	 * @return string
	 */
	public static function changelog( string $readme ): string {
		$partes = preg_split( '/^==\s*Changelog\s*==\s*$/mi', $readme, 2 );
		if ( ! isset( $partes[1] ) ) {
			return '';
		}
		$secao = (string) preg_split( '/^==[^=].*==\s*$/m', $partes[1], 2 )[0];
		$html  = '';
		$lista = false;
		foreach ( preg_split( '/\r\n|\r|\n/', mb_substr( $secao, 0, 20000 ) ) as $linha ) {
			$linha = trim( $linha );
			$item  = preg_match( '/^[*-]\s+(.*)$/', $linha, $m );
			if ( $lista && ! $item ) {
				$html .= '</ul>';
				$lista = false;
			}
			if ( '' === $linha ) {
				continue;
			}
			if ( $item ) {
				if ( ! $lista ) {
					$html .= '<ul>';
					$lista = true;
				}
				$html .= '<li>' . self::em_linha( $m[1] ) . '</li>';
			} elseif ( preg_match( '/^=\s*(.+?)\s*=$/', $linha, $m ) ) {
				$html .= '<h4>' . self::em_linha( $m[1] ) . '</h4>';
			} else {
				$html .= '<p>' . self::em_linha( $linha ) . '</p>';
			}
		}
		return $lista ? $html . '</ul>' : $html;
	}

	/**
	 * Código e negrito dentro de uma linha, sobre o texto já escapado.
	 *
	 * @param string $texto Linha.
	 * @return string
	 */
	private static function em_linha( string $texto ): string {
		$texto = esc_html( $texto );
		$texto = (string) preg_replace( '/`([^`]+)`/', '<code>$1</code>', $texto );
		return (string) preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $texto );
	}

	/**
	 * GET no GitHub; devolve o corpo ou null.
	 *
	 * @param string $url Endereço.
	 * @return string|null
	 */
	private static function pedir( string $url ): ?string {
		$resposta = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'cedu-wp-analytics/' . VERSAO,
				),
			)
		);
		if ( is_wp_error( $resposta ) ) {
			self::$erro = $resposta->get_error_message();
			return null;
		}
		$codigo = (int) wp_remote_retrieve_response_code( $resposta );
		if ( 200 !== $codigo ) {
			/* translators: %d: código HTTP. */
			self::$erro = sprintf( __( 'o GitHub respondeu com o código %d', 'cedu-wp-analytics' ), $codigo );
			return null;
		}
		return (string) wp_remote_retrieve_body( $resposta );
	}
}
