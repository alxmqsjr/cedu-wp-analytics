<?php
/**
 * WP Activity Log (WSAL): só a verificação de que o registro de auditoria está ativo.
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA\Fontes;

defined( 'ABSPATH' ) || exit;

/**
 * A Segurança avisa quando o site não tem nem Wordfence nem registro de auditoria ativos.
 */
final class Auditoria {

	/**
	 * Se o plugin está ativo.
	 *
	 * @return bool
	 */
	public static function ativo(): bool {
		return defined( 'WSAL_VERSION' ) || class_exists( 'WpSecurityAuditLog' );
	}
}
