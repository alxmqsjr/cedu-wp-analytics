<?php
/**
 * Integração com as ferramentas de privacidade do WordPress (Ferramentas › Exportar/Apagar dados pessoais).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

/**
 * Dados pessoais que o próprio painel guarda: a data do último login (apagável) e o registro de
 * exportações e relatórios criados pela pessoa (mantidos para prestação de contas, por 5 anos).
 */
final class Dados_Pessoais {

	const POR_PAGINA = 200;

	/**
	 * Ganchos.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exportadores' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'apagadores' ) );
	}

	/**
	 * Registra o exportador.
	 *
	 * @param array $lista Exportadores.
	 * @return array
	 */
	public static function exportadores( array $lista ): array {
		$lista['cedu-wp-analytics'] = array(
			'exporter_friendly_name' => __( 'CEdu WP Analytics', 'cedu-wp-analytics' ),
			'callback'               => array( self::class, 'exportar' ),
		);
		return $lista;
	}

	/**
	 * Registra o apagador.
	 *
	 * @param array $lista Apagadores.
	 * @return array
	 */
	public static function apagadores( array $lista ): array {
		$lista['cedu-wp-analytics'] = array(
			'eraser_friendly_name' => __( 'CEdu WP Analytics', 'cedu-wp-analytics' ),
			'callback'             => array( self::class, 'apagar' ),
		);
		return $lista;
	}

	/**
	 * Exporta os dados de uma pessoa.
	 *
	 * @param string $email  E-mail.
	 * @param int    $pagina Página (1 = último login e relatórios; todas = exportações).
	 * @return array{data:array,done:bool}
	 */
	public static function exportar( string $email, int $pagina = 1 ): array {
		global $wpdb;
		$usuario = get_user_by( 'email', $email );
		if ( ! $usuario ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$dados = array();

		if ( 1 === $pagina ) {
			$ultimo = (int) get_user_meta( $usuario->ID, Acessos::META, true );
			if ( $ultimo ) {
				$dados[] = array(
					'group_id'    => 'cedu-wpa-login',
					'group_label' => __( 'Painel CEdu WP Analytics: acesso', 'cedu-wp-analytics' ),
					'item_id'     => 'login-' . $usuario->ID,
					'data'        => array(
						array(
							'name'  => __( 'Último login', 'cedu-wp-analytics' ),
							'value' => wp_date( 'd/m/Y H:i', $ultimo ),
						),
					),
				);
			}
			foreach ( Relatorios::de_usuario( $usuario->ID ) as $r ) {
				$dados[] = array(
					'group_id'    => 'cedu-wpa-relatorios',
					'group_label' => __( 'Painel CEdu WP Analytics: relatórios salvos', 'cedu-wp-analytics' ),
					'item_id'     => 'relatorio-' . $r['id'],
					'data'        => array(
						array(
							'name'  => __( 'Nome', 'cedu-wp-analytics' ),
							'value' => $r['nome'],
						),
						array(
							'name'  => __( 'Lista', 'cedu-wp-analytics' ),
							'value' => $r['lista'],
						),
						array(
							'name'  => __( 'Criado em', 'cedu-wp-analytics' ),
							'value' => mysql2date( 'd/m/Y H:i', $r['criado_em'] ),
						),
					),
				);
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, lista, formato, total, anonimizada, criada_em FROM %i WHERE usuario_id = %d ORDER BY id LIMIT %d OFFSET %d', Instalador::tabela( 'exportacoes' ), $usuario->ID, self::POR_PAGINA, ( $pagina - 1 ) * self::POR_PAGINA ), ARRAY_A );
		foreach ( $linhas as $l ) {
			$dados[] = array(
				'group_id'    => 'cedu-wpa-exportacoes',
				'group_label' => __( 'Painel CEdu WP Analytics: exportações feitas', 'cedu-wp-analytics' ),
				'item_id'     => 'exportacao-' . $l['id'],
				'data'        => array(
					array(
						'name'  => __( 'Data', 'cedu-wp-analytics' ),
						'value' => mysql2date( 'd/m/Y H:i', $l['criada_em'] ),
					),
					array(
						'name'  => __( 'Lista', 'cedu-wp-analytics' ),
						'value' => $l['lista'],
					),
					array(
						'name'  => __( 'Formato', 'cedu-wp-analytics' ),
						'value' => strtoupper( $l['formato'] ),
					),
					array(
						'name'  => __( 'Linhas', 'cedu-wp-analytics' ),
						'value' => (string) (int) $l['total'],
					),
					array(
						'name'  => __( 'Anonimizada', 'cedu-wp-analytics' ),
						'value' => $l['anonimizada'] ? __( 'sim', 'cedu-wp-analytics' ) : __( 'não', 'cedu-wp-analytics' ),
					),
				),
			);
		}

		return array(
			'data' => $dados,
			'done' => count( $linhas ) < self::POR_PAGINA,
		);
	}

	/**
	 * Apaga o que pode ser apagado; avisa o que fica por prestação de contas.
	 *
	 * @param string $email E-mail.
	 * @return array{items_removed:bool,items_retained:bool,messages:array,done:bool}
	 */
	public static function apagar( string $email ): array {
		global $wpdb;
		$usuario = get_user_by( 'email', $email );
		$saida   = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		if ( ! $usuario ) {
			return $saida;
		}
		$saida['items_removed'] = delete_user_meta( $usuario->ID, Acessos::META );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$exportacoes = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE usuario_id = %d', Instalador::tabela( 'exportacoes' ), $usuario->ID ) );
		if ( $exportacoes ) {
			$saida['items_retained'] = true;
			/* translators: %d: quantidade. */
			$saida['messages'][] = sprintf( __( 'CEdu WP Analytics: %d registros de exportação feitos por esta pessoa foram mantidos, para prestação de contas sobre o uso de dados pessoais; são apagados automaticamente após 5 anos.', 'cedu-wp-analytics' ), $exportacoes );
		}
		return $saida;
	}
}
