<?php
/**
 * Módulo: Formação (cursos do Moodle e participação nas campanhas).
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Formato;
use CeduWPA\Geo\Mapa;
use CeduWPA\Modulos\Modulo;

/**
 * Lê só o resultado guardado pela leitura diária; nunca chama o Moodle ao abrir a página.
 */
final class Modulo_Formacao extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'formacao';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Formação', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Os estudantes dos cursos no Moodle, quantos se inscreveram nas campanhas e quais escolas têm gente formada.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array( new Lista_Formacao_Edicoes(), new Lista_Formacao_Turmas(), new Lista_Formacao_Usuarios(), new Lista_Formacao_Inscricoes(), new Lista_Formacao_Escolas() );
	}

	/**
	 * Parte e total com a porcentagem: "50 de 56 (89%)".
	 *
	 * @param int $parte Parte.
	 * @param int $total Total.
	 * @return string
	 */
	private static function de( int $parte, int $total ): string {
		/* translators: 1: parte, 2: total, 3: porcentagem. */
		return sprintf( __( '%1$s de %2$s (%3$s%%)', 'cedu-wp-analytics' ), Formato::numero( $parte ), Formato::numero( $total ), Formato::numero( $total ? 100 * $parte / $total : 0 ) );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		$dados = Formacao::dados();
		if ( ! $dados ) {
			$this->conexao( $dados );
			return;
		}

		$t       = $dados['totais'];
		$edicao  = $dados['edicao'];
		$e       = $dados['edicoes'][ $edicao ] ?? array_fill_keys( array( 'total', 'pessoa', 'certificado', 'escola', 'so_escola', 'conferir' ), 0 );
		$na_rede = count( array_filter( array_column( $dados['escolas'], 'rede' ) ) );

		Visao::kpis(
			array(
				array(
					'rotulo'  => __( 'Estudantes', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $t['alunos'] ),
					/* translators: %s: quantidade de turmas. */
					'detalhe' => sprintf( __( 'em %s turmas', 'cedu-wp-analytics' ), Formato::numero( count( $dados['turmas'] ) ) ),
				),
				array(
					'rotulo'  => __( 'Pessoas certificadas', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $t['certificados'] ),
					'detalhe' => __( 'com pelo menos um certificado', 'cedu-wp-analytics' ),
				),
				array(
					/* translators: %s: edição da campanha. */
					'rotulo'  => sprintf( __( 'Inscrições de estudantes, %s', 'cedu-wp-analytics' ), $edicao ),
					'valor'   => Formato::numero( $e['pessoa'] ),
					'detalhe' => self::de( $e['pessoa'], $e['total'] ),
				),
				array(
					'rotulo'  => __( 'Já certificados ao enviar', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $e['certificado'] ),
					'detalhe' => self::de( $e['certificado'], $e['pessoa'] ),
				),
				array(
					'rotulo'  => __( 'Escolas dos estudantes', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( count( $dados['escolas'] ) ),
					/* translators: %s: quantidade na Rede. */
					'detalhe' => sprintf( __( '%s na Rede', 'cedu-wp-analytics' ), Formato::numero( $na_rede ) ),
				),
				array(
					'rotulo'  => __( 'Inscrições a conferir', 'cedu-wp-analytics' ),
					'valor'   => Formato::numero( $e['conferir'] ),
					'detalhe' => __( 'e-mail e CPF não batem', 'cedu-wp-analytics' ),
					'tom'     => $e['conferir'] ? 'aviso' : 'ok',
				),
			)
		);

		echo '<div class="cwpa-grade cwpa-grade-2"><div>';
		Visao::abrir_cartao(
			__( 'Inscrição na campanha, por turma', 'cedu-wp-analytics' ),
			/* translators: %s: edição da campanha. */
			sprintf( __( 'Estudantes de cada turma reconhecidos, pelo CPF ou pelo e-mail, numa inscrição de %s.', 'cedu-wp-analytics' ), $edicao )
		);
		$turmas = array();
		foreach ( $dados['turmas'] as $turma ) {
			if ( $turma['alunos'] ) {
				$turmas[] = array(
					'rotulo'  => $turma['nome'],
					'valor'   => 100 * $turma['inscritos'] / $turma['alunos'],
					'detalhe' => self::de( $turma['inscritos'], $turma['alunos'] ),
				);
			}
		}
		usort(
			$turmas,
			static function ( $a, $b ) {
				return $b['valor'] <=> $a['valor'];
			}
		);
		Visao::barras( $turmas );
		Visao::fechar_cartao();

		Visao::abrir_cartao(
			__( 'Pessoa e escola', 'cedu-wp-analytics' ),
			/* translators: %s: edição da campanha. */
			sprintf( __( 'Os estudantes e a campanha %s. Ser de uma escola inscrita não quer dizer que o estudante participou.', 'cedu-wp-analytics' ), $edicao )
		);
		Visao::barras(
			array(
				array(
					'rotulo' => __( 'Fizeram inscrição', 'cedu-wp-analytics' ),
					'valor'  => $t['inscritos'],
				),
				array(
					'rotulo' => __( 'Só a escola tem inscrição', 'cedu-wp-analytics' ),
					'valor'  => $t['so_escola'],
				),
				array(
					'rotulo' => __( 'Nenhum dos dois', 'cedu-wp-analytics' ),
					'valor'  => $t['alunos'] - $t['inscritos'] - $t['so_escola'],
				),
			)
		);
		echo '<p class="cwpa-nota">' . esc_html(
			sprintf(
				/* translators: 1: estudantes com CPF, 2: estudantes com escola. */
				__( 'No cadastro do Moodle, têm CPF válido %1$s; INEP ou CNPJ, %2$s. Quem usa outro e-mail e não tem CPF no Moodle não é reconhecido.', 'cedu-wp-analytics' ),
				self::de( $t['com_cpf'], $t['alunos'] ),
				self::de( $t['com_escola'], $t['alunos'] )
			)
		) . '</p>';
		Visao::fechar_cartao();
		echo '</div>';

		Visao::abrir_cartao( __( 'Onde estão os estudantes', 'cedu-wp-analytics' ), __( 'Pela UF que o CEdu Moodle Analytics atribui a cada um. Quem não tem UF fica fora do mapa.', 'cedu-wp-analytics' ) );
		Mapa::desenhar( $dados['ufs'], array(), __( 'Mapa do Brasil com a quantidade de estudantes por UF', 'cedu-wp-analytics' ) );
		Visao::fechar_cartao();
		echo '</div>';

		foreach ( $this->listas() as $lista ) {
			Visao::lista( $lista );
		}
		$this->conexao( $dados );
	}

	/**
	 * Estado da conexão, com o botão de atualizar ou as instruções.
	 *
	 * @param array $dados Resultado guardado.
	 * @return void
	 */
	private function conexao( array $dados ): void {
		Visao::abrir_cartao( __( 'Conexão com o Moodle', 'cedu-wp-analytics' ), __( 'Este site inicia toda troca, uma vez por dia; o Moodle só responde. Os dois plugins funcionam sozinhos: sem a conexão, só esta tela e o selo de curso ficam sem dados.', 'cedu-wp-analytics' ) );
		$itens = Moodle::diagnostico();
		if ( $dados ) {
			$itens[] = array(
				'rotulo' => __( 'Última leitura', 'cedu-wp-analytics' ),
				'valor'  => wp_date( 'd/m/Y H:i', $dados['quando'] ),
				'estado' => $dados['quando'] > time() - 2 * DAY_IN_SECONDS ? 'ok' : 'aviso',
			);
		}
		$erro = get_option( Formacao::OPCAO_ERRO );
		if ( is_array( $erro ) ) {
			$itens[] = array(
				/* translators: %s: data e hora. */
				'rotulo' => sprintf( __( 'Erro (%s)', 'cedu-wp-analytics' ), wp_date( 'd/m H:i', $erro['quando'] ) ),
				'valor'  => $erro['texto'],
				'estado' => 'alerta',
			);
		}
		Visao::itens( $itens );

		if ( Moodle::configurado() ) {
			echo '<p class="cwpa-acao"><button type="button" class="button button-primary" data-cwpa-acao="formacao/atualizar">' . esc_html__( 'Atualizar agora', 'cedu-wp-analytics' ) . '</button> <span class="cwpa-acao-status" role="status" aria-live="polite"></span></p>';
		} else {
			echo '<details class="cwpa-instrucoes" open><summary>' . esc_html__( 'Como configurar', 'cedu-wp-analytics' ) . '</summary><ol>';
			$passos = array(
				__( 'No Moodle, instale o CEdu Moodle Analytics 1.3.0 ou mais novo.', 'cedu-wp-analytics' ),
				__( 'Lá, em CEdu Analytics › Configurações › Portal, clique em "Conectar". O Moodle liga o serviço web e cria a conta, o papel e o token da integração.', 'cedu-wp-analytics' ),
				__( 'Clique em "Mostrar código" e cole a linha no wp-config.php deste site, antes de "That\'s all, stop editing".', 'cedu-wp-analytics' ),
				__( 'Volte a esta tela e clique em "Atualizar agora".', 'cedu-wp-analytics' ),
			);
			foreach ( $passos as $p ) {
				echo '<li>' . esc_html( $p ) . '</li>';
			}
			echo '</ol><pre class="cwpa-codigo">' . esc_html( "define( 'CEDU_WPA_MOODLE', 'código gerado no Moodle' );" ) . '</pre></details>';
		}
		self::troca();
		Visao::fechar_cartao();
	}

	/**
	 * O que os dois sistemas trocam.
	 *
	 * @return void
	 */
	private static function troca(): void {
		$itens = array(
			__( 'Vem do Moodle', 'cedu-wp-analytics' )     => __( 'Cursos (nome, linha, edição, datas) e, de cada estudante: id do usuário no Moodle, códigos do e-mail e do CPF, instituição com INEP ou CNPJ, município, UF, datas de matrícula e de certificado e progresso. Sem nomes, e-mails ou CPFs.', 'cedu-wp-analytics' ),
			__( 'Comparado aqui', 'cedu-wp-analytics' )    => __( 'Os códigos do Moodle com os mesmos códigos calculados das inscrições e dos usuários deste site, com uma chave que só os dois sistemas têm. A escola é comparada à parte.', 'cedu-wp-analytics' ),
			__( 'Fica guardado aqui', 'cedu-wp-analytics' ) => __( 'Só o resultado: inscrições de estudantes, cursos dos usuários do portal e totais por turma e por escola. Os códigos são descartados. Cada leitura substitui a anterior.', 'cedu-wp-analytics' ),
			__( 'Vai para o Moodle', 'cedu-wp-analytics' ) => __( 'Totais por turma e por edição e, só de estudantes, as inscrições em campanhas: edição, título e data. Inscrições de quem não é estudante não são enviadas.', 'cedu-wp-analytics' ),
			__( 'Para desconectar', 'cedu-wp-analytics' )  => __( 'Tire a linha do wp-config.php: a próxima tarefa diária apaga o que foi lido. No Moodle, clique em "Desconectar", que invalida o código e apaga o que foi recebido lá.', 'cedu-wp-analytics' ),
		);
		echo '<details class="cwpa-instrucoes"><summary>' . esc_html__( 'O que os dois sistemas trocam', 'cedu-wp-analytics' ) . '</summary><dl class="cwpa-troca">';
		foreach ( $itens as $titulo => $texto ) {
			echo '<dt>' . esc_html( $titulo ) . '</dt><dd>' . esc_html( $texto ) . '</dd>';
		}
		echo '</dl></details>';
	}
}
