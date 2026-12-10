<?php
/**
 * Escritor de XLSX (SimpleXLSXGen).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Exportacao;

defined( 'ABSPATH' ) || exit;

use Shuchkin\SimpleXLSXGen;

/**
 * Planilha com a aba "Dados" (cabeçalho fixo e filtro automático) e a aba "Metadados".
 *
 * O SimpleXLSXGen interpreta marcações dentro do texto (<f>, <a href>, <b>…). Por isso
 * todo texto vindo dos dados vai com o prefixo "\0", que a biblioteca trata como valor
 * cru: sem fórmula, sem link e sem detecção de tipo. Números e datas seguem tipados.
 */
final class Escritor_Xlsx {

	/**
	 * Envia a planilha para o navegador.
	 *
	 * @param string $nome      Nome do arquivo.
	 * @param string $titulo    Título do documento.
	 * @param array  $cabecalho Rótulos das colunas.
	 * @param array  $linhas    Linhas.
	 * @param array  $metadados Pares rótulo/valor.
	 * @param array  $colunas   Definições das colunas (na ordem do cabeçalho).
	 * @return void
	 */
	public static function enviar( string $nome, string $titulo, array $cabecalho, array $linhas, array $metadados, array $colunas ): void {
		require_once \CeduWPA\DIR . '/includes/vendor/simplexlsxgen/SimpleXLSXGen.php';

		$tipos = array_map(
			static function ( $c ) {
				return $c['tipo'] ?? 'texto';
			},
			$colunas
		);

		$dados = array(
			array_map(
				static function ( $rotulo ) {
					return '<b>' . self::texto( $rotulo, false ) . '</b>';
				},
				$cabecalho
			),
		);

		foreach ( $linhas as $linha ) {
			$celulas = array();
			foreach ( array_values( $linha ) as $i => $valor ) {
				$celulas[] = self::celula( $valor, $tipos[ $i ] ?? 'texto' );
			}
			$dados[] = $celulas;
		}

		$meta = array(
			array( '<b>' . self::texto( __( 'Campo', 'cedu-wp-analytics' ), false ) . '</b>', '<b>' . self::texto( __( 'Valor', 'cedu-wp-analytics' ), false ) . '</b>' ),
		);
		foreach ( $metadados as $par ) {
			$meta[] = array( "\0" . $par[0], "\0" . $par[1] );
		}

		$xlsx = SimpleXLSXGen::fromArray( $dados, __( 'Dados', 'cedu-wp-analytics' ) );
		$xlsx->addSheet( $meta, __( 'Metadados', 'cedu-wp-analytics' ) );
		$xlsx->setTitle( $titulo );
		$xlsx->setAuthor( 'CEdu WP Analytics' );
		$xlsx->setDefaultFont( 'Calibri' );
		$xlsx->setDefaultFontSize( 11 );
		$xlsx->freezePanes( 'A2' );
		if ( count( $dados ) > 1 ) {
			$xlsx->autoFilter( 'A1:' . SimpleXLSXGen::coord2cell( count( $cabecalho ) - 1 ) . count( $dados ) );
		}
		$xlsx->downloadAs( $nome );
	}

	/**
	 * Célula tipada.
	 *
	 * @param mixed  $valor Valor.
	 * @param string $tipo  Tipo da coluna.
	 * @return mixed
	 */
	private static function celula( $valor, string $tipo ) {
		if ( '' === $valor || null === $valor ) {
			return '';
		}
		if ( is_int( $valor ) || is_float( $valor ) ) {
			return $valor;
		}
		// Datas no formato AAAA-MM-DD HH:MM:SS viram datas de verdade na planilha.
		if ( 'data' === $tipo && preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}:\d{2})?$/', (string) $valor ) ) {
			return (string) $valor;
		}
		return self::texto( (string) $valor );
	}

	/**
	 * Texto cru (sem interpretação de marcações) ou escapado para uso entre <b></b>.
	 *
	 * @param string $texto Texto.
	 * @param bool   $cru   Prefixar com "\0".
	 * @return string
	 */
	private static function texto( string $texto, bool $cru = true ): string {
		if ( $cru ) {
			return "\0" . $texto;
		}
		return str_replace( array( '<', '>' ), array( '‹', '›' ), $texto );
	}
}
