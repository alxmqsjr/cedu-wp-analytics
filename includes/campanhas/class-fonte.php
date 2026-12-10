<?php
/**
 * Fonte de registros de campanha (adaptador).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Campanhas;

defined( 'ABSPATH' ) || exit;

/**
 * Cada fonte lê um tipo de dado do site (um CPT, um formulário) e devolve linhas no esquema normalizado.
 *
 * As fontes só leem: nada é gravado nos posts, metas ou tabelas de origem. Os dados pessoais não vão para
 * o índice; eles são lidos da origem na hora (pessoais()), só quando uma exportação pede essas colunas.
 *
 * Campos de uma linha normalizada (todos opcionais, exceto fonte_id e tipo_registro):
 *   fonte_id, tipo_registro (campanha|interesse|atividade_rede), edicao, edicao_ano, data_envio (Y-m-d H:i:s),
 *   titulo, status_post, premiacao, tipo_atividade, categoria, etapa, eixos, tipo_proponente,
 *   instituicao_id, instituicao_nome, instituicao_metodo, uf, municipio, municipio_ibge, local_origem,
 *   rede, pontuacao, n_imagens, tem_video, autor_id, usuario_id, emails (array de e-mails, só para o hash),
 *   cpf (só para o hash), qualidade (array de códigos).
 */
abstract class Fonte {

	/**
	 * Campos pessoais que as fontes podem devolver em pessoais().
	 */
	const CAMPOS_PESSOAIS = array( 'responsavel', 'email', 'telefone', 'cpf', 'cargo', 'genero', 'raca_cor' );

	/**
	 * Identificador curto (vai para a coluna "fonte" do índice).
	 *
	 * @return string
	 */
	abstract public function id(): string;

	/**
	 * Nome legível da fonte.
	 *
	 * @return string
	 */
	abstract public function rotulo(): string;

	/**
	 * Diz se a fonte existe neste site (plugin ativo, tipo de post registrado, tabela criada).
	 *
	 * @return bool
	 */
	abstract public function disponivel(): bool;

	/**
	 * Linhas normalizadas.
	 *
	 * @return iterable<array>
	 */
	abstract public function registros(): iterable;

	/**
	 * Dados pessoais dos registros pedidos, lidos da origem.
	 *
	 * @param int[] $ids Ids na origem.
	 * @return array<int,array<string,string>> Id => campo => valor.
	 */
	public function pessoais( array $ids ): array {
		unset( $ids );
		return array();
	}

	/**
	 * Endereço do registro no painel do WordPress.
	 *
	 * @param int $id Id na origem.
	 * @return string
	 */
	public function link( int $id ): string {
		return \CeduWPA\Formato::link_post( $id );
	}
}
