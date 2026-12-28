<?php
/**
 * Módulo: Sobre.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Admin\Visao;

use const CeduWPA\ARQUIVO;
use const CeduWPA\VERSAO;

/**
 * Autoria e privacidade.
 */
final class Sobre extends Modulo {

	/** {@inheritDoc} */
	public function slug(): string {
		return 'sobre';
	}

	/** {@inheritDoc} */
	public function titulo(): string {
		return __( 'Sobre', 'cedu-wp-analytics' );
	}

	/** {@inheritDoc} */
	public function renderizar(): void {
		Visao::abrir_cartao( 'CEdu WP Analytics ' . VERSAO );
		echo '<img class="cwpa-logo-completo" src="' . esc_url( plugin_dir_url( ARQUIVO ) . 'assets/img/logo.svg' ) . '" alt="CEdu WP Analytics" width="340" height="120">';
		echo '<p>' . esc_html( sprintf( /* translators: %s: nome do portal. */ __( 'Painel de dados do portal %s para administradores, com download de planilhas de qualquer recorte em XLSX ou CSV.', 'cedu-wp-analytics' ), wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . '</p>';
		echo '<p>' . esc_html__( 'Autor:', 'cedu-wp-analytics' ) . ' <a href="https://alxmqsjr.com.br" target="_blank" rel="noopener noreferrer">Alexandre Marques</a> · <a href="mailto:alxmqsjr@gmail.com">alxmqsjr@gmail.com</a></p>';
		Visao::fechar_cartao();

		Visao::abrir_cartao( __( 'Privacidade e segurança', 'cedu-wp-analytics' ) );
		echo '<ul class="cwpa-lista-texto">';
		echo '<li>' . esc_html__( 'Todas as telas e rotas exigem a capacidade de administrador (manage_options).', 'cedu-wp-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'O plugin só lê os dados do portal. Ele não altera conteúdos nem usuários. A única exceção é o encurtamento dos IPs antigos do Download Monitor, que só roda quando um administrador clica e confirma.', 'cedu-wp-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'Cada exportação é registrada (quem, quando, lista, filtros, colunas, linhas). O registro é guardado por cinco anos.', 'cedu-wp-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'Os arquivos exportados não ficam no servidor: as partes temporárias ficam no banco e são apagadas em até duas horas.', 'cedu-wp-analytics' ) . '</li>';
		echo '<li>' . esc_html__( 'Nomes e e-mails aparecem nas tabelas, que só administradores veem. CPF, gênero, raça/cor, IP e navegador nunca aparecem na tela. Na exportação, o administrador escolhe as colunas; a opção "anonimizado" remove as pessoais e troca identificadores por códigos.', 'cedu-wp-analytics' ) . '</li>';
		/**
		 * Trocas de dados com outros sistemas, descritas pelo perfil do site.
		 *
		 * @param string[] $textos Um texto por sistema.
		 */
		foreach ( (array) apply_filters( 'cedu_wpa_sobre_trocas', array() ) as $texto ) {
			echo '<li>' . esc_html( $texto ) . '</li>';
		}
		echo '</ul>';
		Visao::fechar_cartao();
	}
}
