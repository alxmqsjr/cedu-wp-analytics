<?php
/**
 * Ponto de entrada: registra os ganchos do plugin.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Admin;
use CeduWPA\Campanhas\Indice;
use CeduWPA\Exportacao\Exportador;
use CeduWPA\Fontes\Wporg;

/**
 * Inicialização do plugin.
 */
final class Plugin {

	/**
	 * Capacidade exigida em todo o plugin.
	 */
	const CAPACIDADE = 'manage_options';

	/**
	 * Registra os ganchos.
	 *
	 * @return void
	 */
	public static function iniciar(): void {
		add_action( 'rest_api_init', array( Rest::class, 'registrar_rotas' ) );
		add_action( Instalador::EVENTO_LIMPEZA, array( Exportador::class, 'limpar' ) );
		add_action( Instalador::EVENTO_DIARIO, array( Instalador::class, 'distribuir' ) );
		add_action( 'cedu_wpa_tarefa_wporg', array( Wporg::class, 'atualizar' ) );
		add_action( 'cedu_wpa_tarefa_indice', array( Indice::class, 'reconstruir' ) );
		add_action( Indice::EVENTO, array( Indice::class, 'reconstruir' ) );
		Acessos::registrar();
		Relatorios::registrar();
		Dados_Pessoais::registrar();
		Fontes\Midia::registrar();
		Registros::registrar();
		add_action( 'cedu_wpa_tarefa_integridade', array( Fontes\Integridade::class, 'verificar' ) );
		add_action( Instalador::EVENTO_DIARIO, array( Fontes\Wordfence::class, 'guardar_agregados' ) );
		add_action( Instalador::EVENTO_DIARIO, array( Registros::class, 'podar' ) );
		add_action( 'cedu_wpa_tarefa_google', array( Google\Coleta::class, 'diaria' ) );
		add_action( Google\Coleta::EVENTO_CARGA, array( Google\Coleta::class, 'carga' ) );
		add_action( 'cedu_wpa_tarefa_midia', array( Fontes\Midia::class, 'varrer_tudo' ) );

		// Perfil do site: fontes e regras específicas (CPTs, formulários, rótulos de edição).
		Perfis\Cemaden\Perfil::registrar();

		// Atualização pelo painel, a partir das tags do repositório no GitHub (vale também no cron).
		Atualizador::registrar();

		if ( is_admin() ) {
			add_action( 'admin_init', array( Instalador::class, 'atualizar_se_preciso' ) );
			add_action( 'admin_init', array( self::class, 'texto_privacidade' ) );
			Admin::registrar();
		}
	}

	/**
	 * Diz se o usuário atual pode usar o painel.
	 *
	 * @return bool
	 */
	public static function pode(): bool {
		return current_user_can( self::CAPACIDADE );
	}

	/**
	 * Sugestão de texto para a política de privacidade (Ferramentas → Privacidade).
	 *
	 * @return void
	 */
	public static function texto_privacidade(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$texto  = '<p>' . esc_html__( 'O CEdu WP Analytics é usado só por administradores. Ele registra cada exportação feita no painel (quem exportou, quando, qual lista, quais filtros e colunas e quantas linhas), para prestação de contas. Os arquivos exportados não ficam guardados no servidor: as partes temporárias são apagadas depois do download ou em até duas horas.', 'cedu-wp-analytics' ) . '</p>';
		$texto .= '<p>' . esc_html__( 'O plugin também guarda a data do último login de cada usuário (sem IP e sem histórico), para mostrar aos administradores quais contas estão ativas. A data é apagada quando o plugin é desinstalado.', 'cedu-wp-analytics' ) . '</p>';
		$texto .= '<p>' . esc_html__( 'Para estatísticas, o plugin conta por dia os logins com sucesso e com falha, os termos buscados no site e os endereços de páginas não encontradas. Essas contagens não guardam IP, navegador nem nome de usuário; termos de busca que parecem e-mail, CPF ou telefone são trocados por um marcador, e buscas e endereços são apagados depois de 24 meses.', 'cedu-wp-analytics' ) . '</p>';
		$texto .= '<p>' . esc_html__( 'Se configurado, o plugin lê relatórios agregados do Google Analytics 4 e do Google Search Console (totais por dia, páginas, origens, dispositivos, estados, cidades e consultas de busca) com uma conta de serviço só de leitura, e os guarda no banco do site. Nenhum dado de visitante individual é lido ou guardado; consultas que parecem e-mail, CPF ou telefone são trocadas por um marcador. A coleta de dados dos visitantes continua sendo feita pela tag do Google Analytics, sujeita ao consentimento de cookies.', 'cedu-wp-analytics' ) . '</p>';
		$texto .= '<p>' . esc_html__( 'Se configurado, o plugin lê uma vez por dia, da plataforma de cursos (Moodle), as matrículas e os certificados dos estudantes, para saber quais inscrições de campanha são de quem fez os cursos e quais são da mesma escola. E-mail e CPF são comparados por códigos, sem trafegar em texto; o plugin guarda o resultado da comparação de cada inscrição, os cursos dos usuários do portal que são estudantes e totais por turma e por escola, refeitos a cada leitura. As inscrições de campanha dos estudantes (edição, título e data) são enviadas à plataforma de cursos.', 'cedu-wp-analytics' ) . '</p>';
		wp_add_privacy_policy_content( 'CEdu WP Analytics', wp_kses_post( $texto ) );
	}
}
