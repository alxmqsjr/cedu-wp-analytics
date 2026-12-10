<?php
/**
 * Escritor de CSV.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Exportacao;

defined( 'ABSPATH' ) || exit;

/**
 * CSV para o Excel em português: UTF-8 com BOM, separador ponto e vírgula e
 * vírgula decimal. Valores que começam com =, +, -, @, tabulação ou retorno
 * recebem um apóstrofo na frente, para não virarem fórmula ao abrir na planilha.
 */
final class Escritor_Csv {

	/**
	 * Envia o CSV para o navegador.
	 *
	 * @param string $nome      Nome do arquivo.
	 * @param array  $cabecalho Rótulos das colunas.
	 * @param array  $linhas    Linhas (arrays de valores).
	 * @return void
	 */
	public static function enviar( string $nome, array $cabecalho, array $linhas ): void {
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $nome . '"' );

		$saida = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- fluxo de saída da resposta, não um arquivo.
		if ( ! $saida ) {
			return;
		}

		fwrite( $saida, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM no fluxo de saída.
		fputcsv( $saida, array_map( array( self::class, 'celula' ), $cabecalho ), ';', '"', '' );
		foreach ( $linhas as $linha ) {
			fputcsv( $saida, array_map( array( self::class, 'celula' ), $linha ), ';', '"', '' );
		}
		fclose( $saida ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- fluxo de saída da resposta.
	}

	/**
	 * Converte um valor para a célula do CSV.
	 *
	 * @param mixed $valor Valor.
	 * @return string
	 */
	public static function celula( $valor ): string {
		if ( is_float( $valor ) ) {
			return str_replace( '.', ',', (string) $valor );
		}
		$texto = (string) $valor;
		if ( '' !== $texto && ! is_int( $valor ) && preg_match( '/^[=+\-@\t\r]/', $texto ) ) {
			$texto = "'" . $texto;
		}
		return $texto;
	}
}
