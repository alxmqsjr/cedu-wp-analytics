<?php
/**
 * Fonte: respostas do WPForms "Queremos conhecer a sua Campanha!" (2025/26).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Fonte;
use CeduWPA\Geo\Municipios;

/**
 * Manifestações de campanha local, guardadas pelo complemento de banco do WPForms (tabela wpforms_db).
 */
final class Fonte_Wpforms extends Fonte {

	const FORMULARIO = 'Queremos conhecer a sua Campanha!';
	const EDICAO     = '2025/26';

	/**
	 * Nomes dos campos no formulário.
	 */
	const CAMPOS = array(
		'nome'        => 'Nome completo',
		'email'       => 'E-mail',
		'instituicao' => 'Instituição / Coletivo',
		'cidade'      => 'Cidade',
		'estado'      => 'Estado',
		'eixo'        => 'Em qual eixo/tema sua campanha se insere?',
		'etapa'       => 'Em que momento está sua campanha?',
	);

	/** {@inheritDoc} */
	public function id(): string {
		return 'wpforms';
	}

	/** {@inheritDoc} */
	public function rotulo(): string {
		return __( 'Manifestações de interesse (WPForms, 2025/26)', 'cedu-wp-analytics' );
	}

	/**
	 * Tabela das respostas.
	 *
	 * @return string
	 */
	private function tabela(): string {
		global $wpdb;
		return $wpdb->prefix . 'wpforms_db';
	}

	/**
	 * Id do formulário, pelo título.
	 *
	 * @return int
	 */
	private function formulario(): int {
		$ids = get_posts(
			array(
				'post_type'      => 'wpforms',
				'post_status'    => 'any',
				'title'          => self::FORMULARIO,
				'fields'         => 'ids',
				'posts_per_page' => 1,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/** {@inheritDoc} */
	public function disponivel(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- verifica se a tabela do complemento existe.
		return $this->tabela() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->tabela() ) ) ) && $this->formulario() > 0;
	}

	/**
	 * Respostas, com os campos já decodificados.
	 *
	 * @param int[] $ids Restringe a estes ids (vazio: todas).
	 * @return array<int,array>
	 */
	private function respostas( array $ids = array() ): array {
		global $wpdb;
		$formulario = $this->formulario();
		if ( $ids ) {
			$marcadores = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- tabela de outro plugin, sem API; marcadores montados acima.
			$linhas = $wpdb->get_results( $wpdb->prepare( "SELECT form_id, form_value, form_date FROM %i WHERE form_post_id = %d AND form_id IN ($marcadores)", array_merge( array( $this->tabela(), $formulario ), array_map( 'intval', $ids ) ) ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela de outro plugin, sem API.
			$linhas = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, form_value, form_date FROM %i WHERE form_post_id = %d ORDER BY form_id', $this->tabela(), $formulario ) );
		}

		$saida = array();
		foreach ( (array) $linhas as $linha ) {
			// O complemento guarda um array serializado; classes nunca são instanciadas.
			$valores = is_serialized( $linha->form_value ) ? @unserialize( $linha->form_value, array( 'allowed_classes' => false ) ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- leitura segura, sem objetos.
			$campos  = array();
			foreach ( self::CAMPOS as $chave => $rotulo ) {
				$campos[ $chave ] = is_array( $valores ) ? trim( (string) ( $valores[ $rotulo ] ?? '' ) ) : '';
			}
			$campos['data']                 = (string) $linha->form_date;
			$saida[ (int) $linha->form_id ] = $campos;
		}
		return $saida;
	}

	/** {@inheritDoc} */
	public function registros(): iterable {
		foreach ( $this->respostas() as $id => $r ) {
			$uf      = Municipios::uf( $r['estado'] );
			$local   = $uf ? Municipios::localizar( $r['cidade'], $uf ) : null;
			$usuario = is_email( $r['email'] ) ? get_user_by( 'email', $r['email'] ) : false;

			yield array(
				'fonte_id'         => $id,
				'tipo_registro'    => 'interesse',
				'edicao'           => self::EDICAO,
				'data_envio'       => $r['data'],
				'instituicao_nome' => $r['instituicao'],
				'eixos'            => Perfil::eixos( $r['eixo'] ),
				'etapa'            => $r['etapa'],
				'uf'               => $uf,
				'municipio'        => $local ? $local['nome'] : $r['cidade'],
				'municipio_ibge'   => $local ? $local['ibge'] : null,
				'local_origem'     => $uf ? 'proprio' : null,
				'usuario_id'       => $usuario ? $usuario->ID : null,
				'emails'           => array( $r['email'] ),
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
		$saida = array();
		foreach ( $this->respostas( $ids ) as $id => $r ) {
			$saida[ $id ] = array(
				'responsavel' => $r['nome'],
				'email'       => $r['email'],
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
		unset( $id );
		return '';
	}
}
