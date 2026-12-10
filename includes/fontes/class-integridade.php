<?php
/**
 * Verificações de arquivos: núcleo do WordPress, PHP em uploads e PHP alterado recentemente.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

/**
 * Só lê arquivos. O resultado fica numa option (sem autoload) e é refeito uma vez por dia ou pelo botão.
 */
final class Integridade {

	const OPCAO        = 'cedu_wpa_integridade';
	const DIAS_RECENTE = 30;
	const LIMITE_LISTA = 500;
	const TEMPO        = 40;

	/**
	 * Extensões que o servidor pode executar como PHP.
	 */
	const EXECUTAVEIS = '/\.(php\d?|phtml|pht|phar|phps|inc)$/i';

	/**
	 * Funções comuns em webshells (sinal para olhar com atenção, não prova).
	 */
	const SUSPEITAS = '/\b(eval|assert)\s*\(\s*(@?\s*(base64_decode|gzinflate|gzuncompress|str_rot13|stripslashes)\s*\(|\$_(POST|GET|REQUEST|COOKIE))|\b(shell_exec|passthru|proc_open|popen)\s*\(|\bsystem\s*\(\s*\$_|\bcreate_function\s*\(|preg_replace\s*\(\s*[\x27"][^\x27"]*\/e[\x27"]/i';

	/**
	 * Rótulos dos tipos de achado.
	 *
	 * @return array<string,string>
	 */
	public static function tipos(): array {
		return array(
			'nucleo_modificado' => __( 'Arquivo do núcleo modificado', 'cedu-wp-analytics' ),
			'nucleo_ausente'    => __( 'Arquivo do núcleo ausente', 'cedu-wp-analytics' ),
			'nucleo_extra'      => __( 'PHP que não é do núcleo em wp-admin ou wp-includes', 'cedu-wp-analytics' ),
			'uploads_php'       => __( 'Arquivo executável em uploads', 'cedu-wp-analytics' ),
			'uploads_config'    => __( 'Configuração do servidor em uploads (.htaccess, .user.ini)', 'cedu-wp-analytics' ),
			'recente'           => __( 'PHP alterado nos últimos 30 dias', 'cedu-wp-analytics' ),
		);
	}

	/**
	 * Último resultado guardado.
	 *
	 * @return array{em:int,achados:array,erros:array,nucleo_ok:bool|null,arquivos_nucleo:int}
	 */
	public static function resultado(): array {
		$r = get_option( self::OPCAO, array() );
		return wp_parse_args(
			is_array( $r ) ? $r : array(),
			array(
				'em'              => 0,
				'achados'         => array(),
				'erros'           => array(),
				'nucleo_ok'       => null,
				'arquivos_nucleo' => 0,
			)
		);
	}

	/**
	 * Caminho relativo à raiz do WordPress, com barras normais.
	 *
	 * @param string $caminho Caminho absoluto.
	 * @return string
	 */
	private static function relativo( string $caminho ): string {
		$raiz    = wp_normalize_path( ABSPATH );
		$caminho = wp_normalize_path( $caminho );
		return 0 === strpos( $caminho, $raiz ) ? substr( $caminho, strlen( $raiz ) ) : $caminho;
	}

	/**
	 * Monta um achado.
	 *
	 * @param string $tipo    Tipo.
	 * @param string $caminho Caminho absoluto.
	 * @return array
	 */
	private static function achado( string $tipo, string $caminho ): array {
		$existe = is_file( $caminho );
		$alerta = false;
		$vazio  = false;
		if ( $existe && preg_match( self::EXECUTAVEIS, $caminho ) ) {
			$tamanho = (int) filesize( $caminho );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- leitura local de um arquivo do próprio servidor, até 512 KB.
			$conteudo = (string) file_get_contents( $caminho, false, null, 0, 524288 );
			$alerta   = (bool) preg_match( self::SUSPEITAS, $conteudo );
			// Os "index.php" vazios que plugins criam para impedir a listagem da pasta.
			$vazio = 0 === $tamanho || ( $tamanho < 200 && ! $alerta && (bool) preg_match( '/^\s*<\?php\s*(\/\/[^\n]*|\/\*.*?\*\/|#[^\n]*)?\s*(\?>)?\s*$/s', $conteudo ) );
		}
		return array(
			'tipo'       => $tipo,
			'arquivo'    => self::relativo( $caminho ),
			'modificado' => $existe ? gmdate( 'Y-m-d H:i:s', (int) filemtime( $caminho ) + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) : null,
			'bytes'      => $existe ? (int) filesize( $caminho ) : null,
			'suspeito'   => $alerta,
			'protecao'   => $vazio,
		);
	}

	/**
	 * Percorre uma pasta chamando $visitar para cada arquivo, até o prazo.
	 *
	 * @param string   $pasta    Pasta.
	 * @param callable $visitar  Função (SplFileInfo).
	 * @param int      $prazo    Timestamp limite.
	 * @param string[] $pular    Pastas (absolutas, normalizadas) a não percorrer.
	 * @return bool Se terminou antes do prazo.
	 */
	private static function percorrer( string $pasta, callable $visitar, int $prazo, array $pular = array() ): bool {
		if ( ! is_dir( $pasta ) ) {
			return true;
		}
		$diretorios = new \RecursiveDirectoryIterator( $pasta, \FilesystemIterator::SKIP_DOTS );
		$filtro     = new \RecursiveCallbackFilterIterator(
			$diretorios,
			static function ( \SplFileInfo $item ) use ( $pular ) {
				// Sem FOLLOW_SYMLINKS o iterador não entra em links; só as pastas puladas precisam de teste.
				// Compara texto, sem consultar o disco: um stat por item pesa em pastas com 100 mil arquivos.
				return ! $pular || ! in_array( str_replace( '\\', '/', $item->getPathname() ), $pular, true );
			}
		);
		try {
			foreach ( new \RecursiveIteratorIterator( $filtro ) as $item ) {
				if ( time() > $prazo ) {
					return false;
				}
				// LEAVES_ONLY já entrega só arquivos (e pastas vazias, que nenhum visitante aceita): evita um stat por item.
				$visitar( $item );
			}
		} catch ( \UnexpectedValueException $e ) {
			unset( $e ); // Pasta sem permissão de leitura: segue com o resto.
		}
		return true;
	}

	/**
	 * Faz todas as verificações e guarda o resultado.
	 *
	 * @return array Resultado.
	 */
	public static function verificar(): array {
		$prazo   = time() + self::TEMPO;
		$achados = array();
		$erros   = array();

		// 1. Núcleo: somas de verificação oficiais do wordpress.org.
		$nucleo_ok = null;
		$somas     = self::somas_nucleo();
		$total     = 0;
		if ( is_array( $somas ) ) {
			$nucleo_ok = true;
			foreach ( $somas as $arquivo => $md5 ) {
				if ( 0 === strpos( $arquivo, 'wp-content/' ) ) {
					continue; // Temas e plugins padrão podem ser removidos ou atualizados.
				}
				++$total;
				$caminho = ABSPATH . $arquivo;
				if ( ! is_file( $caminho ) ) {
					$achados[] = self::achado( 'nucleo_ausente', $caminho );
					$nucleo_ok = false;
				} elseif ( md5_file( $caminho ) !== $md5 ) {
					$achados[] = self::achado( 'nucleo_modificado', $caminho );
					$nucleo_ok = false;
				}
			}
			foreach ( array( 'wp-admin', 'wp-includes' ) as $pasta ) {
				self::percorrer(
					ABSPATH . $pasta,
					static function ( \SplFileInfo $item ) use ( $somas, &$achados, &$nucleo_ok ) {
						$rel = self::relativo( $item->getPathname() );
						if ( ! isset( $somas[ $rel ] ) && preg_match( self::EXECUTAVEIS, $rel ) ) {
							$achados[] = self::achado( 'nucleo_extra', $item->getPathname() );
							$nucleo_ok = false;
						}
					},
					$prazo
				);
			}
			// PHP solto na raiz que não é do núcleo (wp-config.php é esperado).
			foreach ( (array) glob( ABSPATH . '*.php' ) as $caminho ) {
				$rel = self::relativo( (string) $caminho );
				if ( ! isset( $somas[ $rel ] ) && 'wp-config.php' !== $rel ) {
					$achados[] = self::achado( 'nucleo_extra', (string) $caminho );
				}
			}
		} else {
			$erros[] = __( 'Não foi possível obter as somas de verificação do wordpress.org; o núcleo não foi verificado.', 'cedu-wp-analytics' );
		}

		$tempos = array( 'nucleo' => time() - ( $prazo - self::TEMPO ) );

		// 2. Uploads: nada ali deveria ser executável.
		$uploads = wp_get_upload_dir();
		$ok      = self::percorrer(
			$uploads['basedir'],
			static function ( \SplFileInfo $item ) use ( &$achados ) {
				$nome = $item->getFilename();
				if ( preg_match( self::EXECUTAVEIS, $nome ) ) {
					$achados[] = self::achado( 'uploads_php', $item->getPathname() );
				} elseif ( in_array( strtolower( $nome ), array( '.htaccess', '.user.ini', 'php.ini' ), true ) ) {
					$achados[] = self::achado( 'uploads_config', $item->getPathname() );
				}
			},
			$prazo
		);
		if ( ! $ok ) {
			$erros[] = __( 'A pasta de uploads não foi percorrida até o fim dentro do tempo limite.', 'cedu-wp-analytics' );
		}

		$tempos['uploads'] = time() - ( $prazo - self::TEMPO ) - $tempos['nucleo'];

		// 3. PHP alterado recentemente em wp-content (sem uploads, já visto acima).
		$desde   = time() - self::DIAS_RECENTE * DAY_IN_SECONDS;
		$recente = array();
		$ok      = self::percorrer(
			WP_CONTENT_DIR,
			static function ( \SplFileInfo $item ) use ( $desde, &$recente ) {
				if ( preg_match( self::EXECUTAVEIS, $item->getFilename() ) ) {
					$mtime = $item->getMTime();
					if ( $mtime >= $desde ) {
						$recente[ $item->getPathname() ] = $mtime;
					}
				}
			},
			$prazo,
			array( str_replace( '\\', '/', $uploads['basedir'] ) )
		);
		if ( ! $ok ) {
			$erros[] = __( 'A pasta wp-content não foi percorrida até o fim dentro do tempo limite.', 'cedu-wp-analytics' );
		}
		arsort( $recente );
		foreach ( array_slice( array_keys( $recente ), 0, self::LIMITE_LISTA ) as $caminho ) {
			$achados[] = self::achado( 'recente', $caminho );
		}
		if ( count( $recente ) > self::LIMITE_LISTA ) {
			/* translators: 1: total, 2: limite. */
			$erros[] = sprintf( __( '%1$s arquivos PHP mudaram nos últimos 30 dias; a lista mostra os %2$s mais recentes (uma atualização de plugin altera centenas de uma vez).', 'cedu-wp-analytics' ), number_format_i18n( count( $recente ) ), self::LIMITE_LISTA );
		}

		$tempos['total'] = time() - ( $prazo - self::TEMPO );

		$resultado = array(
			'em'              => time(),
			'tempos'          => $tempos,
			'achados'         => $achados,
			'erros'           => $erros,
			'nucleo_ok'       => $nucleo_ok,
			'arquivos_nucleo' => $total,
		);
		update_option( self::OPCAO, $resultado, false );
		return $resultado;
	}

	/**
	 * Somas MD5 oficiais da versão instalada (com cache de um dia).
	 *
	 * @return array<string,string>|null
	 */
	private static function somas_nucleo(): ?array {
		$versao = get_bloginfo( 'version' );
		$chave  = 'cedu_wpa_somas_' . md5( $versao . get_locale() );
		$somas  = get_transient( $chave );
		if ( ! is_array( $somas ) ) {
			if ( ! function_exists( 'get_core_checksums' ) ) {
				require_once ABSPATH . 'wp-admin/includes/update.php';
			}
			$somas = get_core_checksums( $versao, get_locale() );
			if ( ! is_array( $somas ) || ! $somas ) {
				$somas = get_core_checksums( $versao, 'en_US' );
			}
			if ( ! is_array( $somas ) || ! $somas ) {
				return null;
			}
			set_transient( $chave, $somas, DAY_IN_SECONDS );
		}
		return $somas;
	}
}
