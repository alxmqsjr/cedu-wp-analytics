<?php
/**
 * Textos traduzíveis usados pelo JavaScript.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Textos da interface montada no navegador.
 */
final class Textos {

	/**
	 * Textos indexados por chave.
	 *
	 * @return array<string,string>
	 */
	public static function js(): array {
		return array(
			'carregando'            => __( 'Carregando…', 'cedu-wp-analytics' ),
			'erro'                  => __( 'Não foi possível carregar os dados.', 'cedu-wp-analytics' ),
			'nenhum'                => __( 'Nenhum registro com estes filtros.', 'cedu-wp-analytics' ),
			'todos'                 => __( 'Todos', 'cedu-wp-analytics' ),
			'limpar'                => __( 'Limpar filtros', 'cedu-wp-analytics' ),
			'exportar'              => __( 'Exportar', 'cedu-wp-analytics' ),
			/* translators: 1: primeira linha, 2: última linha, 3: total. */
			'faixa'                 => __( '%1$s–%2$s de %3$s', 'cedu-wp-analytics' ),
			'anterior'              => __( 'Anterior', 'cedu-wp-analytics' ),
			'proxima'               => __( 'Próxima', 'cedu-wp-analytics' ),
			'por_pagina'            => __( 'Linhas por página', 'cedu-wp-analytics' ),
			'ordenar'               => __( 'Ordenar por esta coluna', 'cedu-wp-analytics' ),
			'sim'                   => __( 'Sim', 'cedu-wp-analytics' ),
			'nao'                   => __( 'Não', 'cedu-wp-analytics' ),
			'filtros'               => __( 'Filtros', 'cedu-wp-analytics' ),
			'exportar_titulo'       => __( 'Exportar lista', 'cedu-wp-analytics' ),
			'formato'               => __( 'Formato', 'cedu-wp-analytics' ),
			'xlsx'                  => __( 'XLSX (Excel), com aba de metadados', 'cedu-wp-analytics' ),
			'csv'                   => __( 'CSV (separado por ponto e vírgula), sem metadados', 'cedu-wp-analytics' ),
			'colunas'               => __( 'Colunas', 'cedu-wp-analytics' ),
			'marcar_todas'          => __( 'Marcar todas', 'cedu-wp-analytics' ),
			'desmarcar_todas'       => __( 'Desmarcar todas', 'cedu-wp-analytics' ),
			'pessoal'               => __( 'dado pessoal', 'cedu-wp-analytics' ),
			'sensivel'              => __( 'dado sensível', 'cedu-wp-analytics' ),
			'anonimizar'            => __( 'Exportar anonimizado (sem dados pessoais; identificadores viram códigos)', 'cedu-wp-analytics' ),
			'aviso_pessoais'        => __( 'Você marcou colunas com dados pessoais. A exportação fica registrada com essa informação.', 'cedu-wp-analytics' ),
			'filtros_aplicados'     => __( 'A exportação usa os filtros e a ordenação atuais da tabela.', 'cedu-wp-analytics' ),
			'gerar'                 => __( 'Gerar arquivo', 'cedu-wp-analytics' ),
			'cancelar'              => __( 'Cancelar', 'cedu-wp-analytics' ),
			'fechar'                => __( 'Fechar', 'cedu-wp-analytics' ),
			/* translators: 1: linhas processadas, 2: total. */
			'progresso'             => __( '%1$s de %2$s linhas', 'cedu-wp-analytics' ),
			'pronto'                => __( 'Arquivo pronto. O download deve começar sozinho.', 'cedu-wp-analytics' ),
			'baixar_de_novo'        => __( 'Baixar de novo', 'cedu-wp-analytics' ),
			'escolha_coluna'        => __( 'Escolha pelo menos uma coluna.', 'cedu-wp-analytics' ),
			'falhou'                => __( 'A exportação falhou:', 'cedu-wp-analytics' ),
			'consultando'           => __( 'Consultando o wordpress.org…', 'cedu-wp-analytics' ),
			'consultado'            => __( 'Consulta concluída.', 'cedu-wp-analytics' ),
			'reindexando'           => __( 'Refazendo o índice…', 'cedu-wp-analytics' ),
			'reindexado'            => __( 'Índice refeito.', 'cedu-wp-analytics' ),
			'varrendo'              => __( 'Varrendo a biblioteca de mídia (pode levar um minuto)…', 'cedu-wp-analytics' ),
			'varrido'               => __( 'Varredura concluída.', 'cedu-wp-analytics' ),
			'verificando'           => __( 'Verificando os arquivos (pode levar um minuto)…', 'cedu-wp-analytics' ),
			'verificado'            => __( 'Verificação concluída.', 'cedu-wp-analytics' ),
			'abrir_painel'          => __( 'Abrir em nova aba', 'cedu-wp-analytics' ),
			'relatorio'             => __( 'Relatório', 'cedu-wp-analytics' ),
			'ver_relatorios'        => __( 'ver relatórios salvos', 'cedu-wp-analytics' ),
			'salvar_como_relatorio' => __( 'Salvar como relatório', 'cedu-wp-analytics' ),
			'salvar_relatorio_nota' => __( 'Guarda os filtros e a ordem da tabela e as colunas, o formato e a anonimização escolhidos acima, para exportar de novo depois. Os dados não são guardados.', 'cedu-wp-analytics' ),
			'nome_relatorio'        => __( 'Nome', 'cedu-wp-analytics' ),
			'nome_relatorio_vazio'  => __( 'Dê um nome ao relatório.', 'cedu-wp-analytics' ),
			'salvar_relatorio'      => __( 'Salvar relatório', 'cedu-wp-analytics' ),
			'relatorio_salvo'       => __( 'Relatório salvo.', 'cedu-wp-analytics' ),
			'encurtando'            => __( 'Encurtando os IPs…', 'cedu-wp-analytics' ),
			'encurtado'             => __( 'IPs encurtados.', 'cedu-wp-analytics' ),
			'testando'              => __( 'Falando com o Google…', 'cedu-wp-analytics' ),
			'testado'               => __( 'Teste concluído.', 'cedu-wp-analytics' ),
			'coletando'             => __( 'Coletando os últimos dias (pode levar um minuto)…', 'cedu-wp-analytics' ),
			'coletado'              => __( 'Coleta concluída.', 'cedu-wp-analytics' ),
			'lendoMoodle'           => __( 'Lendo o Moodle…', 'cedu-wp-analytics' ),
			'lidoMoodle'            => __( 'Dados atualizados.', 'cedu-wp-analytics' ),
		);
	}
}
