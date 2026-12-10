<?php
/**
 * Fonte: mensagens do Flamingo da Landing Page Campanha 2024 ("QUERO PARTICIPAR").
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Fonte;

/**
 * Manifestações de interesse na campanha 2024: nome, e-mail e instituição, sem local.
 * Não são inscrições de campanha; o painel cruza o e-mail com as campanhas enviadas (funil).
 */
final class Fonte_Flamingo extends Fonte {

	/**
	 * Canais do Flamingo que guardam as manifestações, e a edição de cada um.
	 */
	const CANAIS = array(
		'Campanha 2024'      => '2024',
		'Campanha 2024_copy' => '2024',
	);

	/** {@inheritDoc} */
	public function id(): string {
		return 'flamingo';
	}

	/** {@inheritDoc} */
	public function rotulo(): string {
		return __( 'Manifestações de interesse (Flamingo, 2024)', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function disponivel(): bool {
		return post_type_exists( 'flamingo_inbound' ) && taxonomy_exists( 'flamingo_inbound_channel' );
	}

	/** {@inheritDoc} */
	public function registros(): iterable {
		foreach ( self::CANAIS as $canal => $edicao ) {
			$termo = get_term_by( 'name', $canal, 'flamingo_inbound_channel' );
			if ( ! $termo ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => 'flamingo_inbound',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- poucas centenas de mensagens, uma vez por reindexação.
					'tax_query'      => array(
						array(
							'taxonomy' => 'flamingo_inbound_channel',
							'field'    => 'term_id',
							'terms'    => (int) $termo->term_id,
						),
					),
				)
			);
			update_meta_cache( 'post', $ids );

			foreach ( $ids as $id ) {
				$post    = get_post( $id );
				$email   = trim( (string) get_post_meta( $id, '_field_subj-email', true ) );
				$usuario = is_email( $email ) ? get_user_by( 'email', $email ) : false;

				yield array(
					'fonte_id'         => $id,
					'tipo_registro'    => 'interesse',
					'edicao'           => $edicao,
					'data_envio'       => $post->post_date,
					'status_post'      => $post->post_status,
					'instituicao_nome' => trim( (string) get_post_meta( $id, '_field_nome-inst', true ) ),
					'usuario_id'       => $usuario ? $usuario->ID : null,
					'emails'           => array( $email ),
				);
			}
		}
	}

	/**
	 * Dados pessoais dos registros pedidos, lidos da origem.
	 *
	 * @param int[] $ids Ids na origem.
	 * @return array<int,array<string,string>>
	 */
	public function pessoais( array $ids ): array {
		update_meta_cache( 'post', $ids );
		$saida = array();
		foreach ( $ids as $id ) {
			$saida[ $id ] = array(
				'responsavel' => trim( (string) get_post_meta( $id, '_field_subj-name', true ) ),
				'email'       => trim( (string) get_post_meta( $id, '_field_subj-email', true ) ),
			);
		}
		return $saida;
	}

	/**
	 * Endereço do registro no painel.
	 *
	 * @param int $id Id na origem.
	 * @return string
	 */
	public function link( int $id ): string {
		return admin_url( 'admin.php?page=flamingo_inbound&post=' . $id . '&action=edit' );
	}
}
