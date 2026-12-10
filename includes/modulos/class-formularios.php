<?php
/**
 * Módulo: Formulários.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Fontes\Formularios as Fonte;
use CeduWPA\Formato;
use CeduWPA\Listas\Lista_Mensagens;

/**
 * Mensagens recebidas, formulários que pararam de receber e e-mails que não saíram.
 */
final class Formularios extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'formularios';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Formulários', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Mensagens recebidas pelos formulários do site, formulários que pararam de receber e e-mails que não foram enviados.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Mensagens() );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$mensagens   = Fonte::mensagens();
		$formularios = Fonte::formularios( $mensagens );
		$falhas      = Fonte::falhas_email( 30 );
		$situacoes   = Fonte::situacoes();

		$agora    = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- comparação com datas locais gravadas pelos plugins.
		$dias_30  = wp_date( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$meses_12 = wp_date( 'Y-m-d H:i:s', time() - 365 * DAY_IN_SECONDS );
		$ult_30   = 0;
		$ult_12   = 0;
		$spam_12  = 0;
		$falhou   = 0;
		foreach ( $mensagens as $m ) {
			if ( $m['data'] >= $meses_12 ) {
				++$ult_12;
				$spam_12 += $situacoes['spam'] === $m['situacao'] ? 1 : 0;
				$falhou  += $situacoes['mail_failed'] === $m['situacao'] ? 1 : 0;
			}
			$ult_30 += $m['data'] >= $dias_30 ? 1 : 0;
		}
		$parados = array_filter(
			$formularios,
			static function ( $f ) use ( $agora ) {
				return '' === $f['ultima'] || $agora - strtotime( $f['ultima'] ) > Fonte::DIAS_PARADO * DAY_IN_SECONDS;
			}
		);

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Mensagens', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $ult_30 ),
					'detalhe' => __( 'nos últimos 30 dias', 'cedu-wp-analytics' ),
				),
				array(
					'rotulo'  => __( 'Mensagens em 12 meses', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $ult_12 ),
					/* translators: %s: quantidade de spam. */
					'detalhe' => sprintf( __( '%s marcadas como spam', 'cedu-wp-analytics' ), Formato::numero( $spam_12 ) ),
				),
				array(
					'rotulo'  => __( 'Formulários parados', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( count( $parados ) ),
					/* translators: 1: dias, 2: total de formulários. */
					'detalhe' => sprintf( __( 'sem mensagem há %1$s dias, de %2$s formulários', 'cedu-wp-analytics' ), Fonte::DIAS_PARADO, Formato::numero( count( $formularios ) ) ),
					'tom'     => $parados ? 'aviso' : 'ok',
				),
				array(
					'rotulo'  => __( 'E-mails que falharam', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $falhou + $falhas['total'] ),
					'detalhe' => Fonte::smtp() ? __( 'avisos de mensagem (12 meses) e erros do WP Mail SMTP (30 dias)', 'cedu-wp-analytics' ) : __( 'avisos de mensagem, 12 meses', 'cedu-wp-analytics' ),
					'tom'     => $falhou + $falhas['total'] > 0 ? 'alerta' : 'ok',
				),
			)
		);

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->grafico_mensal( $mensagens );

		Visao::abrir_cartao( __( 'Formulários', 'cedu-wp-analytics' ), __( 'Total de mensagens guardadas e a data da última. "Atenção" quando o formulário não recebe nada há mais de 90 dias: pode ter saído do ar, quebrado ou ficado sem uso.', 'cedu-wp-analytics' ) );
		$itens = array();
		foreach ( $formularios as $chave => $f ) {
			$itens[] = array(
				'rotulo' => $f['nome'] . ' (' . $f['origem'] . ')',
				'valor'  => $f['ultima']
					/* translators: 1: total de mensagens, 2: data da última. */
					? sprintf( __( '%1$s mensagens, última em %2$s', 'cedu-wp-analytics' ), Formato::numero( $f['total'] ), mysql2date( 'd/m/Y', $f['ultima'] ) )
					: __( 'nenhuma mensagem guardada', 'cedu-wp-analytics' ),
				'estado' => isset( $parados[ $chave ] ) ? 'aviso' : 'ok',
				'dica'   => '' === $f['ultima'] && 'Contact Form 7' === $f['origem'] ? __( 'Sem o Flamingo guardando as mensagens, o painel não vê o que chegou por e-mail.', 'cedu-wp-analytics' ) : '',
			);
		}
		if ( $itens ) {
			Visao::itens( $itens );
		} else {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhum formulário publicado.', 'cedu-wp-analytics' ) . '</p>';
		}
		Visao::fechar_cartao();
		echo '</div>';

		if ( Fonte::smtp() ) {
			Visao::abrir_cartao( __( 'Últimos erros de envio (WP Mail SMTP)', 'cedu-wp-analytics' ), __( 'Quando o site não consegue enviar um e-mail (aviso de formulário, cadastro, senha), o WP Mail SMTP registra o erro aqui.', 'cedu-wp-analytics' ) );
			if ( $falhas['ultimas'] ) {
				Visao::itens(
					array_map(
						static function ( $f ) {
							return array(
								'rotulo' => mysql2date( 'd/m/Y H:i', $f['data'] ),
								'valor'  => $f['texto'],
								'estado' => 'aviso',
							);
						},
						$falhas['ultimas']
					)
				);
			} else {
				echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhum erro de envio registrado.', 'cedu-wp-analytics' ) . '</p>';
			}
			echo '<p class="cwpa-acao"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=wp-mail-smtp-tools&tab=debug-events' ) ) . '">' . esc_html__( 'Abrir os eventos do WP Mail SMTP', 'cedu-wp-analytics' ) . '</a></p>';
			Visao::fechar_cartao();
		}

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
	}

	/**
	 * Mensagens por mês nos últimos 12 meses, por formulário (os quatro maiores e "outros").
	 *
	 * @param array $mensagens Mensagens.
	 * @return void
	 */
	private function grafico_mensal( array $mensagens ): void {
		$base    = new \DateTimeImmutable( 'first day of this month', wp_timezone() );
		$meses   = array();
		$rotulos = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$mes       = $base->modify( "-{$i} months" );
			$meses[]   = $mes->format( 'Y-m' );
			$rotulos[] = $mes->format( 'm/Y' );
		}
		$por_form = array();
		foreach ( $mensagens as $m ) {
			$mes = substr( $m['data'], 0, 7 );
			if ( in_array( $mes, $meses, true ) ) {
				$por_form[ $m['formulario'] ][ $mes ] = ( $por_form[ $m['formulario'] ][ $mes ] ?? 0 ) + 1;
			}
		}
		uasort(
			$por_form,
			static function ( $a, $b ) {
				return array_sum( $b ) <=> array_sum( $a );
			}
		);
		$series = array();
		$outros = array();
		$n      = 0;
		foreach ( $por_form as $nome => $valores ) {
			if ( $n++ < 4 ) {
				$series[] = array(
					'rotulo'  => (string) $nome,
					'valores' => array_map(
						static function ( $mes ) use ( $valores ) {
							return $valores[ $mes ] ?? 0;
						},
						$meses
					),
				);
				continue;
			}
			foreach ( $valores as $mes => $v ) {
				$outros[ $mes ] = ( $outros[ $mes ] ?? 0 ) + $v;
			}
		}
		if ( $outros ) {
			$series[] = array(
				'rotulo'  => __( 'Outros', 'cedu-wp-analytics' ),
				'valores' => array_map(
					static function ( $mes ) use ( $outros ) {
						return $outros[ $mes ] ?? 0;
					},
					$meses
				),
			);
		}

		Visao::abrir_cartao( __( 'Mensagens por mês', 'cedu-wp-analytics' ), __( 'Últimos 12 meses, por formulário. Inclui spam.', 'cedu-wp-analytics' ) );
		if ( $series ) {
			Visao::grafico( 'mensagens-mes', __( 'Mensagens por mês', 'cedu-wp-analytics' ), 'bar', $rotulos, $series );
		} else {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhuma mensagem nos últimos 12 meses.', 'cedu-wp-analytics' ) . '</p>';
		}
		Visao::fechar_cartao();
	}
}
