<?php
/**
 * Formação: cruza os estudantes do Moodle com as campanhas e com as instituições da Rede.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Perfis\Cemaden;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Campanhas\Indice;
use CeduWPA\Fontes\Usuarios;
use WP_Error;

/**
 * Uma vez por dia lê o Moodle, cruza e guarda só o resultado: os códigos de e-mail e CPF não ficam no banco.
 *
 * São dois indicadores, que nunca se somam:
 *   pessoa: o CPF ou o e-mail da inscrição é de um estudante;
 *   escola: o INEP ou o CNPJ da inscrição é o de algum estudante. Não diz que ele participou.
 */
final class Formacao {

	const TAREFA     = 'cedu_wpa_tarefa_moodle';
	const OPCAO      = 'cedu_wpa_formacao';
	const OPCAO_ERRO = 'cedu_wpa_formacao_erro';
	const TRAVA      = 'cedu_wpa_formacao_trava';

	/**
	 * Cursos dos usuários do portal, lidos uma vez por requisição.
	 *
	 * @var array<int,array>|null
	 */
	private static ?array $usuarios = null;

	/**
	 * Resultado guardado, ou vazio.
	 *
	 * @return array
	 */
	public static function dados(): array {
		$dados = get_option( self::OPCAO, array() );
		return is_array( $dados ) ? $dados : array();
	}

	/**
	 * Cursos do Moodle de um usuário do portal.
	 *
	 * @param int $id Id do usuário no portal.
	 * @return array{cursos:string[],certificados:int,conferir:bool}|null Null se ele não foi reconhecido.
	 */
	public static function do_usuario( int $id ): ?array {
		self::$usuarios = self::$usuarios ?? ( self::dados()['usuarios'] ?? array() );
		return self::$usuarios[ $id ] ?? null;
	}

	/**
	 * Registra o exportador de dados pessoais do WordPress.
	 *
	 * @param array $lista Exportadores.
	 * @return array
	 */
	public static function exportadores( array $lista ): array {
		$lista['cedu-wp-analytics-formacao'] = array(
			'exporter_friendly_name' => __( 'CEdu WP Analytics: cursos', 'cedu-wp-analytics' ),
			'callback'               => array( self::class, 'exportar' ),
		);
		return $lista;
	}

	/**
	 * Exporta os cursos em que uma pessoa foi reconhecida.
	 *
	 * @param string $email E-mail.
	 * @return array{data:array,done:bool}
	 */
	public static function exportar( string $email ): array {
		$usuario = get_user_by( 'email', $email );
		$cursos  = $usuario ? self::do_usuario( $usuario->ID ) : null;
		return array(
			'data' => ! $cursos ? array() : array(
				array(
					'group_id'    => 'cedu-wpa-formacao',
					'group_label' => __( 'Painel CEdu WP Analytics: cursos no Moodle', 'cedu-wp-analytics' ),
					'item_id'     => 'formacao-' . $usuario->ID,
					'data'        => array(
						array(
							'name'  => __( 'Cursos', 'cedu-wp-analytics' ),
							'value' => implode( ' | ', $cursos['cursos'] ),
						),
						array(
							'name'  => __( 'Certificados', 'cedu-wp-analytics' ),
							'value' => (string) $cursos['certificados'],
						),
					),
				),
			),
			'done' => true,
		);
	}

	/**
	 * Tarefa diária. Sem a linha no wp-config.php, apaga o que foi lido do Moodle: os selos e números não ficam parados no tempo.
	 *
	 * @return void
	 */
	public static function diaria(): void {
		if ( Moodle::configurado() ) {
			self::atualizar();
			return;
		}
		// Um código colado errado não é uma desconexão.
		if ( ! defined( Moodle::CONSTANTE ) ) {
			delete_option( self::OPCAO );
			delete_option( self::OPCAO_ERRO );
		}
	}

	/**
	 * Guarda a mensagem de erro, mostrada na tela.
	 *
	 * @param WP_Error $erro Erro.
	 * @return WP_Error
	 */
	private static function falhou( WP_Error $erro ): WP_Error {
		update_option(
			self::OPCAO_ERRO,
			array(
				'quando' => time(),
				'texto'  => $erro->get_error_message(),
			),
			false
		);
		return $erro;
	}

	/**
	 * Atualiza, uma leitura de cada vez: o botão e a tarefa diária não rodam juntos.
	 *
	 * @return true|WP_Error
	 */
	public static function atualizar() {
		if ( get_transient( self::TRAVA ) ) {
			return new WP_Error( 'cedu_wpa_moodle_ocupado', __( 'Já há uma leitura em andamento. Tente de novo em alguns minutos.', 'cedu-wp-analytics' ), array( 'status' => 409 ) );
		}
		// O prazo solta a trava se o PHP for interrompido no meio.
		set_transient( self::TRAVA, 1, 5 * MINUTE_IN_SECONDS );
		try {
			return self::executar();
		} finally {
			delete_transient( self::TRAVA );
		}
	}

	/**
	 * Lê, cruza, guarda e devolve ao Moodle os totais e as inscrições dos estudantes. Se a leitura falha, ficam os números anteriores e a mensagem.
	 *
	 * @return true|WP_Error
	 */
	private static function executar() {
		$moodle = Moodle::ler();
		if ( is_wp_error( $moodle ) ) {
			return self::falhou( $moodle );
		}
		$rede = array();
		foreach ( Instituicoes::todas() as $i ) {
			if ( 'publish' === $i['status'] ) {
				$rede += array_flip( $i['codigos'] );
			}
		}
		$dados           = self::cruzar( $moodle['courses'], $moodle['students'], self::registros(), $rede, Moodle::chave() );
		$dados['quando'] = time();
		// De quem é cada inscrição só vai para o Moodle: aqui não fica guardado.
		$pessoas = $dados['pessoas'];
		unset( $dados['pessoas'] );
		$dados['usuarios'] = self::cruzar_usuarios( $moodle['courses'], $moodle['students'], Usuarios::linhas(), Moodle::chave() );
		update_option( self::OPCAO, $dados, false );
		self::$usuarios = null;
		$envio          = Moodle::enviar( $dados, $pessoas );
		if ( is_wp_error( $envio ) ) {
			return self::falhou( new WP_Error( 'cedu_wpa_moodle_envio', __( 'Os números daqui foram atualizados, mas o Moodle não recebeu os totais nem as inscrições.', 'cedu-wp-analytics' ) . ' ' . $envio->get_error_message() ) );
		}
		delete_option( self::OPCAO_ERRO );
		return true;
	}

	/**
	 * Registros de todas as fontes de campanha, com o que o cruzamento usa.
	 *
	 * @return \Generator
	 */
	private static function registros(): \Generator {
		foreach ( Indice::fontes() as $fonte ) {
			foreach ( $fonte->registros() as $r ) {
				$id      = (int) $r['fonte_id'];
				$codigos = array();
				if ( 'inscricoes' === $fonte->id() ) {
					$codigos = Instituicoes::codigos( (string) get_post_meta( $id, 'inep', true ), (string) get_post_meta( $id, 'cnpjNumero', true ) );
				}
				if ( ! $codigos && ! empty( $r['instituicao_id'] ) ) {
					$inst    = Instituicoes::get( (int) $r['instituicao_id'] );
					$codigos = $inst ? $inst['codigos'] : array();
				}
				// Ações importadas por quem edita conteúdo de outros: o autor da postagem não é quem participou.
				$importada = 'acao' === $fonte->id() && ! empty( $r['autor_id'] ) && user_can( (int) $r['autor_id'], 'edit_others_posts' );
				$data      = date_create_immutable( (string) ( $r['data_envio'] ?? '' ), wp_timezone() );
				yield array(
					'fonte'   => $fonte->id(),
					'id'      => $id,
					'tipo'    => (string) $r['tipo_registro'],
					'edicao'  => (string) ( $r['edicao'] ?? '' ),
					'data'    => (string) ( $r['data_envio'] ?? '' ),
					'quando'  => ! empty( $r['data_envio'] ) && $data ? $data->getTimestamp() : 0,
					'titulo'  => (string) ( $r['titulo'] ?? '' ),
					'emails'  => $importada ? array() : array_filter( (array) ( $r['emails'] ?? array() ) ),
					'cpf'     => $importada ? '' : (string) ( $r['cpf'] ?? '' ),
					'codigos' => $codigos,
				);
			}
		}
	}

	/**
	 * Posições dos estudantes pelo código do CPF e do e-mail.
	 *
	 * @param array $estudantes Estudantes do Moodle.
	 * @return array{cpf:array,email:array}
	 */
	private static function indexar( array $estudantes ): array {
		$indice = array(
			'cpf'   => array(),
			'email' => array(),
		);
		foreach ( $estudantes as $n => $e ) {
			foreach ( array_keys( $indice ) as $campo ) {
				if ( '' !== $e[ $campo ] ) {
					$indice[ $campo ][ $e[ $campo ] ][] = $n;
				}
			}
		}
		return $indice;
	}

	/**
	 * Estudantes que têm o CPF ou um dos e-mails.
	 *
	 * @param array    $indice     Ver indexar().
	 * @param array    $estudantes Estudantes do Moodle.
	 * @param string[] $emails     E-mails.
	 * @param string   $cpf        CPF.
	 * @param string   $chave      Chave compartilhada.
	 * @return array{cpf:int[],email:int[],todos:int[],conferir:bool} "conferir": e-mail e CPF não apontam para a mesma pessoa.
	 */
	private static function achar( array $indice, array $estudantes, array $emails, string $cpf, string $chave ): array {
		$cpf   = Moodle::codigo_cpf( $cpf, $chave );
		$cpfs  = '' !== $cpf ? ( $indice['cpf'][ $cpf ] ?? array() ) : array();
		$mails = array();
		foreach ( $emails as $email ) {
			$mails = array_merge( $mails, $indice['email'][ Moodle::codigo_email( $email, $chave ) ] ?? array() );
		}
		$todos    = array_unique( array_merge( $cpfs, $mails ) );
		$conferir = count( $todos ) > 1;
		foreach ( $todos as $n ) {
			$conferir = $conferir || ( '' !== $cpf && '' !== $estudantes[ $n ]['cpf'] && $cpf !== $estudantes[ $n ]['cpf'] );
		}
		return array(
			'cpf'      => $cpfs,
			'email'    => $mails,
			'todos'    => $todos,
			'conferir' => $conferir,
		);
	}

	/**
	 * Usuários do portal que têm matrícula em algum curso, pelo CPF ou pelo e-mail.
	 *
	 * @param array  $cursos     Cursos do Moodle.
	 * @param array  $estudantes Estudantes do Moodle, com e-mail e CPF em código.
	 * @param array  $usuarios   Usuários do portal (id, email e cpf).
	 * @param string $chave      Chave compartilhada.
	 * @return array<int,array> Id do usuário => cursos (nomes), certificados e conferir.
	 */
	public static function cruzar_usuarios( array $cursos, array $estudantes, array $usuarios, string $chave ): array {
		$nomes  = array_column( $cursos, 'name', 'id' );
		$indice = self::indexar( $estudantes );
		$saida  = array();
		foreach ( $usuarios as $u ) {
			$achado = self::achar( $indice, $estudantes, array( $u['email'] ), $u['cpf'], $chave );
			$dele   = array();
			$certs  = array();
			foreach ( $achado['todos'] as $n ) {
				foreach ( $estudantes[ $n ]['enrolments'] as $m ) {
					$dele[ $m['course'] ] = $nomes[ $m['course'] ] ?? '';
					if ( $m['certified'] ) {
						$certs[ $m['course'] ] = true;
					}
				}
			}
			if ( $dele ) {
				$saida[ $u['id'] ] = array(
					'cursos'       => array_values( array_filter( $dele ) ),
					'certificados' => count( $certs ),
					'conferir'     => $achado['conferir'],
				);
			}
		}
		return $saida;
	}

	/**
	 * O cruzamento, sem ler nem gravar nada.
	 *
	 * @param array    $cursos     Cursos do Moodle.
	 * @param array    $estudantes Estudantes do Moodle, com e-mail e CPF em código.
	 * @param iterable $registros  Registros de campanha (ver registros()).
	 * @param array    $rede       INEP e CNPJ das instituições publicadas da Rede, nas chaves.
	 * @param string   $chave      Chave compartilhada.
	 * @return array
	 */
	public static function cruzar( array $cursos, array $estudantes, iterable $registros, array $rede, string $chave ): array {
		$indice     = self::indexar( $estudantes );
		$por_escola = array();
		foreach ( $estudantes as $n => $e ) {
			foreach ( array_filter( array( $e['inep'], $e['cnpj'] ) ) as $codigo ) {
				$por_escola[ $codigo ][] = $n;
			}
		}
		$nomes = array_column( $cursos, 'name', 'id' );

		$inscricoes = array();
		$de_quem    = array();
		$edicoes    = array();
		$inscritos  = array();
		$colegas    = array();
		$por_codigo = array();
		foreach ( $registros as $r ) {
			$achado  = self::achar( $indice, $estudantes, $r['emails'], $r['cpf'], $chave );
			$pessoas = $achado['todos'];
			$escola  = array();
			foreach ( $r['codigos'] as $codigo ) {
				$escola = array_merge( $escola, $por_escola[ $codigo ] ?? array() );
			}

			$campanha = 'campanha' === $r['tipo'];
			$edicao   = $r['edicao'];
			if ( $campanha && '' !== $edicao ) {
				$edicoes[ $edicao ] = $edicoes[ $edicao ] ?? array_fill_keys( array( 'total', 'pessoa', 'certificado', 'escola', 'so_escola', 'conferir' ), 0 );
				++$edicoes[ $edicao ]['total'];
				$inscritos[ $edicao ] = ( $inscritos[ $edicao ] ?? array() ) + array_flip( $pessoas );
				$colegas[ $edicao ]   = ( $colegas[ $edicao ] ?? array() ) + array_flip( $escola );
				foreach ( array_unique( $r['codigos'] ) as $codigo ) {
					$por_codigo[ $edicao ][ $codigo ] = ( $por_codigo[ $edicao ][ $codigo ] ?? 0 ) + 1;
				}
			}
			if ( ! $pessoas && ! $escola ) {
				continue;
			}

			// E-mail e CPF apontando para pessoas diferentes: fica marcado para alguém conferir.
			$conferir = $achado['conferir'];
			$turmas   = array();
			$antes    = false;
			$cert     = false;
			foreach ( $pessoas as $n ) {
				if ( $campanha && '' !== $edicao ) {
					$de_quem[] = array(
						'userid'  => $estudantes[ $n ]['id'],
						'edition' => $edicao,
						'title'   => $r['titulo'],
						'time'    => $r['quando'],
						'check'   => $conferir ? 1 : 0,
					);
				}
				foreach ( $estudantes[ $n ]['enrolments'] as $m ) {
					$turmas[ $m['course'] ] = $nomes[ $m['course'] ] ?? '';
					$antes                  = $antes || ( $r['quando'] && $m['enrolled'] && $m['enrolled'] < $r['quando'] );
					$cert                   = $cert || ( $r['quando'] && $m['certified'] && $m['certified'] < $r['quando'] );
				}
			}
			$inscricoes[] = array(
				'fonte'       => $r['fonte'],
				'id'          => $r['id'],
				'tipo'        => $r['tipo'],
				'edicao'      => $edicao,
				'data'        => $r['data'],
				'titulo'      => $r['titulo'],
				'pessoa'      => $pessoas ? ( $achado['cpf'] && $achado['email'] ? 'ambos' : ( $achado['cpf'] ? 'cpf' : 'email' ) ) : '',
				'matricula'   => $antes,
				'certificado' => $cert,
				'turmas'      => implode( ' | ', array_filter( $turmas ) ),
				'escola'      => (bool) $escola,
				'conferir'    => $conferir,
			);
			if ( $campanha && '' !== $edicao ) {
				$edicoes[ $edicao ]['pessoa']      += $pessoas ? 1 : 0;
				$edicoes[ $edicao ]['certificado'] += $cert ? 1 : 0;
				$edicoes[ $edicao ]['escola']      += $escola ? 1 : 0;
				$edicoes[ $edicao ]['so_escola']   += $escola && ! $pessoas ? 1 : 0;
				$edicoes[ $edicao ]['conferir']    += $conferir ? 1 : 0;
			}
		}
		krsort( $edicoes, SORT_STRING );
		$atual     = (string) array_key_first( $edicoes );
		$inscritos = $inscritos[ $atual ] ?? array();
		$colegas   = $colegas[ $atual ] ?? array();

		$turmas = array();
		foreach ( $cursos as $c ) {
			$turmas[ $c['id'] ] = array(
				'id'           => $c['id'],
				'nome'         => $c['name'],
				'linha'        => $c['line'],
				'edicao'       => $c['edition'],
				'inicio'       => $c['start'] ? wp_date( 'Y-m-d H:i:s', $c['start'] ) : '',
				'fim'          => $c['end'] ? wp_date( 'Y-m-d H:i:s', $c['end'] ) : '',
				'alunos'       => 0,
				'certificados' => 0,
				'com_cpf'      => 0,
				'inscritos'    => 0,
				'so_escola'    => 0,
			);
		}
		$totais  = array_fill_keys( array( 'alunos', 'certificados', 'com_cpf', 'com_escola', 'inscritos', 'so_escola' ), 0 );
		$ufs     = array();
		$escolas = array();
		foreach ( $estudantes as $n => $e ) {
			$codigo      = '' !== $e['inep'] ? $e['inep'] : $e['cnpj'];
			$certificado = (bool) array_filter( array_column( $e['enrolments'], 'certified' ) );
			$marcas      = array(
				'alunos'    => 1,
				'com_cpf'   => '' !== $e['cpf'] ? 1 : 0,
				'inscritos' => isset( $inscritos[ $n ] ) ? 1 : 0,
				'so_escola' => isset( $colegas[ $n ] ) && ! isset( $inscritos[ $n ] ) ? 1 : 0,
			);
			foreach ( $marcas as $campo => $valor ) {
				$totais[ $campo ] += $valor;
			}
			$totais['certificados'] += $certificado ? 1 : 0;
			$totais['com_escola']   += '' !== $codigo ? 1 : 0;
			if ( '' !== $e['uf'] ) {
				$ufs[ $e['uf'] ] = ( $ufs[ $e['uf'] ] ?? 0 ) + 1;
			}
			foreach ( $e['enrolments'] as $m ) {
				if ( isset( $turmas[ $m['course'] ] ) ) {
					foreach ( $marcas as $campo => $valor ) {
						$turmas[ $m['course'] ][ $campo ] += $valor;
					}
					$turmas[ $m['course'] ]['certificados'] += $m['certified'] ? 1 : 0;
				}
			}
			if ( '' !== $codigo ) {
				// "c" na frente: um INEP só de dígitos viraria chave numérica e perderia o tipo.
				$escolas[ 'c' . $codigo ] = $escolas[ 'c' . $codigo ] ?? array(
					'codigo'       => $codigo,
					'nome'         => $e['school'],
					'municipio'    => $e['city'],
					'uf'           => $e['uf'],
					'alunos'       => 0,
					'certificados' => 0,
					'inscricoes'   => $por_codigo[ $atual ][ $codigo ] ?? 0,
					'rede'         => isset( $rede[ $codigo ] ),
				);
				++$escolas[ 'c' . $codigo ]['alunos'];
				$escolas[ 'c' . $codigo ]['certificados'] += $certificado ? 1 : 0;
			}
		}

		return array(
			'edicao'     => $atual,
			'totais'     => $totais,
			'edicoes'    => $edicoes,
			'ufs'        => $ufs,
			'turmas'     => array_values( $turmas ),
			'inscricoes' => $inscricoes,
			'pessoas'    => $de_quem,
			'escolas'    => array_values( $escolas ),
		);
	}
}
