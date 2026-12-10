<?php
/**
 * Registro dos módulos e das listas.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Modulos;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Fontes\Formularios as Fonte_Formularios;
use CeduWPA\Listas\Lista;

/**
 * Catálogo de módulos (na ordem do menu) e busca de listas por id.
 */
final class Registro {

	/**
	 * Módulos instanciados.
	 *
	 * @var array<string,Modulo>|null
	 */
	private static ?array $modulos = null;

	/**
	 * Módulos na ordem do menu, indexados pelo slug.
	 *
	 * @return array<string,Modulo>
	 */
	public static function modulos(): array {
		if ( null === self::$modulos ) {
			$lista = array(
				new Visao_Geral(),
				new Usuarios(),
				new Campanhas(),
				new Conteudo(),
			);
			// Mídia e Downloads numa tela só; sem o Download Monitor, só Mídia.
			$lista[] = Downloads::disponivel()
				? new Composto(
					'midia-downloads',
					__( 'Mídia e downloads', 'cedu-wp-analytics' ),
					__( 'A biblioteca de mídia e o que é baixado do site.', 'cedu-wp-analytics' ),
					array( new Midia(), new Downloads() )
				)
				: new Midia();
			if ( Fonte_Formularios::disponivel() ) {
				$lista[] = new Formularios();
			}
			array_push(
				$lista,
				new Seguranca(),
				new Composto(
					'buscas-acessos',
					__( 'Buscas e acessos', 'cedu-wp-analytics' ),
					__( 'O que se busca no site, as páginas não encontradas e, pelo Google, as visitas e a presença nas buscas.', 'cedu-wp-analytics' ),
					array( new Buscas(), new Acessos() )
				),
				new Relatorios(),
				new Composto(
					'plataforma',
					__( 'Plataforma', 'cedu-wp-analytics' ),
					__( 'Plugins, tema, servidor, banco de dados e tarefas agendadas: versões, limites, atualizações e o que parou de ser mantido.', 'cedu-wp-analytics' ),
					array( new Plugins_Tema(), new Ambiente() )
				),
				new Sobre(),
			);

			/**
			 * Filtra os módulos do painel.
			 *
			 * @param Modulo[] $lista Módulos na ordem do menu.
			 */
			$lista = apply_filters( 'cedu_wpa_modulos', $lista );

			self::$modulos = array();
			foreach ( $lista as $modulo ) {
				if ( $modulo instanceof Modulo ) {
					self::$modulos[ $modulo->slug() ] = $modulo;
				}
			}
		}
		return self::$modulos;
	}

	/**
	 * Módulo pelo slug.
	 *
	 * @param string $slug Slug.
	 * @return Modulo|null
	 */
	public static function modulo( string $slug ): ?Modulo {
		return self::modulos()[ $slug ] ?? null;
	}

	/**
	 * Endereço da tela que mostra um módulo, mesmo quando ele é parte de um módulo composto.
	 *
	 * @param string $slug  Slug do módulo (ou da parte).
	 * @param string $ancora Âncora, sem #.
	 * @return string Vazio se o módulo não está no painel.
	 */
	public static function url( string $slug, string $ancora = '' ): string {
		foreach ( self::modulos() as $modulo ) {
			$achou = $modulo->slug() === $slug;
			if ( ! $achou && $modulo instanceof Composto ) {
				foreach ( $modulo->partes() as $parte ) {
					if ( $parte->slug() === $slug ) {
						$achou  = true;
						$ancora = '' !== $ancora ? $ancora : 'secao-' . $slug;
					}
				}
			}
			if ( $achou ) {
				return $modulo->url() . ( '' !== $ancora ? '#' . $ancora : '' );
			}
		}
		return '';
	}

	/**
	 * Lista pelo id, procurando em todos os módulos.
	 *
	 * @param string $id Id da lista.
	 * @return Lista|null
	 */
	public static function lista( string $id ): ?Lista {
		foreach ( self::modulos() as $modulo ) {
			$listas = $modulo->listas();
			if ( isset( $listas[ $id ] ) ) {
				return $listas[ $id ];
			}
		}
		return null;
	}
}
