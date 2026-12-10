<?php
/**
 * Módulo: Campanhas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;
use CeduWPA\Campanhas\Indice;
use CeduWPA\Formato;
use CeduWPA\Geo\Mapa;
use CeduWPA\Listas\Lista_Campanhas;
use CeduWPA\Listas\Lista_Interesse;
use CeduWPA\Listas\Lista_Municipios;
use CeduWPA\Listas\Lista_Qualidade;

/**
 * Campanhas de todas as edições: alcance, perfil, funil de participação e qualidade dos dados.
 */
final class Campanhas extends Modulo {

	/**
	 * Edição escolhida na tela ('' = todas).
	 *
	 * @var string
	 */
	private string $edicao = '';

	/** {@inheritDoc} */
	public function slug(): string {
		return 'campanhas';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Campanhas', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function descricao(): string {
		return __( 'Alcance e perfil das campanhas de cada edição, do interesse ao envio, e o que precisa ser corrigido nos cadastros.', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	protected function criar_listas(): array {
		return array(
			new Lista_Campanhas(),
			new Lista_Interesse(),
			new Lista_Municipios(),
			new Lista_Qualidade(),
		);
	}

	/**
	 * Executa uma consulta de agregação no índice.
	 *
	 * @param string $select  Expressões do SELECT (fixas do código).
	 * @param string $where   Condição com marcadores (fixa do código).
	 * @param array  $valores Valores dos marcadores.
	 * @param string $resto   GROUP BY / ORDER BY (fixos do código).
	 * @return array<int,array>
	 */
	private function agregar( string $select, string $where, array $valores = array(), string $resto = '' ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- tabela própria; expressões fixas do código, valores em prepare.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$select} FROM %i WHERE {$where} {$resto}", array_merge( array( Indice::tabela() ), $valores ) ), ARRAY_A );
	}

	/**
	 * Condição de campanhas da edição escolhida.
	 *
	 * @param string $tipo Tipo de registro.
	 * @return array{0:string,1:array}
	 */
	private function condicao( string $tipo = 'campanha' ): array {
		if ( '' === $this->edicao ) {
			return array( 'tipo_registro = %s', array( $tipo ) );
		}
		return array( 'tipo_registro = %s AND edicao = %s', array( $tipo, $this->edicao ) );
	}

	/**
	 * Edições existentes, da mais antiga à mais recente.
	 *
	 * @return string[]
	 */
	private function edicoes(): array {
		$linhas = $this->agregar( 'DISTINCT edicao', "tipo_registro = 'campanha' AND edicao IS NOT NULL", array(), 'ORDER BY edicao' );
		return array_column( $linhas, 'edicao' );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		Indice::garantir();

		$edicoes = $this->edicoes();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe o que mostrar; validado contra as edições existentes.
		$pedida       = isset( $_GET['edicao'] ) ? sanitize_text_field( wp_unslash( $_GET['edicao'] ) ) : '';
		$this->edicao = in_array( $pedida, $edicoes, true ) ? $pedida : '';

		$this->seletor_edicao( $edicoes );
		$this->indicadores();

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->grafico_edicoes( $edicoes );
		$this->curva_envios();
		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->mapa();
		echo '<div>';
		$this->barras( 'regiao', __( 'Campanhas por região', 'cedu-wp-analytics' ) );
		$this->barras( 'tipo_proponente', __( 'Por tipo de proponente', 'cedu-wp-analytics' ) );
		echo '</div>';
		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->barras_multiplas( 'premiacao', ',', __( 'Premiações', 'cedu-wp-analytics' ), __( 'Campanhas com cada premiação. Uma campanha pode ter mais de uma.', 'cedu-wp-analytics' ) );
		$this->barras_multiplas( 'eixos', '|', __( 'Eixos temáticos mais citados', 'cedu-wp-analytics' ), __( 'Os dez eixos mais escolhidos. Uma campanha pode citar vários.', 'cedu-wp-analytics' ) );
		echo '</div>';

		echo '<div class="cwpa-grade cwpa-grade-2">';
		$this->funil();
		$this->preenchimento();
		echo '</div>';

		$listas = $this->listas();
		$filtro = '' !== $this->edicao ? array( 'edicao' => $this->edicao ) : array();
		Visao::lista( $listas['campanhas'], $filtro );
		Visao::lista( $listas['municipios'], $filtro );
		Visao::lista( $listas['interesse'], $filtro );
		Visao::lista( $listas['qualidade'] );

		$this->rodape();
	}

	/**
	 * Botões de edição.
	 *
	 * @param string[] $edicoes Edições.
	 * @return void
	 */
	private function seletor_edicao( array $edicoes ): void {
		echo '<nav class="cwpa-edicoes" aria-label="' . esc_attr__( 'Edição', 'cedu-wp-analytics' ) . '">';
		echo '<span class="cwpa-edicoes-rotulo">' . esc_html__( 'Edição:', 'cedu-wp-analytics' ) . '</span>';
		$opcoes = array_merge( array( '' ), array_reverse( $edicoes ) );
		foreach ( $opcoes as $edicao ) {
			$url   = '' === $edicao ? $this->url() : add_query_arg( 'edicao', rawurlencode( $edicao ), $this->url() );
			$atual = $edicao === $this->edicao;
			echo '<a class="cwpa-edicao' . ( $atual ? ' is-atual' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $atual ? ' aria-current="page"' : '' ) . '>';
			echo esc_html( '' === $edicao ? __( 'Todas', 'cedu-wp-analytics' ) : $edicao ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * Cartões de indicadores.
	 *
	 * @return void
	 */
	private function indicadores(): void {
		list( $where, $valores ) = $this->condicao();
		$c                       = $this->agregar(
			'COUNT(*) total, COUNT(DISTINCT municipio_ibge) municipios, COUNT(DISTINCT uf) ufs, COUNT(DISTINCT instituicao_id) instituicoes,
			SUM(premiacao IS NOT NULL) premiadas, SUM(uf IS NULL) sem_local',
			$where,
			$valores
		)[0];

		list( $where_i, $valores_i ) = $this->condicao( 'interesse' );
		$i                           = $this->agregar( 'COUNT(DISTINCT email_hash) pessoas, COUNT(DISTINCT CASE WHEN convertido = 1 THEN email_hash END) enviaram', $where_i, $valores_i )[0];

		$qualidade = $this->agregar( 'COUNT(*) n', "qualidade IS NOT NULL AND tipo_registro <> 'interesse'" )[0]['n'];

		$cartoes = array(
			array(
				'rotulo'  => __( 'Campanhas', 'cedu-wp-analytics' ),
				'valor'   => Formato::numero( (int) $c['total'] ),
				'detalhe' => '' === $this->edicao ? __( 'em todas as edições', 'cedu-wp-analytics' ) : sprintf( /* translators: %s: edição. */ __( 'na edição %s', 'cedu-wp-analytics' ), $this->edicao ),
			),
			array(
				'rotulo'  => __( 'Municípios', 'cedu-wp-analytics' ),
				'valor'   => Formato::numero( (int) $c['municipios'] ),
				/* translators: %s: quantidade de UFs. */
				'detalhe' => sprintf( __( 'em %s UFs', 'cedu-wp-analytics' ), Formato::numero( (int) $c['ufs'] ) ),
				'link'    => '#lista-municipios',
			),
			array(
				'rotulo'  => __( 'Instituições identificadas', 'cedu-wp-analytics' ),
				'valor'   => Formato::numero( (int) $c['instituicoes'] ),
				'detalhe' => __( 'cadastradas na Rede', 'cedu-wp-analytics' ),
			),
			array(
				'rotulo' => __( 'Premiadas ou destacadas', 'cedu-wp-analytics' ),
				'valor'  => Formato::numero( (int) $c['premiadas'] ),
			),
		);
		if ( (int) $i['pessoas'] > 0 ) {
			$cartoes[] = array(
				'rotulo'  => __( 'Manifestaram interesse', 'cedu-wp-analytics' ),
				'valor'   => Formato::numero( (int) $i['pessoas'] ),
				/* translators: %s: percentual. */
				'detalhe' => sprintf( __( '%s enviaram campanha', 'cedu-wp-analytics' ), Formato::numero( 100 * (int) $i['enviaram'] / max( 1, (int) $i['pessoas'] ), 0 ) . '%' ),
				'link'    => '#cwpa-funil',
			);
		}
		$cartoes[] = array(
			'rotulo'  => __( 'Registros a revisar', 'cedu-wp-analytics' ),
			'valor'   => Formato::numero( (int) $qualidade ),
			'detalhe' => __( 'em todas as edições', 'cedu-wp-analytics' ),
			'tom'     => (int) $qualidade > 0 ? 'aviso' : 'ok',
			'link'    => '#lista-qualidade',
		);

		Visao::kpis( $cartoes );
	}

	/**
	 * Campanhas e municípios por edição.
	 *
	 * @param string[] $edicoes Edições.
	 * @return void
	 */
	private function grafico_edicoes( array $edicoes ): void {
		$linhas = $this->agregar( 'edicao, COUNT(*) total, COUNT(DISTINCT municipio_ibge) municipios', "tipo_registro = 'campanha' AND edicao IS NOT NULL", array(), 'GROUP BY edicao' );
		$por    = array_column( $linhas, null, 'edicao' );

		Visao::abrir_cartao( __( 'Comparação entre edições', 'cedu-wp-analytics' ), __( 'Não houve campanha em 2021 e 2022. Municípios contam só os locais reconhecidos.', 'cedu-wp-analytics' ) );
		Visao::grafico(
			'edicoes',
			__( 'Campanhas e municípios por edição', 'cedu-wp-analytics' ),
			'bar',
			$edicoes,
			array(
				array(
					'rotulo'  => __( 'Campanhas', 'cedu-wp-analytics' ),
					'valores' => array_map(
						static function ( $e ) use ( $por ) {
							return (int) ( $por[ $e ]['total'] ?? 0 );
						},
						$edicoes
					),
				),
				array(
					'rotulo'  => __( 'Municípios', 'cedu-wp-analytics' ),
					'valores' => array_map(
						static function ( $e ) use ( $por ) {
							return (int) ( $por[ $e ]['municipios'] ?? 0 );
						},
						$edicoes
					),
				),
			)
		);
		Visao::fechar_cartao();
	}

	/**
	 * Envios acumulados por semana na edição escolhida (ou na mais recente).
	 *
	 * @return void
	 */
	private function curva_envios(): void {
		$edicao = $this->edicao;
		if ( '' === $edicao ) {
			$ultima = $this->agregar( 'MAX(edicao) e', "tipo_registro = 'campanha'" );
			$edicao = (string) ( $ultima[0]['e'] ?? '' );
		}
		$linhas = $this->agregar(
			"DATE_FORMAT(DATE_SUB(DATE(data_envio), INTERVAL WEEKDAY(data_envio) DAY), '%%Y-%%m-%%d') semana, COUNT(*) total",
			"tipo_registro = 'campanha' AND edicao = %s AND data_envio IS NOT NULL",
			array( $edicao ),
			'GROUP BY semana ORDER BY semana'
		);

		/* translators: %s: edição. */
		Visao::abrir_cartao( sprintf( __( 'Envios ao longo da edição %s', 'cedu-wp-analytics' ), $edicao ), __( 'Campanhas acumuladas por semana, pela data de envio. Nas edições antigas a data é a de publicação no portal.', 'cedu-wp-analytics' ) );
		$rotulos    = array();
		$acumulados = array();
		$soma       = 0;
		foreach ( $linhas as $l ) {
			$soma        += (int) $l['total'];
			$rotulos[]    = wp_date( 'd/m/Y', strtotime( $l['semana'] . ' 12:00:00' ) );
			$acumulados[] = $soma;
		}
		Visao::grafico(
			'curva',
			__( 'Campanhas acumuladas por semana', 'cedu-wp-analytics' ),
			'line',
			$rotulos,
			array(
				array(
					'rotulo'  => __( 'Acumulado', 'cedu-wp-analytics' ),
					'valores' => $acumulados,
				),
			)
		);
		Visao::fechar_cartao();
	}

	/**
	 * Mapa por UF e município.
	 *
	 * @return void
	 */
	private function mapa(): void {
		list( $where, $valores ) = $this->condicao();
		$ufs                     = $this->agregar( 'uf, COUNT(*) total', $where . ' AND uf IS NOT NULL', $valores, 'GROUP BY uf' );
		$municipios              = $this->agregar( 'municipio_ibge ibge, COUNT(*) total', $where . ' AND municipio_ibge IS NOT NULL', $valores, 'GROUP BY municipio_ibge' );

		Visao::abrir_cartao( __( 'Onde estão as campanhas', 'cedu-wp-analytics' ), __( 'Cor da UF pela quantidade de campanhas; cada ponto é um município. Passe o mouse para ver os números.', 'cedu-wp-analytics' ) );
		Mapa::desenhar(
			array_map( 'intval', array_column( $ufs, 'total', 'uf' ) ),
			array_map(
				static function ( $m ) {
					return array(
						'ibge'  => (int) $m['ibge'],
						'total' => (int) $m['total'],
					);
				},
				$municipios
			),
			__( 'Mapa do Brasil com a quantidade de campanhas por UF e por município', 'cedu-wp-analytics' )
		);
		Visao::fechar_cartao();
	}

	/**
	 * Barras de uma coluna simples.
	 *
	 * @param string $coluna Coluna do índice (fixa do código).
	 * @param string $titulo Título.
	 * @return void
	 */
	private function barras( string $coluna, string $titulo ): void {
		list( $where, $valores ) = $this->condicao();
		$linhas                  = $this->agregar( "COALESCE({$coluna}, '') valor, COUNT(*) total", $where, $valores, 'GROUP BY valor ORDER BY total DESC' );
		$itens                   = array();
		foreach ( $linhas as $l ) {
			$itens[] = array(
				'rotulo' => '' === $l['valor'] ? __( '(não informado)', 'cedu-wp-analytics' ) : $l['valor'],
				'valor'  => (int) $l['total'],
			);
		}
		Visao::abrir_cartao( $titulo );
		Visao::barras( $itens );
		Visao::fechar_cartao();
	}

	/**
	 * Barras de uma coluna com vários valores por registro.
	 *
	 * @param string $coluna    Coluna do índice (fixa do código).
	 * @param string $separador Separador dos valores.
	 * @param string $titulo    Título.
	 * @param string $descricao Descrição.
	 * @return void
	 */
	private function barras_multiplas( string $coluna, string $separador, string $titulo, string $descricao ): void {
		list( $where, $valores ) = $this->condicao();
		$linhas                  = $this->agregar( "{$coluna} valor", $where . " AND {$coluna} IS NOT NULL", $valores );
		$contagem                = array();
		foreach ( $linhas as $l ) {
			foreach ( array_unique( array_map( 'trim', explode( $separador, (string) $l['valor'] ) ) ) as $item ) {
				if ( '' !== $item ) {
					$contagem[ $item ] = ( $contagem[ $item ] ?? 0 ) + 1;
				}
			}
		}
		arsort( $contagem );
		$itens = array();
		foreach ( array_slice( $contagem, 0, 10, true ) as $rotulo => $total ) {
			$itens[] = array(
				'rotulo' => (string) $rotulo,
				'valor'  => $total,
			);
		}
		Visao::abrir_cartao( $titulo, $descricao );
		Visao::barras( $itens );
		Visao::fechar_cartao();
	}

	/**
	 * Funil: manifestou interesse, tem cadastro no portal, enviou campanha.
	 *
	 * @return void
	 */
	private function funil(): void {
		$where   = "tipo_registro = 'interesse'";
		$valores = array();
		if ( '' !== $this->edicao ) {
			$where    .= ' AND edicao = %s';
			$valores[] = $this->edicao;
		}
		$linhas = $this->agregar(
			'edicao, COUNT(DISTINCT email_hash) pessoas, COUNT(DISTINCT CASE WHEN usuario_id IS NOT NULL THEN email_hash END) cadastradas,
			COUNT(DISTINCT CASE WHEN convertido = 1 THEN email_hash END) enviaram',
			$where . ' AND email_hash IS NOT NULL',
			$valores,
			'GROUP BY edicao ORDER BY edicao DESC'
		);

		Visao::abrir_cartao( __( 'Do interesse ao envio', 'cedu-wp-analytics' ), __( 'Pessoas (e-mails distintos) que manifestaram interesse, quantas têm cadastro no portal e quantas enviaram campanha na mesma edição.', 'cedu-wp-analytics' ), 'cwpa-funil' );
		if ( ! $linhas ) {
			echo '<p class="cwpa-vazio">' . esc_html__( 'Nenhuma manifestação de interesse nesta edição.', 'cedu-wp-analytics' ) . '</p>';
		}
		foreach ( $linhas as $l ) {
			$base = max( 1, (int) $l['pessoas'] );
			echo '<h3 class="cwpa-funil-edicao">' . esc_html( $l['edicao'] ) . '</h3>';
			Visao::barras(
				array(
					array(
						'rotulo' => __( 'Manifestaram interesse', 'cedu-wp-analytics' ),
						'valor'  => (int) $l['pessoas'],
					),
					array(
						'rotulo'  => __( 'Têm cadastro no portal', 'cedu-wp-analytics' ),
						'valor'   => (int) $l['cadastradas'],
						'detalhe' => Formato::numero( (int) $l['cadastradas'] ) . ' (' . Formato::numero( 100 * (int) $l['cadastradas'] / $base ) . '%)',
					),
					array(
						'rotulo'  => __( 'Enviaram campanha', 'cedu-wp-analytics' ),
						'valor'   => (int) $l['enviaram'],
						'detalhe' => Formato::numero( (int) $l['enviaram'] ) . ' (' . Formato::numero( 100 * (int) $l['enviaram'] / $base ) . '%)',
					),
				)
			);
		}
		Visao::fechar_cartao();
	}

	/**
	 * Quanto de cada informação está preenchido.
	 *
	 * @return void
	 */
	private function preenchimento(): void {
		list( $where, $valores ) = $this->condicao();
		$c                       = $this->agregar(
			'COUNT(*) total, SUM(municipio_ibge IS NOT NULL) municipio, SUM(instituicao_id IS NOT NULL) instituicao, SUM(tipo_proponente IS NOT NULL) proponente,
			SUM(eixos IS NOT NULL) eixos, SUM(tipo_atividade IS NOT NULL OR categoria IS NOT NULL) subtipo, SUM(n_imagens > 0) imagens, SUM(tem_video = 1) video',
			$where,
			$valores
		)[0];
		$total                   = max( 1, (int) $c['total'] );
		$campos                  = array(
			'municipio'   => __( 'Município reconhecido', 'cedu-wp-analytics' ),
			'instituicao' => __( 'Instituição da Rede identificada', 'cedu-wp-analytics' ),
			'proponente'  => __( 'Tipo de proponente', 'cedu-wp-analytics' ),
			'eixos'       => __( 'Eixos temáticos', 'cedu-wp-analytics' ),
			'subtipo'     => __( 'Tipo de atividade ou categoria', 'cedu-wp-analytics' ),
			'imagens'     => __( 'Com imagens', 'cedu-wp-analytics' ),
			'video'       => __( 'Com vídeo', 'cedu-wp-analytics' ),
		);
		$itens                   = array();
		foreach ( $campos as $chave => $rotulo ) {
			$pct     = 100 * (int) $c[ $chave ] / $total;
			$itens[] = array(
				'rotulo'  => $rotulo,
				'valor'   => $pct,
				'detalhe' => Formato::numero( $pct ) . '%',
			);
		}
		Visao::abrir_cartao( __( 'Preenchimento das informações', 'cedu-wp-analytics' ), __( 'Percentual das campanhas com cada informação. Ajuda a comparar edições com formulários diferentes.', 'cedu-wp-analytics' ) );
		Visao::barras( $itens );
		Visao::fechar_cartao();
	}

	/**
	 * Data do índice, fontes e botão de reindexação.
	 *
	 * @return void
	 */
	private function rodape(): void {
		$fontes   = Indice::fontes();
		$contagem = (array) get_option( Indice::OPCAO_FONTES, array() );
		$quando   = Indice::indexado_em();

		Visao::abrir_cartao( __( 'Fontes dos dados', 'cedu-wp-analytics' ), __( 'O painel lê os dados destas fontes e monta um índice próprio, sem alterar nada nelas. O índice é refeito uma vez por dia e um minuto depois que um registro é salvo.', 'cedu-wp-analytics' ) );
		$itens = array();
		foreach ( $fontes as $id => $fonte ) {
			$itens[] = array(
				'rotulo' => $fonte->rotulo(),
				/* translators: %s: quantidade de registros. */
				'valor'  => sprintf( __( '%s registros', 'cedu-wp-analytics' ), Formato::numero( (int) ( $contagem[ $id ] ?? 0 ) ) ),
				'estado' => 'info',
			);
		}
		Visao::itens( $itens );
		echo '<p class="cwpa-acao">';
		echo '<button type="button" class="button" data-cwpa-acao="campanhas/reindexar">' . esc_html__( 'Refazer o índice agora', 'cedu-wp-analytics' ) . '</button> ';
		echo '<span class="cwpa-acao-status" role="status" aria-live="polite">';
		if ( $quando ) {
			/* translators: %s: data e hora. */
			echo esc_html( sprintf( __( 'Índice atualizado em %s.', 'cedu-wp-analytics' ), wp_date( 'd/m/Y H:i', $quando ) ) );
		}
		echo '</span></p>';
		Visao::fechar_cartao();
	}
}
