<?php
/**
 * Módulo: Segurança.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Auditoria;
use CeduWPA\Fontes\Cron;
use CeduWPA\Fontes\Integridade;
use CeduWPA\Fontes\Usuarios as Fonte_Usuarios;
use CeduWPA\Fontes\Wordfence;
use CeduWPA\Formato;
use CeduWPA\Fotos;
use CeduWPA\Listas\Lista_Arquivos;

/**
 * Logins, bloqueios, arquivos e tarefas agendadas.
 */
final class Seguranca extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'seguranca';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Segurança', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Logins, bloqueios e arquivos que merecem conferência. O painel só lê: não bloqueia, não apaga e não corrige nada.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Arquivos() );
	}

	/**
	 * Mostra uma das listas do módulo.
	 *
	 * @param Seguranca $modulo   Módulo.
	 * @param string    $id       Id da lista.
	 * @param array     $iniciais Filtros iniciais.
	 * @return void
	 */
	private static function lista( Seguranca $modulo, string $id, array $iniciais = array() ): void {
		foreach ( $modulo->listas() as $lista ) {
			if ( $id === $lista->id() ) {
				Visao::lista( $lista, $iniciais );
			}
		}
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$arquivos  = Integridade::resultado();
		$achados   = $arquivos['achados'];
		$contar    = static function ( callable $teste ) use ( $achados ): int {
			return count( array_filter( $achados, $teste ) );
		};
		$nucleo    = $contar(
			static function ( $a ) {
				return 0 === strpos( $a['tipo'], 'nucleo_' );
			}
		);
		$uploads   = $contar(
			static function ( $a ) {
				return 0 === strpos( $a['tipo'], 'uploads_' ) && ! $a['protecao'];
			}
		);
		$suspeitos = $contar(
			static function ( $a ) {
				return $a['suspeito'];
			}
		);

		$admins    = get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
			)
		);
		$sem_2fa   = count( array_diff( array_map( 'intval', $admins ), Fonte_Usuarios::com_2fa() ) );
		$orfaos    = count(
			array_filter(
				Cron::eventos(),
				static function ( $e ) {
					return ! $e['tem_funcao'];
				}
			)
		);
		$logins_ok = (int) array_sum( array_column( Fotos::ranking( 'login_ok', 30 ), 'total' ) );
		$falhas    = (int) array_sum( array_column( Fotos::ranking( 'login_falha', 30 ), 'total' ) );

		$this->alertas( $arquivos, $nucleo, $uploads, $suspeitos, $sem_2fa, $orfaos );

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Logins em 30 dias', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $logins_ok ),
					/* translators: %s: falhas. */
					'detalhe' => sprintf( __( '%s tentativas com falha (registro próprio, sem IP)', 'cedu-wp-analytics' ), Formato::numero( $falhas ) ),
				),
				array(
					'rotulo'  => __( 'Administradores sem 2FA', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $sem_2fa ),
					/* translators: %s: total de administradores. */
					'detalhe' => sprintf( __( 'de %s administradores', 'cedu-wp-analytics' ), Formato::numero( count( $admins ) ) ),
					'tom'     => $sem_2fa ? 'aviso' : 'ok',
					'link'    => admin_url( 'admin.php?page=cedu-wpa-usuarios#cwpa-administradores' ),
				),
				array(
					'rotulo'  => __( 'Arquivos para conferir', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $nucleo + $uploads + $suspeitos ),
					/* translators: 1: núcleo, 2: uploads, 3: suspeitos. */
					'detalhe' => sprintf( __( 'núcleo %1$s · uploads %2$s · com funções de webshell %3$s', 'cedu-wp-analytics' ), Formato::numero( $nucleo ), Formato::numero( $uploads ), Formato::numero( $suspeitos ) ),
					'tom'     => $nucleo + $suspeitos > 0 ? 'alerta' : ( $uploads ? 'aviso' : 'ok' ),
					'link'    => '#lista-arquivos',
				),
				array(
					'rotulo'  => __( 'Tarefas agendadas sem função', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $orfaos ),
					'detalhe' => __( 'sobras de plugins removidos ou algo injetado', 'cedu-wp-analytics' ),
					'tom'     => $orfaos ? 'aviso' : 'ok',
					'link'    => Registro::url( 'ambiente', 'lista-cron' ),
				),
			)
		);

		$this->logins();
		if ( Wordfence::disponivel() ) {
			$this->wordfence();
		}
		$this->arquivos( $arquivos );
	}

	/**
	 * Lista de alertas no topo.
	 *
	 * @param array $arquivos  Resultado da verificação.
	 * @param int   $nucleo    Achados no núcleo.
	 * @param int   $uploads   Executáveis em uploads.
	 * @param int   $suspeitos Arquivos com funções de webshell.
	 * @param int   $sem_2fa   Administradores sem 2FA.
	 * @param int   $orfaos    Tarefas sem função.
	 * @return void
	 */
	private function alertas( array $arquivos, int $nucleo, int $uploads, int $suspeitos, int $sem_2fa, int $orfaos ): void {
		$alertas = array();
		if ( ! $arquivos['em'] || $arquivos['em'] < time() - 2 * DAY_IN_SECONDS ) {
			$alertas[] = array(
				'estado' => 'aviso',
				'texto'  => __( 'A verificação de arquivos não roda há mais de dois dias (ou nunca rodou). Use "Verificar agora" ou confira o WP-Cron.', 'cedu-wp-analytics' ),
				'link'   => '#cwpa-arquivos',
			);
		}
		if ( false === $arquivos['nucleo_ok'] && $nucleo ) {
			$alertas[] = array(
				'estado' => 'alerta',
				/* translators: %s: quantidade. */
				'texto'  => sprintf( __( '%s arquivos do núcleo do WordPress diferem da versão oficial ou não deveriam estar lá.', 'cedu-wp-analytics' ), Formato::numero( $nucleo ) ),
				'link'   => '#lista-arquivos',
			);
		}
		if ( $suspeitos ) {
			$alertas[] = array(
				'estado' => 'alerta',
				/* translators: %s: quantidade. */
				'texto'  => sprintf( __( '%s arquivos PHP têm funções típicas de webshell. Abra cada um antes de concluir algo.', 'cedu-wp-analytics' ), Formato::numero( $suspeitos ) ),
				'link'   => '#lista-arquivos',
			);
		}
		if ( $uploads ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: %s: quantidade. */
				'texto'  => sprintf( __( '%s arquivos executáveis ou de configuração do servidor na pasta de uploads (além dos index.php vazios).', 'cedu-wp-analytics' ), Formato::numero( $uploads ) ),
				'link'   => '#lista-arquivos',
			);
		}
		if ( $sem_2fa ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: %s: quantidade. */
				'texto'  => sprintf( _n( '%s administrador não usa o segundo fator de login.', '%s administradores não usam o segundo fator de login.', $sem_2fa, 'cedu-wp-analytics' ), Formato::numero( $sem_2fa ) ),
				'link'   => admin_url( 'admin.php?page=cedu-wpa-usuarios#cwpa-administradores' ),
			);
		}
		if ( $orfaos ) {
			$alertas[] = array(
				'estado' => 'aviso',
				/* translators: %s: quantidade. */
				'texto'  => sprintf( __( '%s tarefas agendadas apontam para funções que não existem.', 'cedu-wp-analytics' ), Formato::numero( $orfaos ) ),
				'link'   => Registro::url( 'ambiente', 'lista-cron' ),
			);
		}
		if ( ! Wordfence::ativo() && ! Auditoria::ativo() ) {
			$alertas[] = array(
				'estado' => 'aviso',
				'texto'  => __( 'Nem o Wordfence nem o WP Activity Log estão ativos: o painel mostra só os registros próprios (contagens de login, verificação de arquivos).', 'cedu-wp-analytics' ),
			);
		}
		Visao::abrir_cartao( __( 'Alertas', 'cedu-wp-analytics' ) );
		Visao::alertas( $alertas );
		Visao::fechar_cartao();
	}

	/**
	 * Logins por dia: registro próprio (contagem sem IP) e, se houver, o histórico guardado do Wordfence.
	 *
	 * @return void
	 */
	private function logins(): void {
		$dias    = array();
		$rotulos = array();
		for ( $i = 59; $i >= 0; $i-- ) {
			$d          = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$dias[ $d ] = array( 0, 0, 0 );
			$rotulos[]  = wp_date( 'd/m', time() - $i * DAY_IN_SECONDS );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria.
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT dia, tipo, chave, valor FROM %i WHERE tipo IN ('login_ok','login_falha','wf_login') AND dia >= %s", Fotos::tabela(), array_key_first( $dias ) ), ARRAY_A );
		foreach ( $linhas as $l ) {
			if ( ! isset( $dias[ $l['dia'] ] ) ) {
				continue;
			}
			if ( 'login_ok' === $l['tipo'] ) {
				$dias[ $l['dia'] ][0] = (int) $l['valor'];
			} elseif ( 'login_falha' === $l['tipo'] ) {
				$dias[ $l['dia'] ][1] = (int) $l['valor'];
			} elseif ( 'falha' === $l['chave'] ) {
				$dias[ $l['dia'] ][2] = (int) $l['valor'];
			}
		}
		Visao::abrir_cartao( __( 'Logins por dia', 'cedu-wp-analytics' ), __( 'Últimos 60 dias. "Com sucesso" e "com falha" são contagens próprias do painel, sem IP nem nome de usuário. "Falhas (Wordfence)" vem do histórico guardado a partir do registro do Wordfence, que só mantém poucos dias.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'seguranca-logins',
			__( 'Logins por dia', 'cedu-wp-analytics' ),
			'line',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Com sucesso', 'cedu-wp-analytics' ),
					'valores' => array_column( $dias, 0 ),
				),
				array(
					'rotulo'  => __( 'Com falha', 'cedu-wp-analytics' ),
					'valores' => array_column( $dias, 1 ),
				),
				array(
					'rotulo'  => __( 'Falhas (Wordfence)', 'cedu-wp-analytics' ),
					'valores' => array_column( $dias, 2 ),
				),
			)
		);
		Visao::fechar_cartao();
	}

	/**
	 * Usuários mais tentados, bloqueios e alertas abertos do Wordfence.
	 *
	 * @return void
	 */
	private function wordfence(): void {
		$tentados = Wordfence::mais_tentados();
		$bloq     = Wordfence::bloqueios();
		$abertos  = Wordfence::alertas_abertos();
		$tipos    = array(
			'brute'     => __( 'Força bruta no login', 'cedu-wp-analytics' ),
			'waf'       => __( 'Firewall (WAF)', 'cedu-wp-analytics' ),
			'badpost'   => __( 'POST sem navegador', 'cedu-wp-analytics' ),
			'blacklist' => __( 'Lista de IPs maliciosos', 'cedu-wp-analytics' ),
			'manual'    => __( 'Bloqueio manual', 'cedu-wp-analytics' ),
			'throttle'  => __( 'Excesso de requisições', 'cedu-wp-analytics' ),
		);

		echo '<h2 class="cwpa-secao">' . esc_html__( 'Wordfence', 'cedu-wp-analytics' ) . '</h2>';
		if ( ! Wordfence::ativo() ) {
			echo '<p class="cwpa-nota">' . esc_html__( 'O Wordfence não está ativo neste ambiente: os números abaixo são o que ficou nas tabelas dele.', 'cedu-wp-analytics' ) . '</p>';
		}
		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Nomes de usuário mais tentados', 'cedu-wp-analytics' ), __( 'Logins com falha guardados pelo Wordfence (poucos dias). Os marcados existem no site. "Apelido público" é o identificador que aparece no endereço da página de autor e na REST /wp/v2/users: os robôs o descobrem ali e tentam como login.', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $t ) {
					return array(
						'rotulo' => $t['nome'] . ( $t['existe'] ? ' ' . __( '(login existe)', 'cedu-wp-analytics' ) : ( $t['apelido'] ? ' ' . __( '(apelido público de um usuário)', 'cedu-wp-analytics' ) : '' ) ),
						'valor'  => $t['tentativas'],
					);
				},
				$tentados
			)
		);
		Visao::fechar_cartao();
		/* translators: %s: total. */
		Visao::abrir_cartao( sprintf( __( 'Bloqueios nos últimos 30 dias (%s)', 'cedu-wp-analytics' ), Formato::numero( $bloq['total'] ) ), __( 'Por motivo e por país de origem do IP.', 'cedu-wp-analytics' ) );
		Visao::barras(
			array_map(
				static function ( $l ) use ( $tipos ) {
					return array(
						'rotulo' => $tipos[ $l['chave'] ] ?? (string) $l['chave'],
						'valor'  => (int) $l['n'],
					);
				},
				$bloq['tipos']
			)
		);
		Visao::barras(
			array_map(
				static function ( $l ) {
					return array(
						'rotulo' => '' !== (string) $l['chave'] ? (string) $l['chave'] : '?',
						'valor'  => (int) $l['n'],
					);
				},
				$bloq['paises']
			)
		);
		Visao::fechar_cartao();
		echo '</div>';

		Visao::abrir_cartao( __( 'Alertas abertos da varredura do Wordfence', 'cedu-wp-analytics' ), __( 'Só o tipo e a quantidade; o detalhe fica no próprio Wordfence.', 'cedu-wp-analytics' ) );
		$itens = array();
		foreach ( $abertos as $a ) {
			$itens[] = array(
				'rotulo' => (string) $a['chave'],
				'valor'  => Formato::numero( (int) $a['n'] ),
				'estado' => (int) $a['gravidade'] >= 75 ? 'alerta' : 'aviso',
			);
		}
		if ( $itens ) {
			Visao::itens( $itens );
		} else {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhum alerta aberto.', 'cedu-wp-analytics' ) . '</p>';
		}
		Visao::fechar_cartao();
	}

	/**
	 * Situação da verificação de arquivos.
	 *
	 * @param array $r Resultado.
	 * @return void
	 */
	private function arquivos( array $r ): void {
		echo '<h2 id="cwpa-arquivos" class="cwpa-secao">' . esc_html__( 'Arquivos', 'cedu-wp-analytics' ) . '</h2>';
		Visao::abrir_cartao( __( 'Verificação de arquivos', 'cedu-wp-analytics' ), __( 'Compara o núcleo do WordPress com as somas oficiais do wordpress.org, procura arquivos executáveis em uploads e lista o PHP alterado nos últimos 30 dias em wp-content. Roda uma vez por dia; só lê.', 'cedu-wp-analytics' ) );
		$itens = array();
		if ( $r['em'] ) {
			$itens[] = array(
				'rotulo' => __( 'Última verificação', 'cedu-wp-analytics' ),
				/* translators: 1: data, 2: segundos. */
				'valor'  => sprintf( __( '%1$s (%2$s s)', 'cedu-wp-analytics' ), wp_date( 'd/m/Y H:i', $r['em'] ), (int) ( $r['tempos']['total'] ?? 0 ) ),
				'estado' => 'info',
			);
			$itens[] = array(
				'rotulo' => __( 'Núcleo do WordPress', 'cedu-wp-analytics' ),
				/* translators: %s: arquivos. */
				'valor'  => null === $r['nucleo_ok'] ? __( 'não verificado', 'cedu-wp-analytics' ) : ( $r['nucleo_ok'] ? sprintf( __( 'íntegro (%s arquivos conferidos)', 'cedu-wp-analytics' ), Formato::numero( $r['arquivos_nucleo'] ) ) : __( 'com diferenças', 'cedu-wp-analytics' ) ),
				'estado' => null === $r['nucleo_ok'] ? 'aviso' : ( $r['nucleo_ok'] ? 'ok' : 'alerta' ),
			);
		}
		foreach ( $r['erros'] as $erro ) {
			$itens[] = array(
				'rotulo' => __( 'Observação', 'cedu-wp-analytics' ),
				'valor'  => $erro,
				'estado' => 'info',
			);
		}
		if ( $itens ) {
			Visao::itens( $itens );
		}
		echo '<p class="cwpa-acao"><button type="button" class="button" data-cwpa-acao="seguranca/arquivos">' . esc_html__( 'Verificar agora', 'cedu-wp-analytics' ) . '</button> <span class="cwpa-acao-status" role="status" aria-live="polite"></span></p>';
		Visao::fechar_cartao();
		self::lista( $this, 'arquivos' );
	}
}
