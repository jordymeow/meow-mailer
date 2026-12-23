<?php
/*
Plugin Name: Meow Mailer
Description: Simple, reliable SMTP & email provider connector for WordPress, with a beautiful email log, offline mode, and one-click resend. Pick one provider, set it up once, and stop worrying about deliverability.
Version: 1.0.3
Author: Jordy Meow
Author URI: https://meowapps.com
Text Domain: meow-mailer
Domain Path: /languages
Requires at least: 6.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Dual licensed under the MIT and GPL licenses:
http://www.opensource.org/licenses/mit-license.php
http://www.gnu.org/licenses/gpl.html
*/

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MWMAIL_VERSION', '1.0.3' );
define( 'MWMAIL_PREFIX', 'mwmail' );
define( 'MWMAIL_DOMAIN', 'meow-mailer' );
define( 'MWMAIL_ENTRY', __FILE__ );
define( 'MWMAIL_PATH', dirname( __FILE__ ) );
define( 'MWMAIL_URL', plugin_dir_url( __FILE__ ) );

/**
 * Database schema for the email logs.
 *
 * ⚠️ Bump MWMAIL_DB_LOGS_VERSION (in classes/modules/logs.php) when you change this.
 */
define( 'MWMAIL_LOG_COLUMNS', [
  'id'          => 'BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT',
  'created'     => 'DATETIME NOT NULL',
  'email_to'    => 'TEXT NOT NULL',
  'email_from'  => "VARCHAR(255) NOT NULL DEFAULT ''",
  'subject'     => 'TEXT NOT NULL',
  'headers'     => 'LONGTEXT NOT NULL',
  'body'        => 'LONGTEXT NOT NULL',
  'attachments' => 'TEXT NOT NULL',
  // The attached files themselves, as JSON with base64 content, so a resend can
  // carry them. Only filled when "Keep Attachments" is on, and emptied again by
  // the daily prune well before the log row itself expires.
  'files'       => 'LONGBLOB NULL',
  'provider'    => "VARCHAR(50) NOT NULL DEFAULT ''",
  'status'      => "VARCHAR(20) NOT NULL DEFAULT ''",
  'error'       => 'TEXT NOT NULL',
  'retries'     => 'SMALLINT(6) NOT NULL DEFAULT 0',
  // What the provider reported after accepting the email, from its webhooks: the ID it
  // gave the email (several, space separated, when it gives one per recipient), then
  // delivered / bounced / complained, with the reason when there is one.
  'message_id'    => "VARCHAR(255) NOT NULL DEFAULT ''",
  'delivery'      => "VARCHAR(20) NOT NULL DEFAULT ''",
  'delivery_note' => 'TEXT NULL',
] );

require_once( MWMAIL_PATH . '/classes/init.php' );
require_once( MWMAIL_PATH . '/classes/load.php' );
