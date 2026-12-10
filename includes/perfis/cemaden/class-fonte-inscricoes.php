<?php
/**
 * Fonte: CPT inscricoes (campanha 2025/26).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Fonte;
use CeduWPA\Geo\Municipios;

/**
 * Inscrições de campanha vindas do formulário de 2025/26 (plugin cedu-inscricoes-campanhas).
 *
 * A data de envio é a meta submitted_at; o post_date é a data da importação.
 */
final class Fonte_Inscricoes extends Fonte {

	/** {@inheritDoc} */
	public function id(): string {
		return 'inscricoes';
	}

	/** {@inheritDoc} */
	public function rotulo(): string {
		return __( 'Inscrições de campanha (2025/26)', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function disponivel(): bool {
		return post_type_exists( 'inscricoes' );
	}

	/** {@inheritDoc} */
	public function registros(): iterable {
		$ids = get_posts(
			array(
				'post_type'      => 'inscricoes',
				'post_status'    => array( 'publish', 'private', 'pending', 'draft', 'future' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		update_meta_cache( 'post', $ids );
		update_object_term_cache( $ids, 'inscricoes' );

		foreach ( $ids as $id ) {
			$post    = get_post( $id );
			$m       = static function ( $chave ) use ( $id ) {
				return trim( (string) get_post_meta( $id, $chave, true ) );
			};
			$edicoes = wp_list_pluck( (array) get_the_terms( $id, 'edicao_inscricao' ), 'name' );
			$premios = wp_list_pluck( (array) get_the_terms( $id, 'status_inscricao' ), 'name' );
			sort( $premios );

			$uf    = Municipios::uf( $m( 'estado' ) );
			$local = $uf ? Municipios::localizar( $m( 'municipio' ), $uf ) : null;

			$casou = Instituicoes::casar( $m( 'inep' ), $m( 'cnpjNumero' ), $m( 'nomeInstituicao' ), $local ? $local['ibge'] : null );
			$inst  = $casou ? Instituicoes::get( $casou[0] ) : null;

			$qualidade = array();
			if ( 'Sim' === $m( 'redeCemadenEducacao' ) && ! $inst ) {
				$qualidade[] = 'rede_sem_instituicao';
			}

			$enviado = (int) $m( 'submitted_at' );
			$imagens = 0;
			for ( $i = 1; $i <= 5; $i++ ) {
				if ( '' !== $m( 'imagem_' . $i . '_publica' ) ) {
					++$imagens;
				}
			}

			yield array(
				'fonte_id'           => $id,
				'tipo_registro'      => 'campanha',
				'edicao'             => $edicoes ? Perfil::edicao( (string) reset( $edicoes ) ) : null,
				'data_envio'         => $enviado ? wp_date( 'Y-m-d H:i:s', $enviado ) : $post->post_date,
				'titulo'             => $post->post_title,
				'status_post'        => $post->post_status,
				'premiacao'          => implode( ', ', $premios ),
				'categoria'          => $m( 'categoria' ),
				'eixos'              => implode( ' | ', Perfil::lista( get_post_meta( $id, 'eixosTematicos', true ) ) ),
				'tipo_proponente'    => Perfil::proponente( $m( 'tipoProponente' ) ),
				'instituicao_id'     => $inst ? $inst['id'] : null,
				'instituicao_nome'   => $m( 'nomeInstituicao' ),
				'instituicao_metodo' => $casou ? $casou[1] : null,
				'uf'                 => $uf,
				'municipio'          => $local ? $local['nome'] : $m( 'municipio' ),
				'municipio_ibge'     => $local ? $local['ibge'] : null,
				'local_origem'       => $uf ? 'proprio' : null,
				'rede'               => $m( 'redeCemadenEducacao' ),
				'pontuacao'          => '' !== $m( 'pontuacao' ) ? (float) $m( 'pontuacao' ) : null,
				'n_imagens'          => $imagens,
				'autor_id'           => (int) $post->post_author,
				'emails'             => array( $m( 'email' ), $m( 'emailInstitucional' ) ),
				'cpf'                => $m( 'cpf' ),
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
			$m     = static function ( $chave ) use ( $id ) {
				return trim( (string) get_post_meta( $id, $chave, true ) );
			};
			$nome  = '' !== $m( 'nomeSocial' ) ? $m( 'nomeSocial' ) : $m( 'nomeCompleto' );
			$cargo = $m( 'cargoFuncao' );
			if ( 'Outros' === $cargo && '' !== $m( 'cargoFuncaoOutro' ) ) {
				$cargo = $m( 'cargoFuncaoOutro' );
			}
			$saida[ $id ] = array(
				'responsavel' => $nome,
				'email'       => $m( 'email' ),
				'telefone'    => $m( 'telefone' ),
				'cpf'         => $m( 'cpf' ),
				'cargo'       => $cargo,
				'genero'      => $m( 'identidadeGenero' ),
				'raca_cor'    => $m( 'racaCor' ),
			);
		}
		return $saida;
	}
}
