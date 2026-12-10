<?php
/**
 * Módulo: Usuários.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Acessos;
use CeduWPA\Admin\Visao;
use CeduWPA\Campanhas\Indice;
use CeduWPA\Fontes\Usuarios as Fonte_Usuarios;
use CeduWPA\Formato;
use CeduWPA\Geo\Mapa;
use CeduWPA\Listas\Lista_Usuarios;

/**
 * Cadastro, acesso, perfil e localização dos usuários, e o funil do cadastro até a primeira campanha.
 */
final class Usuarios extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'usuarios';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Usuários', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Quem se cadastra, de onde, com qual papel e cargo, quem continua entrando e quantos chegam a enviar uma campanha.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Usuarios() );
	}

	/**
	 * Conta valores e devolve itens para Visao::barras, do maior para o menor.
	 *
	 * @param array  $valores Valores (um por ocorrência).
	 * @param string $vazio   Rótulo para valor vazio ('' ignora os vazios).
	 * @param int    $limite  Máximo de itens (0 = todos).
	 * @return array
	 */
	private static function contar( array $valores, string $vazio = '', int $limite = 0 ): array {
		$contagem = array();
		foreach ( $valores as $v ) {
			$v = (string) $v;
			if ( '' === $v ) {
				if ( '' === $vazio ) {
					continue;
				}
				$v = $vazio;
			}
			$contagem[ $v ] = ( $contagem[ $v ] ?? 0 ) + 1;
		}
		arsort( $contagem );
		if ( $limite ) {
			$contagem = array_slice( $contagem, 0, $limite, true );
		}
		$itens = array();
		foreach ( $contagem as $rotulo => $total ) {
			$itens[] = array(
				'rotulo' => (string) $rotulo,
				'valor'  => $total,
			);
		}
		return $itens;
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$usuarios = Fonte_Usuarios::linhas();
		$total    = count( $usuarios );
		$agora    = time();
		$rotulos  = Fonte_Usuarios::situacoes();

		$novos_30  = 0;
		$novos_12m = 0;
		$com_inst  = 0;
		$situacoes = array();
		$admins    = array();
		foreach ( $usuarios as $u ) {
			$idade = $agora - strtotime( $u['cadastro'] . ' UTC' );
			if ( $idade <= 30 * DAY_IN_SECONDS ) {
				++$novos_30;
			}
			if ( $idade <= YEAR_IN_SECONDS ) {
				++$novos_12m;
			}
			if ( $u['vinculos'] ) {
				++$com_inst;
			}
			$situacoes[] = $rotulos[ $u['situacao'] ];
			if ( $u['admin'] ) {
				$admins[] = $u;
			}
		}
		$com_2fa    = Fonte_Usuarios::com_2fa();
		$admins_2fa = count( array_intersect( array_column( $admins, 'id' ), $com_2fa ) );
		$contagem_s = array_count_values( array_column( $usuarios, 'situacao' ) );
		$desde      = Acessos::desde();

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Usuários', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $total ),
					/* translators: %s: quantidade. */
					'detalhe' => sprintf( __( '%s novos em 12 meses', 'cedu-wp-analytics' ), Formato::numero( $novos_12m ) ),
				),
				array(
					'rotulo' => __( 'Novos em 30 dias', 'cedu-wp-analytics' ),
					'valor'  => Formato::numero( $novos_30 ),
				),
				array(
					'rotulo'  => __( 'Com instituição', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $com_inst ),
					/* translators: %s: percentual. */
					'detalhe' => sprintf( __( '%s dos usuários', 'cedu-wp-analytics' ), Formato::numero( 100 * $com_inst / max( 1, $total ) ) . '%' ),
				),
				array(
					'rotulo'  => __( 'Entraram em 90 dias', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) ( $contagem_s[ Fonte_Usuarios::ATIVO_90 ] ?? 0 ) ),
					/* translators: %s: data. */
					'detalhe' => $desde ? sprintf( __( 'registro de login desde %s', 'cedu-wp-analytics' ), wp_date( 'd/m/Y', $desde ) ) : '',
				),
				array(
					'rotulo'  => __( 'Nunca entraram', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( (int) ( $contagem_s[ Fonte_Usuarios::NUNCA ] ?? 0 ) ),
					'detalhe' => __( 'aproximado: sem sessão registrada', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Administradores', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( count( $admins ) ),
					/* translators: %s: quantidade com 2FA. */
					'detalhe' => sprintf( __( '%s com segundo fator', 'cedu-wp-analytics' ), Formato::numero( $admins_2fa ) ),
					'tom'     => $admins_2fa < count( $admins ) ? 'aviso' : 'ok',
					'link'    => '#cwpa-administradores',
				),
			)
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->grafico_cadastros( $usuarios );
		Visao::abrir_cartao( __( 'Acesso', 'cedu-wp-analytics' ), __( 'Pela data do último login registrado. "Nunca entrou" é aproximado: a conta não tem nenhuma sessão guardada.', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $situacoes ) );
		Visao::fechar_cartao();
		echo '</div>';

		// Localização: cada usuário conta em cada instituição de que é autor.
		$ufs        = array();
		$municipios = array();
		$regioes    = array();
		$tipos      = array();
		foreach ( $usuarios as $u ) {
			foreach ( $u['vinculos'] as $v ) {
				if ( $v['uf'] ) {
					$ufs[ $v['uf'] ] = ( $ufs[ $v['uf'] ] ?? 0 ) + 1;
				}
				if ( $v['ibge'] ) {
					$municipios[ $v['ibge'] ] = ( $municipios[ $v['ibge'] ] ?? 0 ) + 1;
				}
				$regioes[] = (string) $v['regiao'];
				$tipos[]   = (string) $v['tipo'];
			}
		}
		$sem_local = __( '(sem local)', 'cedu-wp-analytics' );

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Onde estão os usuários', 'cedu-wp-analytics' ), __( 'Pelo local das instituições de que o usuário é autor. Quem tem mais de uma instituição conta em cada uma, então a soma pode passar do total.', 'cedu-wp-analytics' ) );
		Mapa::desenhar(
			$ufs,
			array_map(
				static function ( $ibge, $total ) {
					return array(
						'ibge'  => (int) $ibge,
						'total' => (int) $total,
					);
				},
				array_keys( $municipios ),
				$municipios
			),
			__( 'Mapa do Brasil com a quantidade de usuários por UF e por município', 'cedu-wp-analytics' )
		);
		Visao::fechar_cartao();
		echo '<div>';
		Visao::abrir_cartao( __( 'Por região', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $regioes, $sem_local ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Por tipo de instituição', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( $tipos, __( '(não informado)', 'cedu-wp-analytics' ) ) );
		Visao::fechar_cartao();
		echo '</div>';
		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';
		Visao::abrir_cartao( __( 'Cargo', 'cedu-wp-analytics' ), __( 'O cargo é digitado livremente no cadastro; o painel agrupa por palavras-chave. O texto original está na lista.', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( array_column( $usuarios, 'cargo_grupo' ), __( '(não informado)', 'cedu-wp-analytics' ) ) );
		Visao::fechar_cartao();
		Visao::abrir_cartao( __( 'Papel', 'cedu-wp-analytics' ) );
		Visao::barras( self::contar( array_column( $usuarios, 'papel' ) ) );
		Visao::fechar_cartao();
		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->funil( $usuarios );
		$this->administradores( $admins, $com_2fa );
		echo '</div>';

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}

	/**
	 * Novos cadastros por mês nos últimos 24 meses e por ano.
	 *
	 * @param array $usuarios Usuários.
	 * @return void
	 */
	private function grafico_cadastros( array $usuarios ): void {
		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		$meses   = array();
		$rotulos = array();
		for ( $i = 23; $i >= 0; $i-- ) {
			$mes                            = $base->modify( "-{$i} months" );
			$meses[ $mes->format( 'Y-m' ) ] = 0;
			$rotulos[]                      = $mes->format( 'm/Y' );
		}
		foreach ( $usuarios as $u ) {
			$chave = substr( (string) $u['cadastro'], 0, 7 );
			if ( isset( $meses[ $chave ] ) ) {
				++$meses[ $chave ];
			}
		}
		Visao::abrir_cartao( __( 'Novos cadastros por mês', 'cedu-wp-analytics' ), __( 'Últimos 24 meses. Contas criadas antes de 2023 têm a data da migração do sistema antigo.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'cadastros',
			__( 'Novos cadastros por mês', 'cedu-wp-analytics' ),
			'bar',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Cadastros', 'cedu-wp-analytics' ),
					'valores' => array_values( $meses ),
				),
			)
		);
		Visao::fechar_cartao();
	}

	/**
	 * Funil do cadastro: conta criada, instituição cadastrada e publicada, login registrado, campanha enviada.
	 *
	 * @param array $usuarios Usuários.
	 * @return void
	 */
	private function funil( array $usuarios ): void {
		global $wpdb;

		// Campanhas por autor (ações) e por e-mail (todas as fontes), com a data do primeiro envio.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- tabela própria do plugin.
		$campanhas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT fonte, autor_id, email_hash, email2_hash, data_envio FROM %i WHERE tipo_registro = 'campanha'", Indice::tabela() ), ARRAY_A );
		$por_autor = array();
		$por_email = array();
		foreach ( $campanhas as $c ) {
			$data = (string) $c['data_envio'];
			if ( 'acao' === $c['fonte'] && $c['autor_id'] ) {
				$por_autor[ (int) $c['autor_id'] ] = isset( $por_autor[ (int) $c['autor_id'] ] ) ? min( $por_autor[ (int) $c['autor_id'] ], $data ) : $data;
			}
			foreach ( array( $c['email_hash'], $c['email2_hash'] ) as $h ) {
				if ( $h ) {
					$por_email[ $h ] = isset( $por_email[ $h ] ) ? min( $por_email[ $h ], $data ) : $data;
				}
			}
		}

		$etapas = array(
			'conta'       => 0,
			'instituicao' => 0,
			'publicada'   => 0,
			'login'       => 0,
			'campanha'    => 0,
		);
		$dias   = array();
		foreach ( $usuarios as $u ) {
			if ( $u['admin'] ) {
				continue;
			}
			++$etapas['conta'];
			if ( $u['vinculos'] ) {
				++$etapas['instituicao'];
			}
			if ( in_array( 'publish', array_column( $u['vinculos'], 'status' ), true ) ) {
				++$etapas['publicada'];
			}
			if ( $u['ultimo_login'] ) {
				++$etapas['login'];
			}
			$hash     = Indice::hash( (string) $u['email'] );
			$primeira = $por_autor[ $u['id'] ] ?? null;
			if ( $hash && isset( $por_email[ $hash ] ) ) {
				$primeira = $primeira ? min( $primeira, $por_email[ $hash ] ) : $por_email[ $hash ];
			}
			if ( $primeira ) {
				++$etapas['campanha'];
				// Só cadastros a partir de 2023: antes disso a data de cadastro é a da migração.
				if ( $u['cadastro'] >= '2023-01-01' && $primeira >= $u['cadastro'] ) {
					$dias[] = ( strtotime( $primeira ) - strtotime( $u['cadastro'] ) ) / DAY_IN_SECONDS;
				}
			}
		}

		$base   = max( 1, $etapas['conta'] );
		$rotulo = array(
			'conta'       => __( 'Contas (sem administradores)', 'cedu-wp-analytics' ),
			'instituicao' => __( 'Cadastraram instituição', 'cedu-wp-analytics' ),
			'publicada'   => __( 'Com instituição publicada', 'cedu-wp-analytics' ),
			'login'       => __( 'Com login registrado', 'cedu-wp-analytics' ),
			'campanha'    => __( 'Enviaram campanha', 'cedu-wp-analytics' ),
		);
		$itens  = array();
		foreach ( $etapas as $chave => $valor ) {
			$itens[] = array(
				'rotulo'  => $rotulo[ $chave ],
				'valor'   => $valor,
				'detalhe' => Formato::numero( $valor ) . ' (' . Formato::numero( 100 * $valor / $base ) . '%)',
			);
		}

		Visao::abrir_cartao( __( 'Do cadastro à campanha', 'cedu-wp-analytics' ), __( 'As etapas não são sequenciais: cada barra conta quem cumpre aquela condição. "Enviaram campanha" cruza o autor das ações e o e-mail das inscrições.', 'cedu-wp-analytics' ) );
		Visao::barras( $itens );
		if ( $dias ) {
			sort( $dias );
			$mediana = $dias[ (int) floor( count( $dias ) / 2 ) ];
			echo '<p class="cwpa-nota">';
			/* translators: 1: dias, 2: quantidade de usuários. */
			echo esc_html( sprintf( __( 'Tempo entre o cadastro e a primeira campanha: mediana de %1$s dias (%2$s usuários cadastrados desde 2023).', 'cedu-wp-analytics' ), Formato::numero( $mediana ), Formato::numero( count( $dias ) ) ) );
			echo '</p>';
		}
		Visao::fechar_cartao();
	}

	/**
	 * Tabela dos administradores, com último login e segundo fator.
	 *
	 * @param array $admins  Administradores.
	 * @param int[] $com_2fa Ids com 2FA.
	 * @return void
	 */
	private function administradores( array $admins, array $com_2fa ): void {
		Visao::abrir_cartao( __( 'Administradores', 'cedu-wp-analytics' ), __( 'Contas com acesso total ao site. Revise as que não são mais usadas e ative o segundo fator (Wordfence Login Security) em todas.', 'cedu-wp-analytics' ), 'cwpa-administradores' );
		echo '<div class="cwpa-rolagem"><table class="widefat striped"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Login', 'cedu-wp-analytics' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Cadastro', 'cedu-wp-analytics' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Último login', 'cedu-wp-analytics' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Segundo fator', 'cedu-wp-analytics' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $admins as $a ) {
			$tem = in_array( $a['id'], $com_2fa, true );
			echo '<tr><td><a href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $a['id'] ) ) . '">' . esc_html( $a['login'] ) . '</a></td>';
			echo '<td>' . esc_html( mysql2date( 'd/m/Y', $a['cadastro'] ) ) . '</td>';
			echo '<td>' . esc_html( $a['ultimo_login'] ? mysql2date( 'd/m/Y H:i', $a['ultimo_login'] ) : '—' ) . '</td>';
			echo '<td><span class="cwpa-selo cwpa-selo-' . ( $tem ? 'ok' : 'aviso' ) . '">' . esc_html( $tem ? __( 'Ativo', 'cedu-wp-analytics' ) : __( 'Não', 'cedu-wp-analytics' ) ) . '</span></td></tr>';
		}
		echo '</tbody></table></div>';
		Visao::fechar_cartao();
	}
}
