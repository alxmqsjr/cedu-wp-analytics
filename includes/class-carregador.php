<?php
/**
 * Carregamento automático das classes do plugin.
 *
 * Converte `CeduWPA\Listas\Lista_Tabelas` em `includes/listas/class-lista-tabelas.php`,
 * seguindo a convenção de nomes de arquivo dos WordPress Coding Standards.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader do namespace CeduWPA.
 */
final class Carregador {

	/**
	 * Registra o autoloader.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		spl_autoload_register( array( self::class, 'carregar' ) );
	}

	/**
	 * Carrega o arquivo de uma classe do namespace CeduWPA.
	 *
	 * @param string $classe Nome completo da classe.
	 * @return void
	 */
	public static function carregar( string $classe ): void {
		$prefixo = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $classe, $prefixo ) ) {
			return;
		}

		$partes = explode( '\\', substr( $classe, strlen( $prefixo ) ) );
		$nome   = array_pop( $partes );
		$pastas = array_map( 'strtolower', $partes );

		// CeduWPA\Admin\* fica em admin/; o resto, em includes/.
		$base = 'includes/';
		if ( $pastas && 'admin' === $pastas[0] ) {
			array_shift( $pastas );
			$base = 'admin/';
		}

		$arquivo = DIR . '/' . $base . ( $pastas ? implode( '/', $pastas ) . '/' : '' )
			. 'class-' . strtolower( str_replace( '_', '-', $nome ) ) . '.php';

		if ( is_readable( $arquivo ) ) {
			require_once $arquivo;
		}
	}
}
