<?php
/**
 * Plugin Name:       CEdu WP Analytics
 * Plugin URI:        https://github.com/alxmqsjr/cedu-wp-analytics
 * Description:       Painel de dados do portal para administradores: indicadores, gráficos e tabelas com filtros, e exportação de qualquer recorte em XLSX ou CSV.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Author:            Alexandre Marques
 * Author URI:        https://github.com/alxmqsjr
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cedu-wp-analytics
 * Domain Path:       /languages
 * Update URI:        https://github.com/alxmqsjr/cedu-wp-analytics
 *
 * @package CeduWPA
 * @author  Alexandre Marques
 */

namespace CeduWPA;

defined( 'ABSPATH' ) || exit;

const VERSAO    = '1.0.0';
const VERSAO_BD = '6';
const ARQUIVO   = __FILE__;
const DIR       = __DIR__;
const DOMINIO   = 'cedu-wp-analytics';

require_once DIR . '/includes/class-carregador.php';

Carregador::registrar();

register_activation_hook( ARQUIVO, array( Instalador::class, 'ativar' ) );
register_deactivation_hook( ARQUIVO, array( Instalador::class, 'desativar' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'iniciar' ) );
