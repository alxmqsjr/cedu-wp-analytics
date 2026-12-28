<?php
/**
 * Perfil do portal CEdu (Cemaden Educação): fontes de campanha e regras próprias.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Indice;
use CeduWPA\Plugin;
use CeduWPA\Rest;

/**
 * Tudo o que depende dos tipos de post, metas e formulários deste site fica nesta pasta.
 * O núcleo do plugin (listas, exportação, índice, mapa) não conhece nada daqui.
 *
 * Nada é gravado nos posts de origem: os rótulos e equivalências abaixo valem só dentro do painel.
 */
final class Perfil {

	/**
	 * Rótulo de edição usado no painel, pelo nome do termo de origem.
	 * A taxonomia edicao_inscricao chama a campanha 2025/26 de "2026".
	 */
	const ROTULOS_EDICAO = array(
		'2026' => '2025/26',
	);

	/**
	 * Tipo de proponente normalizado, pelos valores de origem.
	 */
	const PROPONENTES = array(
		'SCHOOL'                          => 'Escola de educação básica',
		'Escolas de Educação Básica'      => 'Escola de educação básica',
		'UNIVERSITY'                      => 'Instituição de ensino superior',
		'Instituições de Ensino Superior' => 'Instituição de ensino superior',
		'CIVIL_DEFENSE'                   => 'Órgão público / Defesa Civil',
		'Órgãos públicos'                 => 'Órgão público / Defesa Civil',
		'NGO'                             => 'Organização social / coletivo',
		'COLLECTIVE'                      => 'Organização social / coletivo',
		'RELIGIOUS'                       => 'Organização social / coletivo',
		'Organizações Sociais'            => 'Organização social / coletivo',
		'OTHER'                           => 'Outro',
	);

	/**
	 * Tipos de post cujo salvamento pede uma reindexação.
	 */
	const TIPOS_OBSERVADOS = array( 'acao', 'inscricoes', 'organizacao', 'flamingo_inbound' );

	/**
	 * Liga o perfil.
	 *
	 * @return void
	 */
	public static function registrar(): void {
		add_filter( 'cedu_wpa_fontes_campanha', array( self::class, 'fontes' ) );
		add_action( 'save_post', array( self::class, 'ao_salvar' ), 10, 2 );
		add_action( 'deleted_post', array( self::class, 'ao_salvar' ), 10, 2 );
		add_filter( 'cedu_wpa_usuario_extras', array( self::class, 'usuario' ), 10, 2 );
		add_filter( 'cedu_wpa_modulos', array( self::class, 'modulos' ) );
		add_filter( 'cedu_wpa_contadores_visualizacao', array( self::class, 'contadores' ) );
		add_filter( 'cedu_wpa_aviso_contadores', array( self::class, 'aviso_contadores' ) );
		add_filter( 'cedu_wpa_tipos_participantes', array( self::class, 'tipos_participantes' ) );
		add_filter( 'cedu_wpa_rotulo_tipo', array( self::class, 'rotulo_tipo' ), 10, 2 );
		add_action( Formacao::TAREFA, array( Formacao::class, 'diaria' ) );
		add_action( 'rest_api_init', array( self::class, 'rotas' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( Formacao::class, 'exportadores' ) );
		add_filter( 'cedu_wpa_sobre_trocas', array( self::class, 'trocas' ) );
	}

	/**
	 * Descrição da troca com o Moodle, na tela Sobre.
	 *
	 * @param array $textos Textos.
	 * @return array
	 */
	public static function trocas( array $textos ): array {
		$textos[] = __( 'Troca com o Moodle (opcional): uma vez por dia, este site lê os cursos e as matrículas da plataforma de cursos, compara com as inscrições de campanha e devolve os totais e as inscrições dos estudantes. E-mail e CPF são comparados por códigos, sem trafegar em texto. Detalhes em Formação, no cartão "Conexão com o Moodle".', 'cedu-wp-analytics' );
		return $textos;
	}

	/**
	 * POST /formacao/atualizar: lê o Moodle e refaz o cruzamento.
	 *
	 * @return void
	 */
	public static function rotas(): void {
		register_rest_route(
			Rest::ESPACO,
			'/formacao/atualizar',
			array(
				'methods'             => 'POST',
				'callback'            => array( Formacao::class, 'atualizar' ),
				'permission_callback' => array( Plugin::class, 'pode' ),
			)
		);
	}

	/**
	 * Grupos de cargo, na ordem em que são testados: a primeira palavra-chave que aparece decide.
	 * As chaves são comparadas sem acentos e em minúsculas.
	 */
	const CARGOS = array(
		'Teste ou desenvolvimento'                   => array( 'teste', 'tester', 'dev', 'desenvolvedor' ),
		'Defesa Civil'                               => array( 'defesa civil', 'protecao civil', 'bombeiro', 'comdec', 'compdec' ),
		'Direção ou gestão'                          => array( 'diretor', 'diretora', 'direcao', 'gestor', 'gestora', 'gestao', 'secretari', 'administrador', 'administracao', 'ceo' ),
		'Coordenação'                                => array( 'coordena', 'supervisor', 'supervisora', 'orientador', 'orientadora' ),
		'Professor(a)'                               => array( 'professor', 'docente', 'pedagog', 'prof', 'peb', 'pebii', 'monitor' ),
		'Estudante'                                  => array( 'estudante', 'aluno', 'aluna', 'discente', 'graduand', 'mestrand', 'doutorand', 'bolsista', 'estagiari' ),
		'Pesquisador(a)'                             => array( 'pesquisador', 'cientista', 'pos-doc' ),
		'Educador(a)'                                => array( 'educador', 'educadora', 'arte-educ' ),
		'Presidência ou liderança'                   => array( 'president', 'lider', 'fundador', 'voluntari', 'conselheir', 'pastor' ),
		'Técnico(a), analista ou outro profissional' => array( 'tecnic', 'analista', 'engenheir', 'geolog', 'biolog', 'geograf', 'meteorolog', 'assistente', 'assessor', 'agente administrativo', 'auxiliar', 'tesoureir', 'psicolog', 'enfermeir', 'arquitet', 'consultor', 'especialista', 'comunicacao' ),
	);

	/**
	 * Agrupa o cargo digitado livremente.
	 *
	 * @param string $cargo Cargo como digitado.
	 * @return string Grupo, "Outros" ou vazio.
	 */
	public static function grupo_cargo( string $cargo ): string {
		$texto = strtolower( remove_accents( trim( $cargo ) ) );
		if ( '' === $texto ) {
			return '';
		}
		foreach ( self::CARGOS as $grupo => $chaves ) {
			foreach ( $chaves as $chave ) {
				// "dev" e "teste" só valem como palavra inteira, para não pegar "desenvolvimento" ou "atestei".
				$regra = in_array( $chave, array( 'dev', 'teste', 'tester', 'prof', 'peb', 'pebii', 'ceo' ), true ) ? '/\b' . preg_quote( $chave, '/' ) . '\b/' : '/' . preg_quote( $chave, '/' ) . '/';
				if ( preg_match( $regra, $texto ) ) {
					return $grupo;
				}
			}
		}
		return 'Outros';
	}

	/**
	 * Dados do usuário que vêm deste site: cargo, contato, instituições (todas as de que ele é autor) e cursos no Moodle.
	 *
	 * @param array    $extras  Extras.
	 * @param \WP_User $usuario Usuário.
	 * @return array
	 */
	public static function usuario( array $extras, $usuario ): array {
		if ( ! $usuario instanceof \WP_User ) {
			return $extras;
		}
		$cargo    = trim( (string) get_user_meta( $usuario->ID, 'role', true ) );
		$vinculos = array();
		foreach ( Instituicoes::do_autor_todas( $usuario->ID ) as $inst ) {
			if ( 'trash' === $inst['status'] ) {
				continue;
			}
			$vinculos[] = array(
				'id'        => $inst['id'],
				'nome'      => $inst['nome'],
				'tipo'      => $inst['tipo'],
				'uf'        => $inst['uf'],
				'municipio' => $inst['municipio'],
				'ibge'      => $inst['ibge'],
				'regiao'    => $inst['regiao'],
				'status'    => $inst['status'],
			);
		}
		$formacao = Formacao::do_usuario( $usuario->ID );
		return array_merge(
			$extras,
			array(
				'cargo'        => $cargo,
				'cargo_grupo'  => self::grupo_cargo( $cargo ),
				'telefone'     => trim( (string) get_user_meta( $usuario->ID, 'phone', true ) ),
				'cpf'          => trim( (string) get_user_meta( $usuario->ID, 'document', true ) ),
				'vinculos'     => $vinculos,
				'cursos'       => $formacao['cursos'] ?? array(),
				'certificados' => $formacao['certificados'] ?? 0,
			)
		);
	}

	/**
	 * Acrescenta Acervo depois de Usuários e Instituições (a Rede) e Formação depois de Campanhas, se o tipo "organizacao" existir.
	 *
	 * @param array $modulos Módulos.
	 * @return array
	 */
	public static function modulos( array $modulos ): array {
		if ( ! post_type_exists( 'organizacao' ) ) {
			return $modulos;
		}
		$saida = array();
		foreach ( $modulos as $modulo ) {
			$saida[] = $modulo;
			if ( 'usuarios' === $modulo->slug() ) {
				$saida[] = new Modulo_Acervo();
			}
			if ( 'campanhas' === $modulo->slug() ) {
				$saida[] = new Modulo_Rede();
				$saida[] = new Modulo_Formacao();
			}
		}
		return $saida;
	}

	/**
	 * Contadores de visualização gravados por plugins deste site.
	 *
	 * @param array $contadores Contadores (meta_key => rótulo).
	 * @return array
	 */
	public static function contadores( array $contadores ): array {
		$contadores['_eael_post_view_count'] = __( 'Visualizações (Essential Addons)', 'cedu-wp-analytics' );
		$contadores['post_views_count']      = __( 'Visualizações (post_views_count)', 'cedu-wp-analytics' );
		return $contadores;
	}

	/**
	 * Tipos preenchidos pelos participantes da rede.
	 *
	 * @param string[] $tipos Tipos.
	 * @return string[]
	 */
	public static function tipos_participantes( array $tipos ): array {
		return array_merge( $tipos, array( 'organizacao', 'acao', 'inscricoes', 'atividade_da_rede' ) );
	}

	/**
	 * Inscrições e ações da rede também são campanhas: o nome deixa isso claro.
	 *
	 * @param string $rotulo Nome registrado.
	 * @param string $tipo   Tipo.
	 * @return string
	 */
	public static function rotulo_tipo( string $rotulo, string $tipo ): string {
		$nomes = array(
			'inscricoes' => __( 'Inscrições (campanhas)', 'cedu-wp-analytics' ),
			'acao'       => __( 'Ações/Iniciativas (campanhas)', 'cedu-wp-analytics' ),
		);
		return $nomes[ $tipo ] ?? $rotulo;
	}

	/**
	 * Aviso sobre os contadores deste site.
	 *
	 * @return string
	 */
	public static function aviso_contadores(): string {
		return __( 'Os contadores somam uma visita a cada abertura da página, sem separar robôs. Desde out/2026 o cache de página do servidor faz com que parte das visitas não seja contada: use os números para comparar conteúdos, não como audiência.', 'cedu-wp-analytics' );
	}

	/**
	 * Acrescenta as fontes deste site.
	 *
	 * @param array $fontes Fontes.
	 * @return array
	 */
	public static function fontes( array $fontes ): array {
		$fontes[] = new Fonte_Acao();
		$fontes[] = new Fonte_Inscricoes();
		$fontes[] = new Fonte_Flamingo();
		$fontes[] = new Fonte_Wpforms();
		return $fontes;
	}

	/**
	 * Agenda a reindexação quando um registro de origem muda.
	 *
	 * @param int           $post_id Id.
	 * @param \WP_Post|null $post    Post.
	 * @return void
	 */
	public static function ao_salvar( $post_id, $post = null ): void {
		if ( $post instanceof \WP_Post && in_array( $post->post_type, self::TIPOS_OBSERVADOS, true ) && ! wp_is_post_revision( $post ) ) {
			Indice::agendar();
		}
	}

	/**
	 * Rótulo da edição no painel.
	 *
	 * @param string $termo Nome do termo de origem.
	 * @return string
	 */
	public static function edicao( string $termo ): string {
		$termo = trim( $termo );
		return self::ROTULOS_EDICAO[ $termo ] ?? $termo;
	}

	/**
	 * Tipo de proponente normalizado.
	 *
	 * @param string $valor Valor de origem.
	 * @return string
	 */
	public static function proponente( string $valor ): string {
		$valor = trim( $valor );
		if ( '' === $valor ) {
			return '';
		}
		return self::PROPONENTES[ $valor ] ?? 'Outro';
	}

	/**
	 * Grafias diferentes do mesmo eixo nos formulários (o de interesse escreveu sem o artigo).
	 */
	const EIXOS_IGUAIS = array(
		'Quando a água invade: inundações, alagamentos e cotidiano do risco' => 'Quando a água invade: inundações, alagamentos e o cotidiano do risco',
	);

	/**
	 * Eixos temáticos num formato só ("A | B"): separa por quebra de linha ou "|" e tira o prefixo "Eixo 1.".
	 *
	 * Cada formulário grava de um jeito (lista, texto com quebras de linha, "Eixo 1. Nome").
	 *
	 * @param mixed $valor Valor da meta ou da resposta.
	 * @return string
	 */
	public static function eixos( $valor ): string {
		$eixos = array();
		foreach ( self::lista( $valor ) as $item ) {
			foreach ( preg_split( '/\s*(?:\R|\|)\s*/u', $item ) as $eixo ) {
				$eixo = trim( (string) preg_replace( '/^Eixo\s*\d+\s*[.:\x{2013}-]?\s*/iu', '', $eixo ) );
				$eixo = self::EIXOS_IGUAIS[ $eixo ] ?? $eixo;
				if ( '' !== $eixo ) {
					$eixos[ $eixo ] = $eixo;
				}
			}
		}
		return implode( ' | ', $eixos );
	}

	/**
	 * Lê um JSON ou array serializado e devolve uma lista de textos.
	 *
	 * @param mixed $valor Valor da meta.
	 * @return string[]
	 */
	public static function lista( $valor ): array {
		if ( is_string( $valor ) ) {
			$decodificado = json_decode( $valor, true );
			$valor        = is_array( $decodificado ) ? $decodificado : maybe_unserialize( $valor );
		}
		if ( ! is_array( $valor ) ) {
			return '' === trim( (string) $valor ) ? array() : array( trim( (string) $valor ) );
		}
		$saida = array();
		foreach ( $valor as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$saida[] = trim( (string) $item );
			}
		}
		return $saida;
	}
}
