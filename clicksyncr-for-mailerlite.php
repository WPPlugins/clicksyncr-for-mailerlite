<?php
/**
 * Plugin Name: ClickSyncr for MailerLite – Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable & Forminator
 * Plugin URI: https://clicksyncr.com/integrations/mailerlite
 * Description: Connect your forms to MailerLite. Sync every submission from Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Fluent Forms, Formidable, or Forminator to a MailerLite group as a subscriber, with field mapping and consent control.
 * Version: 26.12.19.11
 * Author: ClickSyncr
 * Author URI: https://profiles.wordpress.org/clicksyncr
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: clicksyncr-for-mailerlite
 * Domain Path: /languages
 * Requires at least: 6.7
 * Requires PHP: 7.4
 *
 * @package ClickSyncr_MailerLite
 * @since 26.08.08.15
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


define( 'SYNCR_ML_FILE', __FILE__ );
define( 'SYNCR_ML_DIR', plugin_dir_path( __FILE__ ) );
define( 'SYNCR_ML_URL', plugin_dir_url( __FILE__ ) );
define( 'SYNCR_ML_BASENAME', plugin_basename( __FILE__ ) );


require_once SYNCR_ML_DIR . 'includes/bootstrap.php';
