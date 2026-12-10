<?php
/**
 * Módulo: Acessos (GA4 e Search Console).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Formato;
use CeduWPA\Fotos;
use CeduWPA\Google\Cliente;
use CeduWPA\Google\Coleta;
use CeduWPA\Listas\Lista_Google;

/**
 * Lê só os agregados guardados pela coleta diária; nunca chama o Google ao abrir a página.
 */
final class Acessos extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'acessos';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Acessos ao site', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function titulo_menu(): string {
		return __( 'Acessos', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Visitas (Google Analytics 4) e presença nas buscas do Google (Search Console), com histórico guardado no próprio site.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array(
			new Lista_Google( 'acessos_paginas', 'ga4_pagina' ),
			new Lista_Google( 'google_consultas', 'gsc_consulta' ),
			new Lista_Google( 'google_paginas', 'gsc_pagina' ),
		);
	}

	/**
	 * Soma por chave de um tipo num intervalo de dias.
	 *
	 * @param string $tipo Tipo.
	 * @param string $de   Y-m-d.
	 * @param string $ate  Y-m-d.
	 * @return array<string,int>
	 */
	private static function somas( string $tipo, string $de, string $ate ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT chave, SUM(valor) total FROM %i WHERE tipo = %s AND dia BETWEEN %s AND %s GROUP BY chave ORDER BY total DESC', Fotos::tabela(), $tipo, $de, $ate ), ARRAY_A );
		$saida  = array();
		foreach ( $linhas as $l ) {
			$saida[ (string) $l['chave'] ] = (int) $l['total'];
		}
		return $saida;
	}

	/**
	 * Último dia com dados de um tipo.
	 *
	 * @param string $tipo Tipo.
	 * @return string Y-m-d ou vazio.
	 */
	private static function ultimo_dia( string $tipo ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(dia) FROM %i WHERE tipo = %s', Fotos::tabela(), $tipo ) );
	}

	/**
	 * Variação em texto ("+12%"), ou vazio.
	 *
	 * @param float $atual    Atual.
	 * @param float $anterior Anterior.
	 * @return string
	 */
	private static function variacao( float $atual, float $anterior ): string {
		if ( $anterior <= 0 ) {
			return '';
		}
		$p = 100 * ( $atual - $anterior ) / $anterior;
		/* translators: %s: variação percentual com sinal. */
		return sprintf( __( '%s%% sobre os 30 dias anteriores', 'cedu-wp-analytics' ), ( $p >= 0 ? '+' : '' ) . Formato::numero( $p ) );
	}

	/**
	 * Barras de um ranking.
	 *
	 * @param array<string,int> $somas  Chave => total.
	 * @param int               $limite Máximo.
	 * @param array             $nomes  Nomes para as chaves.
	 * @return array
	 */
	private static function barras( array $somas, int $limite = 12, array $nomes = array() ): array {
		unset( $somas[ Coleta::OUTROS ] );
		$saida = array();
		foreach ( array_slice( $somas, 0, $limite, true ) as $chave => $total ) {
			$saida[] = array(
				'rotulo' => $nomes[ $chave ] ?? (string) $chave,
				'valor'  => $total,
			);
		}
		return $saida;
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$estado = Coleta::estado();
		$tem    = '' !== self::ultimo_dia( 'ga4_total' ) || '' !== self::ultimo_dia( 'gsc_total' );

		if ( ! Cliente::configurado() || ! $tem ) {
			$this->configuracao( $estado );
			if ( ! $tem ) {
				return;
			}
		}

		if ( '' !== self::ultimo_dia( 'ga4_total' ) ) {
			$this->ga4();
		}
		if ( '' !== self::ultimo_dia( 'gsc_total' ) ) {
			$this->gsc();
		}
		if ( Cliente::configurado() ) {
			$this->configuracao( $estado );
		}
	}

	/**
	 * Seção do GA4.
	 *
	 * @return void
	 */
	private function ga4(): void {
		$fim      = self::ultimo_dia( 'ga4_total' );
		$ini      = gmdate( 'Y-m-d', strtotime( $fim . ' -29 days' ) );
		$ant_fim  = gmdate( 'Y-m-d', strtotime( $ini . ' -1 day' ) );
		$ant_ini  = gmdate( 'Y-m-d', strtotime( $ant_fim . ' -29 days' ) );
		$atual    = self::somas( 'ga4_total', $ini, $fim );
		$anterior = self::somas( 'ga4_total', $ant_ini, $ant_fim );
		$meses    = self::somas( 'ga4_mes', gmdate( 'Y-m-01', strtotime( $fim ) ), $fim );

		echo '<h2 class="cwpa-secao">' . esc_html__( 'Visitas (Google Analytics 4)', 'cedu-wp-analytics' ) . '</h2>';
		echo '<p class="cwpa-nota">' . esc_html(
			sprintf(
				/* translators: 1: data inicial, 2: data final. */
				__( 'Últimos 30 dias com dados: %1$s a %2$s. O GA4 só conta quem aceitou os cookies de estatística no aviso de privacidade; os números ficam abaixo das visitas reais.', 'cedu-wp-analytics' ),
				mysql2date( 'd/m/Y', $ini ),
				mysql2date( 'd/m/Y', $fim )
			)
		) . '</p>';

		$sessoes = (int) ( $atual['sessoes'] ?? 0 );
		$eng     = (int) ( $atual['engajadas'] ?? 0 );
		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Sessões', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $sessoes ),
					'detalhe' => self::variacao( $sessoes, (float) ( $anterior['sessoes'] ?? 0 ) ),
				),
				array(
					'rotulo'  => __( 'Visualizações de página', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) ( $atual['visualizacoes'] ?? 0 ) ),
					'detalhe' => self::variacao( (float) ( $atual['visualizacoes'] ?? 0 ), (float) ( $anterior['visualizacoes'] ?? 0 ) ),
				),
				array(
					'rotulo'  => __( 'Sessões engajadas', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $sessoes ? 100 * $eng / $sessoes : 0 ) . '%',
					'detalhe' => __( 'mais de 10 s, 2 páginas ou uma conversão', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Usuários no mês', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) ( $meses['usuarios'] ?? 0 ) ),
					/* translators: %s: mês. */
					'detalhe' => sprintf( __( 'em %s, sem repetir quem voltou', 'cedu-wp-analytics' ), wp_date( 'm/Y', strtotime( $fim ) ) ),
				),
			)
		);

		// Sessões por dia (90 dias) e usuários por mês (14 meses).
		global $wpdb;
		$de90  = gmdate( 'Y-m-d', strtotime( $fim . ' -89 days' ) );
		$dias  = array();
		$fim_t = strtotime( $fim );
		for ( $t = strtotime( $de90 ); $t <= $fim_t; $t += DAY_IN_SECONDS ) {
			$dias[ gmdate( 'Y-m-d', $t ) ] = 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT dia, valor FROM %i WHERE tipo = 'ga4_total' AND chave = 'sessoes' AND dia BETWEEN %s AND %s", Fotos::tabela(), $de90, $fim ), ARRAY_A ) as $l ) {
			$dias[ $l['dia'] ] = (int) $l['valor'];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$mensal = (array) $wpdb->get_results( $wpdb->prepare( "SELECT dia, valor FROM %i WHERE tipo = 'ga4_mes' AND chave = 'usuarios' ORDER BY dia", Fotos::tabela() ), ARRAY_A );

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Sessões por dia', 'cedu-wp-analytics' ), __( 'Últimos 90 dias com dados.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'acessos-dias',
			__( 'Sessões por dia', 'cedu-wp-analytics' ),
			'line',
			array_map(
				static function ( $d ) {
					return mysql2date( 'd/m', $d );
				},
				array_keys( $dias )
			),
			array(
				array(
					'rotulo'  => __( 'Sessões', 'cedu-wp-analytics' ),
					'valores' => array_values( $dias ),
				),
			)
		);
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Usuários por mês', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'acessos-meses',
			__( 'Usuários por mês', 'cedu-wp-analytics' ),
			'bar',
			array_map(
				static function ( $l ) {
					return mysql2date( 'm/Y', $l['dia'] );
				},
				$mensal
			),
			array(
				array(
					'rotulo'  => __( 'Usuários', 'cedu-wp-analytics' ),
					'valores' => array_map( 'intval', array_column( $mensal, 'valor' ) ),
				),
			)
		);
		Visao::fechar_cartao();

		$canais  = array(
			'Organic Search' => __( 'Busca orgânica', 'cedu-wp-analytics' ),
			'Direct'         => __( 'Direto', 'cedu-wp-analytics' ),
			'Referral'       => __( 'Outros sites', 'cedu-wp-analytics' ),
			'Organic Social' => __( 'Redes sociais', 'cedu-wp-analytics' ),
			'Email'          => __( 'E-mail', 'cedu-wp-analytics' ),
			'Paid Search'    => __( 'Busca paga', 'cedu-wp-analytics' ),
			'Unassigned'     => __( 'Não atribuído', 'cedu-wp-analytics' ),
			'Organic Video'  => __( 'Vídeo', 'cedu-wp-analytics' ),
		);
		$disp    = array(
			'desktop' => __( 'Computador', 'cedu-wp-analytics' ),
			'mobile'  => __( 'Celular', 'cedu-wp-analytics' ),
			'tablet'  => __( 'Tablet', 'cedu-wp-analytics' ),
		);
		$cartoes = array(
			array( __( 'De onde vêm (canal)', 'cedu-wp-analytics' ), self::barras( self::somas( 'ga4_canal', $ini, $fim ), 10, $canais ) ),
			array( __( 'Sites e buscadores de origem', 'cedu-wp-analytics' ), self::barras( self::somas( 'ga4_origem', $ini, $fim ) ) ),
			array( __( 'Dispositivo', 'cedu-wp-analytics' ), self::barras( self::somas( 'ga4_dispositivo', $ini, $fim ), 5, $disp ) ),
			array( __( 'Estados', 'cedu-wp-analytics' ), self::barras( self::somas( 'ga4_estado', $ini, $fim ), 15 ) ),
			array( __( 'Cidades', 'cedu-wp-analytics' ), self::barras( self::somas( 'ga4_cidade', $ini, $fim ), 15 ) ),
			array( __( 'Países', 'cedu-wp-analytics' ), self::barras( self::somas( 'ga4_pais', $ini, $fim ), 10 ) ),
		);
		foreach ( $cartoes as list( $titulo, $barras ) ) {
			Visao::abrir_cartao( $titulo, __( 'Sessões nos últimos 30 dias.', 'cedu-wp-analytics' ) );
			Visao::barras( $barras );
			Visao::fechar_cartao();
		}
		echo '</div>';

		$this->lista( 'acessos_paginas', $fim );
	}

	/**
	 * Seção do Search Console.
	 *
	 * @return void
	 */
	private function gsc(): void {
		$fim      = self::ultimo_dia( 'gsc_total' );
		$ini      = gmdate( 'Y-m-d', strtotime( $fim . ' -29 days' ) );
		$ant_fim  = gmdate( 'Y-m-d', strtotime( $ini . ' -1 day' ) );
		$ant_ini  = gmdate( 'Y-m-d', strtotime( $ant_fim . ' -29 days' ) );
		$atual    = self::somas( 'gsc_total', $ini, $fim );
		$anterior = self::somas( 'gsc_total', $ant_ini, $ant_fim );
		$cliques  = (int) ( $atual['cliques'] ?? 0 );
		$imp      = (int) ( $atual['impressoes'] ?? 0 );
		$pos      = $imp ? ( $atual['posicao_x_imp'] ?? 0 ) / 100 / $imp : 0;
		$imp_ant  = (int) ( $anterior['impressoes'] ?? 0 );
		$pos_ant  = $imp_ant ? ( $anterior['posicao_x_imp'] ?? 0 ) / 100 / $imp_ant : 0;

		echo '<h2 class="cwpa-secao">' . esc_html__( 'Buscas no Google (Search Console)', 'cedu-wp-analytics' ) . '</h2>';
		echo '<p class="cwpa-nota">' . esc_html(
			sprintf(
				/* translators: 1: data inicial, 2: data final. */
				__( 'Últimos 30 dias com dados: %1$s a %2$s. O Search Console chega com dois ou três dias de atraso e omite consultas raras, por privacidade.', 'cedu-wp-analytics' ),
				mysql2date( 'd/m/Y', $ini ),
				mysql2date( 'd/m/Y', $fim )
			)
		) . '</p>';

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Cliques', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $cliques ),
					'detalhe' => self::variacao( $cliques, (float) ( $anterior['cliques'] ?? 0 ) ),
				),
				array(
					'rotulo'  => __( 'Impressões', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $imp ),
					'detalhe' => self::variacao( $imp, $imp_ant ),
				),
				array(
					'rotulo'  => __( 'CTR', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $imp ? 100 * $cliques / $imp : 0, 1 ) . '%',
					'detalhe' => __( 'cliques ÷ impressões', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Posição média', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $pos, 1 ),
					/* translators: %s: posição anterior. */
					'detalhe' => $pos_ant ? sprintf( __( 'antes: %s (menor é melhor)', 'cedu-wp-analytics' ), Formato::numero( $pos_ant, 1 ) ) : __( 'menor é melhor', 'cedu-wp-analytics' ),
				),
			)
		);

		// Oportunidades: muitas impressões, CTR baixo, posição entre 5 e 20.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$ops = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT chave, SUM(IF(tipo = 'gsc_consulta', valor, 0)) cliques, SUM(IF(tipo = 'gsc_consulta_imp', valor, 0)) imp, SUM(IF(tipo = 'gsc_consulta_pos', valor, 0)) pos
				FROM %i WHERE tipo IN ('gsc_consulta','gsc_consulta_imp','gsc_consulta_pos') AND dia BETWEEN %s AND %s AND chave <> %s
				GROUP BY chave HAVING imp >= 50 AND pos / 100 / imp BETWEEN 4 AND 20 AND cliques / imp < 0.03 ORDER BY imp DESC LIMIT 12",
				Fotos::tabela(),
				gmdate( 'Y-m-d', strtotime( $fim . ' -89 days' ) ),
				$fim,
				Coleta::OUTROS
			),
			ARRAY_A
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Consultas com mais cliques', 'cedu-wp-analytics' ), __( 'Últimos 30 dias.', 'cedu-wp-analytics' ) );
		Visao::barras( self::barras( self::somas( 'gsc_consulta', $ini, $fim ) ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Oportunidades', 'cedu-wp-analytics' ), __( 'Últimos 90 dias: consultas que mostram o site muitas vezes, entre a 4ª e a 20ª posição, mas quase não recebem cliques. Melhorar o título e a descrição dessas páginas costuma dar resultado.', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $l ) {
					return array(
						'rotulo'  => (string) $l['chave'],
						'valor'   => (int) $l['imp'],
						/* translators: 1: impressões, 2: posição. */
						'detalhe' => sprintf( __( '%1$s impr. · pos. %2$s', 'cedu-wp-analytics' ), Formato::numero( (int) $l['imp'] ), Formato::numero( $l['pos'] / 100 / max( 1, (int) $l['imp'] ), 1 ) ),
					);
				},
				$ops
			)
		);
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Páginas com mais cliques', 'cedu-wp-analytics' ), __( 'Últimos 30 dias.', 'cedu-wp-analytics' ) );
		Visao::barras( self::barras( self::somas( 'gsc_pagina', $ini, $fim ) ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Cliques por dispositivo', 'cedu-wp-analytics' ), __( 'Últimos 30 dias.', 'cedu-wp-analytics' ) );
		Visao::barras(
			self::barras(
				self::somas( 'gsc_dispositivo', $ini, $fim ),
				5,
				array(
					'desktop' => __( 'Computador', 'cedu-wp-analytics' ),
					'mobile'  => __( 'Celular', 'cedu-wp-analytics' ),
					'tablet'  => __( 'Tablet', 'cedu-wp-analytics' ),
				)
			)
		);
		Visao::fechar_cartao();
		echo '</div>';

		$this->lista( 'google_consultas', $fim );
		$this->lista( 'google_paginas', $fim );
	}

	/**
	 * Mostra uma das listas, filtrada nos 90 dias até $fim.
	 *
	 * @param string $id  Id da lista.
	 * @param string $fim Último dia com dados.
	 * @return void
	 */
	private function lista( string $id, string $fim ): void {
		foreach ( $this->listas() as $lista ) {
			if ( $id === $lista->id() ) {
				Visao::lista(
					$lista,
					array(
						'de'  => gmdate( 'Y-m-d', strtotime( $fim . ' -89 days' ) ),
						'ate' => $fim,
					)
				);
			}
		}
	}

	/**
	 * Situação da configuração, da coleta e da carga; instruções quando falta algo.
	 *
	 * @param array $estado Estado da coleta.
	 * @return void
	 */
	private function configuracao( array $estado ): void {
		$ok = Cliente::configurado();
		Visao::abrir_cartao( __( 'Conexão com o Google', 'cedu-wp-analytics' ), __( 'O painel usa uma conta de serviço do Google Cloud, só com permissão de leitura. A chave fica num arquivo fora da pasta pública do site; o caminho e os ids ficam no wp-config.php. Nada disso vai para o banco.', 'cedu-wp-analytics' ) );

		$itens = array();
		foreach ( Cliente::diagnostico() as $d ) {
			$itens[] = array(
				'rotulo' => $d['rotulo'],
				'valor'  => $d['texto'],
				'estado' => $d['ok'] ? 'ok' : 'aviso',
			);
		}
		if ( $estado['ultima'] ) {
			$itens[] = array(
				'rotulo' => __( 'Última coleta', 'cedu-wp-analytics' ),
				'valor'  => wp_date( 'd/m/Y H:i', $estado['ultima'] ),
				'estado' => $estado['ultima'] > time() - 2 * DAY_IN_SECONDS ? 'ok' : 'aviso',
			);
		}
		if ( $ok ) {
			$itens[] = array(
				'rotulo' => __( 'Histórico', 'cedu-wp-analytics' ),
				/* translators: %s: mês. */
				'valor'  => $estado['carga_feita'] ? __( 'carregado (14 meses do GA4, 16 do Search Console)', 'cedu-wp-analytics' ) : ( '' !== $estado['carga'] ? sprintf( __( 'carregando; próximo mês: %s', 'cedu-wp-analytics' ), $estado['carga'] ) : __( 'ainda não carregado', 'cedu-wp-analytics' ) ),
				'estado' => $estado['carga_feita'] ? 'ok' : 'info',
			);
		}
		if ( $ok && ! empty( $estado['teste']['resultado'] ) ) {
			foreach ( (array) $estado['teste']['resultado'] as $fonte => $texto ) {
				$itens[] = array(
					/* translators: 1: fonte, 2: data e hora. */
					'rotulo' => sprintf( __( 'Teste %1$s (%2$s)', 'cedu-wp-analytics' ), $fonte, wp_date( 'd/m H:i', (int) $estado['teste']['quando'] ) ),
					'valor'  => (string) $texto,
					'estado' => __( 'conexão funcionando', 'cedu-wp-analytics' ) === $texto ? 'ok' : 'alerta',
				);
			}
		}
		foreach ( (array) $estado['erros'] as $erro ) {
			$itens[] = array(
				'rotulo' => __( 'Erro na coleta', 'cedu-wp-analytics' ),
				'valor'  => (string) $erro,
				'estado' => 'alerta',
			);
		}
		Visao::itens( $itens );

		if ( $ok ) {
			echo '<p class="cwpa-acao"><button type="button" class="button" data-cwpa-acao="google/testar">' . esc_html__( 'Testar conexão', 'cedu-wp-analytics' ) . '</button> ';
			echo '<button type="button" class="button button-primary" data-cwpa-acao="google/coletar">' . esc_html__( 'Coletar agora', 'cedu-wp-analytics' ) . '</button> <span class="cwpa-acao-status" role="status" aria-live="polite"></span></p>';
		} else {
			echo '<details class="cwpa-instrucoes" open><summary>' . esc_html__( 'Como configurar', 'cedu-wp-analytics' ) . '</summary><ol>';
			$passos = array(
				__( 'No Google Cloud Console, crie (ou escolha) um projeto e ative a "Google Analytics Data API" e a "Google Search Console API".', 'cedu-wp-analytics' ),
				__( 'Em IAM › Contas de serviço, crie uma conta de serviço sem papéis no projeto e gere uma chave do tipo JSON.', 'cedu-wp-analytics' ),
				__( 'No Google Analytics, em Administrador › Gerenciamento de acesso à propriedade, adicione o e-mail da conta de serviço com o papel Leitor.', 'cedu-wp-analytics' ),
				__( 'No Search Console, em Configurações › Usuários e permissões, adicione o mesmo e-mail com permissão Restrita.', 'cedu-wp-analytics' ),
				__( 'Envie o arquivo JSON para uma pasta do servidor FORA da pasta pública do site (por exemplo, a pasta acima de htdocs), com permissão de leitura só para o usuário do PHP.', 'cedu-wp-analytics' ),
				__( 'No wp-config.php, antes de "That\'s all, stop editing", acrescente as três constantes abaixo, com os seus valores.', 'cedu-wp-analytics' ),
			);
			foreach ( $passos as $p ) {
				echo '<li>' . esc_html( $p ) . '</li>';
			}
			echo '</ol><pre class="cwpa-codigo">' . esc_html( "define( 'CEDU_WPA_GOOGLE_KEY_FILE', '/caminho/fora/do/site/conta-de-servico.json' );\ndefine( 'CEDU_WPA_GA4_PROPERTY', '000000000' ); // id numérico da propriedade GA4\ndefine( 'CEDU_WPA_GSC_SITE', 'sc-domain:exemplo.gov.br' ); // ou https://exemplo.gov.br/" ) . '</pre>';
			echo '<p>' . esc_html__( 'Depois disso, esta página mostra o diagnóstico; a primeira coleta busca o histórico em segundo plano.', 'cedu-wp-analytics' ) . '</p></details>';
		}
		Visao::fechar_cartao();
	}
}
