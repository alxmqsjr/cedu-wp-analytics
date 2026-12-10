<?php
/**
 * Eventos do WP-Cron.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

use CeduWPA\Formato;

/**
 * Leitura da fila do WP-Cron.
 */
final class Cron {

	const ATRASO = HOUR_IN_SECONDS;

	/**
	 * Eventos agendados.
	 *
	 * @return array<int,array>
	 */
	public static function eventos(): array {
		$agendas = wp_get_schedules();
		$agora   = time();
		$saida   = array();

		foreach ( (array) _get_cron_array() as $quando => $ganchos ) {
			foreach ( (array) $ganchos as $gancho => $eventos ) {
				foreach ( (array) $eventos as $evento ) {
					$agenda  = $evento['schedule'] ?? false;
					$atraso  = $agora - (int) $quando;
					$saida[] = array(
						'gancho'      => (string) $gancho,
						'proxima'     => Formato::data( (int) $quando ),
						'recorrencia' => $agenda ? (string) ( $agendas[ $agenda ]['display'] ?? $agenda ) : __( 'Uma vez', 'cedu-wp-analytics' ),
						'intervalo_h' => isset( $evento['interval'] ) ? round( (int) $evento['interval'] / HOUR_IN_SECONDS, 2 ) : null,
						'atrasado'    => $atraso > self::ATRASO,
						'atraso_min'  => $atraso > 0 ? (int) floor( $atraso / MINUTE_IN_SECONDS ) : 0,
						'argumentos'  => count( (array) ( $evento['args'] ?? array() ) ),
						'tem_funcao'  => has_action( (string) $gancho ) !== false,
					);
				}
			}
		}

		return $saida;
	}

	/**
	 * Quantidade de eventos atrasados há mais de uma hora.
	 *
	 * @return int
	 */
	public static function atrasados(): int {
		$limite = time() - self::ATRASO;
		$total  = 0;
		foreach ( (array) _get_cron_array() as $quando => $ganchos ) {
			if ( (int) $quando >= $limite ) {
				break; // O array vem ordenado por horário.
			}
			foreach ( (array) $ganchos as $eventos ) {
				$total += count( (array) $eventos );
			}
		}
		return $total;
	}
}
