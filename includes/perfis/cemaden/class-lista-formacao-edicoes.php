<?php
/**
 * Lista: edições das campanhas e quantas inscrições são de estudantes.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Listas\Lista;

/**
 * Uma edição por linha, com as de antes dos cursos ("acao").
 */
final class Lista_Formacao_Edicoes extends Lista {

	/** {@inheritDoc} */
	public function id(): string {
		return 'formacao_edicoes';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Por edição', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Todas as campanhas. Nas edições anteriores aos cursos, o número mostra quem participou de uma campanha e depois virou estudante.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function colunas(): array {
		$coluna = static function ( string $rotulo, string $tipo = 'numero' ): array {
			return array(
				'rotulo'  => $rotulo,
				'tipo'    => $tipo,
				'visivel' => true,
			);
		};
		return array(
			'edicao'      => $coluna( __( 'Edição', 'cedu-wp-analytics' ), 'texto' ),
			'total'       => $coluna( __( 'Inscrições', 'cedu-wp-analytics' ) ),
			'pessoa'      => $coluna( __( 'De estudantes', 'cedu-wp-analytics' ) ),
			'pct'         => $coluna( __( '% de estudantes', 'cedu-wp-analytics' ), 'decimal' ),
			'certificado' => $coluna( __( 'Já certificados ao enviar', 'cedu-wp-analytics' ) ),
			'so_escola'   => $coluna( __( 'Só a escola', 'cedu-wp-analytics' ) ),
			'conferir'    => $coluna( __( 'A conferir', 'cedu-wp-analytics' ) ),
		);
	}

	/** {@inheritDoc} */
	public function filtros(): array {
		return array();
	}

	/** {@inheritDoc} */
	public function ordem_padrao(): array {
		return array( 'edicao', 'desc' );
	}

	/** {@inheritDoc} */
	protected function carregar(): array {
		$linhas = array();
		foreach ( Formacao::dados()['edicoes'] ?? array() as $edicao => $e ) {
			$e['edicao'] = (string) $edicao;
			$e['pct']    = $e['total'] ? round( 100 * $e['pessoa'] / $e['total'], 1 ) : null;
			$linhas[]    = $e;
		}
		return $linhas;
	}
}
