<?php
/**
 * Módulo: Relatórios salvos.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Listas\Lista_Exportacoes;
use CeduWPA\Relatorios as Dados;

/**
 * Tabela simples com abrir, exportar e excluir. Os relatórios nascem no diálogo de exportação de qualquer lista.
 */
final class Relatorios extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'relatorios';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Relatórios e exportações', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function titulo_menu(): string {
		return __( 'Relatórios', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Relatórios salvos (listas com filtros, ordem e colunas guardados) e o registro de todas as exportações feitas no painel.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Exportacoes() );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$this->relatorios();
		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}

	/**
	 * Tabela dos relatórios salvos.
	 *
	 * @return void
	 */
	private function relatorios(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só exibe o aviso depois do redirecionamento.
		if ( ! empty( $_GET['cwpa_excluido'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Relatório excluído.', 'cedu-wp-analytics' ) . '</p></div>';
		}

		$relatorios = Dados::todos();
		Visao::abrir_cartao(
			__( 'Relatórios salvos', 'cedu-wp-analytics' ),
			__( 'Para criar um relatório, abra qualquer lista do painel, aplique os filtros e a ordem, clique em Exportar, escolha as colunas e use "Salvar como relatório". O relatório guarda só a definição; os dados são lidos de novo a cada vez. Todos os administradores veem os mesmos relatórios.', 'cedu-wp-analytics' )
		);

		if ( ! $relatorios ) {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhum relatório salvo ainda.', 'cedu-wp-analytics' ) . '</p>';
			Visao::fechar_cartao();
			return;
		}

		echo '<div class="cwpa-rolagem"><table class="widefat striped cwpa-tabela"><thead><tr>';
		foreach ( array( __( 'Nome', 'cedu-wp-analytics' ), __( 'Lista', 'cedu-wp-analytics' ), __( 'Filtros', 'cedu-wp-analytics' ), __( 'Colunas', 'cedu-wp-analytics' ), __( 'Criado por', 'cedu-wp-analytics' ), __( 'Ações', 'cedu-wp-analytics' ) ) as $titulo ) {
			echo '<th scope="col">' . esc_html( $titulo ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $relatorios as $r ) {
			$lista = Registro::lista( $r['lista'] );
			$url   = Dados::url( $r );
			echo '<tr>';
			echo '<td><strong>' . esc_html( $r['nome'] ) . '</strong>';
			if ( $r['anonimizar'] ) {
				echo ' <span class="cwpa-selo cwpa-selo-ok">' . esc_html__( 'anonimizado', 'cedu-wp-analytics' ) . '</span>';
			}
			echo '<br><span class="cwpa-nota">' . esc_html( strtoupper( $r['formato'] ) . ' · ' . mysql2date( 'd/m/Y H:i', $r['criado_em'] ) ) . '</span></td>';
			echo '<td>' . esc_html( $lista ? $lista->titulo() : __( '(lista não existe mais)', 'cedu-wp-analytics' ) ) . '</td>';
			echo '<td>' . esc_html( $lista ? self::filtros_em_texto( $lista, $r['filtros'] ) : '' ) . '</td>';
			echo '<td>' . esc_html( $lista ? self::colunas_em_texto( $lista, $r['colunas'] ) : '' ) . '</td>';
			$autor = get_userdata( $r['criado_por'] );
			echo '<td>' . esc_html( $autor ? $autor->display_name : '—' ) . '</td>';
			echo '<td class="cwpa-acoes-relatorio">';
			if ( '' !== $url ) {
				echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Abrir', 'cedu-wp-analytics' ) . '</a> ';
				echo '<a class="button button-primary" href="' . esc_url( Dados::url( $r, true ) ) . '">' . esc_html__( 'Exportar', 'cedu-wp-analytics' ) . '</a> ';
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cwpa-form-inline">';
			echo '<input type="hidden" name="action" value="' . esc_attr( Dados::ACAO_EXCLUIR ) . '"><input type="hidden" name="id" value="' . esc_attr( (string) $r['id'] ) . '">';
			wp_nonce_field( Dados::ACAO_EXCLUIR . '_' . $r['id'] );
			/* translators: %s: nome do relatório. */
			echo '<button type="submit" class="button-link cwpa-excluir" data-cwpa-confirmar="' . esc_attr( sprintf( __( 'Excluir o relatório "%s"? Os dados não são afetados.', 'cedu-wp-analytics' ), $r['nome'] ) ) . '">' . esc_html__( 'Excluir', 'cedu-wp-analytics' ) . '</button>';
			echo '</form></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		Visao::fechar_cartao();
	}

	/**
	 * Filtros em texto ("Edição: 2024 · UF: SP").
	 *
	 * @param \CeduWPA\Listas\Lista $lista   Lista.
	 * @param array                 $filtros Filtros.
	 * @return string
	 */
	private static function filtros_em_texto( $lista, array $filtros ): string {
		$defs   = $lista->filtros();
		$partes = array();
		foreach ( $lista->sanear_filtros( $filtros ) as $id => $valor ) {
			$def      = $defs[ $id ] ?? array();
			$rotulo   = $def['rotulo'] ?? $id;
			$valor    = $def['opcoes'][ $valor ] ?? $valor;
			$valor    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $valor ) ? mysql2date( 'd/m/Y', (string) $valor ) : (string) $valor;
			$partes[] = $rotulo . ': ' . $valor;
		}
		return $partes ? implode( ' · ', $partes ) : __( 'sem filtros', 'cedu-wp-analytics' );
	}

	/**
	 * Colunas em texto, marcando as pessoais.
	 *
	 * @param \CeduWPA\Listas\Lista $lista   Lista.
	 * @param array                 $colunas Ids.
	 * @return string
	 */
	private static function colunas_em_texto( $lista, array $colunas ): string {
		$defs   = $lista->colunas();
		$nomes  = array();
		$extras = 0;
		foreach ( $colunas as $id ) {
			if ( ! isset( $defs[ $id ] ) ) {
				continue;
			}
			$privada = 'publico' !== ( $defs[ $id ]['privacidade'] ?? 'publico' );
			if ( count( $nomes ) < 6 || $privada ) {
				$nomes[] = $defs[ $id ]['rotulo'] . ( $privada ? ' ⚑' : '' );
			} else {
				++$extras;
			}
		}
		/* translators: %d: quantas colunas a mais. */
		return implode( ', ', $nomes ) . ( $extras ? ' ' . sprintf( __( 'e mais %d', 'cedu-wp-analytics' ), $extras ) : '' );
	}
}
