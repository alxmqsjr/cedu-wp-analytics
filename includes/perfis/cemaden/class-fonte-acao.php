<?php
/**
 * Fonte: CPT acao (campanhas até 2024).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Fonte;
use CeduWPA\Geo\Municipios;

/**
 * Ações de campanha enviadas pelos membros da Rede (2016 a 2024).
 *
 * Os posts com a categoria "Atividades da rede" ou "Outras atividades" não são campanhas:
 * entram no índice como atividade_rede, só para o painel de qualidade.
 */
final class Fonte_Acao extends Fonte {

	const CATEGORIAS_ATIVIDADE = array( 'Atividades da rede', 'Outras atividades' );

	/** {@inheritDoc} */
	public function id(): string {
		return 'acao';
	}

	/** {@inheritDoc} */
	public function rotulo(): string {
		return __( 'Ações de campanha (até 2024)', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function disponivel(): bool {
		return post_type_exists( 'acao' );
	}

	/** {@inheritDoc} */
	public function registros(): iterable {
		$ids = get_posts(
			array(
				'post_type'      => 'acao',
				'post_status'    => array( 'publish', 'private', 'pending', 'draft', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		// Tudo em bloco: sem isso seriam várias consultas por ação.
		_prime_post_caches( $ids );
		cache_users( array_unique( array_map( 'intval', wp_list_pluck( array_filter( array_map( 'get_post', $ids ) ), 'post_author' ) ) ) );

		foreach ( $ids as $id ) {
			$post       = get_post( $id );
			$categorias = wp_list_pluck( (array) get_the_terms( $id, 'category' ), 'name' );
			$edicoes    = wp_list_pluck( (array) get_the_terms( $id, 'edicao' ), 'name' );
			$qualidade  = array();
			if ( count( $edicoes ) > 1 ) {
				$qualidade[] = 'varias_edicoes';
			}
			$atividade = (bool) array_intersect( $categorias, self::CATEGORIAS_ATIVIDADE );

			// Instituição: a ligada à ação; senão, a mais recente do autor.
			$inst   = null;
			$metodo = null;
			$org_id = (int) get_post_meta( $id, 'organizacao', true );
			if ( $org_id ) {
				$inst   = Instituicoes::get( $org_id );
				$metodo = $inst ? 'organizacao' : null;
			}
			// Contas que editam o conteúdo de outros (administração, importações) não representam uma instituição:
			// as ações de 2016 a 2020 foram importadas por elas e ficam "sem local".
			if ( ! $inst && $post->post_author && ! user_can( (int) $post->post_author, 'edit_others_posts' ) ) {
				$inst   = Instituicoes::do_autor( (int) $post->post_author );
				$metodo = $inst ? 'autor' : null;
			}

			// Local: o da própria ação; senão, o da instituição.
			$uf     = Municipios::uf( (string) get_post_meta( $id, 'estado', true ) );
			$cidade = trim( (string) get_post_meta( $id, 'cidade', true ) );
			$local  = ( $uf && '' !== $cidade ) ? Municipios::localizar( $cidade, $uf ) : null;
			$origem = $uf ? 'proprio' : null;
			if ( ! $uf && $inst && $inst['uf'] ) {
				$uf     = $inst['uf'];
				$cidade = (string) $inst['municipio'];
				$local  = $inst['ibge'] ? array(
					'nome' => $inst['municipio'],
					'ibge' => $inst['ibge'],
				) : null;
				$origem = 'coordenada' === $inst['origem'] ? 'coordenada' : 'instituicao';
			}

			$autor = $post->post_author ? get_userdata( (int) $post->post_author ) : null;
			$fotos = maybe_unserialize( get_post_meta( $id, 'photos_urls', true ) );

			yield array(
				'fonte_id'           => $id,
				'tipo_registro'      => $atividade ? 'atividade_rede' : 'campanha',
				'edicao'             => $edicoes ? Perfil::edicao( (string) reset( $edicoes ) ) : null,
				'data_envio'         => $post->post_date,
				'titulo'             => $post->post_title,
				'status_post'        => $post->post_status,
				'premiacao'          => in_array( 'premiado', $categorias, true ) ? 'Premiada' : null,
				'tipo_atividade'     => implode( ' + ', Perfil::lista( get_post_meta( $id, 'type_jornada_acao', true ) ) ),
				'eixos'              => Perfil::eixos( get_post_meta( $id, 'subjects', true ) ),
				'tipo_proponente'    => $inst ? $inst['tipo'] : null,
				'instituicao_id'     => $inst ? $inst['id'] : null,
				'instituicao_nome'   => $inst ? $inst['nome'] : null,
				'instituicao_metodo' => $metodo,
				'uf'                 => $uf,
				'municipio'          => $local ? $local['nome'] : $cidade,
				'municipio_ibge'     => $local ? $local['ibge'] : null,
				'local_origem'       => $origem,
				'rede'               => 'Sim',
				'n_imagens'          => is_array( $fotos ) ? count( $fotos ) : 0,
				'tem_video'          => '' !== trim( (string) get_post_meta( $id, 'video', true ) ) ? 1 : 0,
				'autor_id'           => (int) $post->post_author,
				'emails'             => array( $autor ? $autor->user_email : '' ),
				'cpf'                => $autor ? (string) get_user_meta( $autor->ID, 'document', true ) : '',
				'qualidade'          => $qualidade,
			);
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
			$post  = get_post( $id );
			$autor = ( $post && $post->post_author ) ? get_userdata( (int) $post->post_author ) : null;
			$nome  = trim( (string) get_post_meta( $id, 'responsavel', true ) );

			$saida[ $id ] = array(
				'responsavel' => '' !== $nome ? $nome : ( $autor ? $autor->display_name : '' ),
				'email'       => $autor ? $autor->user_email : '',
				'telefone'    => $autor ? (string) get_user_meta( $autor->ID, 'phone', true ) : '',
				'cpf'         => $autor ? (string) get_user_meta( $autor->ID, 'document', true ) : '',
				'cargo'       => $autor ? trim( (string) get_user_meta( $autor->ID, 'role', true ) ) : '',
				'genero'      => '',
				'raca_cor'    => '',
			);
		}
		return $saida;
	}
}
