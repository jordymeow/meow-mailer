<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Detects other mail plugins already configured on this site and copies their
 * settings into Meow Mailer, so switching never means re-entering credentials.
 * Everything happens server-side: the other plugin's secrets go straight from
 * its options row into ours, without ever traveling through the browser.
 */
class Meow_MWMAIL_Modules_Importer {

  private $core;

  // WP Mail SMTP and Easy WP SMTP are made by the same company and store their
  // settings in the same shape, so one mapper covers both. Mailgun's official
  // plugin has a shape of its own, hence its own mapper.
  const SOURCES = [
    'wp-mail-smtp' => [ 'name' => 'WP Mail SMTP', 'option' => 'wp_mail_smtp', 'mapper' => 'map_wpms', 'key_constant' => 'WPMS_CRYPTO_KEY' ],
    'easy-wp-smtp' => [ 'name' => 'Easy WP SMTP', 'option' => 'easy_wp_smtp', 'mapper' => 'map_wpms', 'key_constant' => 'EASY_WP_SMTP_CRYPTO_KEY' ],
    'mailgun'      => [ 'name' => 'Mailgun',      'option' => 'mailgun',      'mapper' => 'map_mailgun' ],
  ];

  public function __construct( $core ) {
    $this->core = $core;
  }

  /**
   * The sources worth offering: their settings exist, their mailer has a Meow
   * Mailer equivalent, and the credentials that matter are actually readable.
   * A setup living in wp-config constants or encrypted by a Pro version is
   * silently skipped rather than offered as an import that would come up empty.
   */
  public function detect() {
    $found = [];
    foreach ( array_keys( self::SOURCES ) as $key ) {
      $mapped = $this->map( $key );
      if ( ! $mapped ) {
        continue;
      }
      $found[] = [
        'source'   => $key,
        'name'     => self::SOURCES[ $key ]['name'],
        'provider' => $mapped['provider'],
        // Whether the plugin is still running, so the UI can suggest deactivating
        // it once its settings have moved over.
        'active'   => $this->is_active( $key ),
      ];
    }
    return $found;
  }

  /** Copy one source's settings into ours. Returns what happened, or a WP_Error. */
  public function import( $source_key ) {
    $mapped = $this->map( $source_key );
    if ( ! $mapped ) {
      return new WP_Error( 'mwmail_import', __( 'Nothing importable was found for this plugin.', 'meow-mailer' ) );
    }

    $incoming = [
      'provider'  => $mapped['provider'],
      'providers' => [ $mapped['provider'] => $mapped['creds'] ],
    ];

    // Their sender comes along too, but never over an address already chosen here:
    // what the admin typed themselves beats what another plugin remembered.
    if ( $mapped['from_email'] && ! $this->core->get_option( 'from_email' ) ) {
      $incoming['from_email'] = $mapped['from_email'];
      $incoming['force_from'] = $mapped['force_from'];
    }
    if ( $mapped['from_name'] && ! $this->core->get_option( 'from_name' ) ) {
      $incoming['from_name'] = $mapped['from_name'];
    }

    // Same path as a file import: whitelist the fields, respect network locks.
    $clean  = $this->core->filter_known_options( $incoming );
    $merged = $this->core->merge_options( $this->core->strip_locked_options( $clean ) );
    $this->core->update_options( $merged );

    return [ 'provider' => $mapped['provider'], 'warnings' => $mapped['warnings'] ];
  }

  private function is_active( $source_key ) {
    if ( $source_key === 'wp-mail-smtp' ) {
      return function_exists( 'wp_mail_smtp' );
    }
    if ( $source_key === 'easy-wp-smtp' ) {
      return function_exists( 'easy_wp_smtp' );
    }
    if ( $source_key === 'mailgun' ) {
      return class_exists( 'Mailgun' );
    }
    return false;
  }

  /**
   * Read a source's stored settings and translate them into ours. Null whenever
   * there is nothing there, the mailer has no equivalent, or the credentials
   * that matter are missing: in all three cases there is nothing to offer.
   */
  private function map( $source_key ) {
    $source = self::SOURCES[ $source_key ] ?? null;
    if ( ! $source ) {
      return null;
    }
    $data = get_option( $source['option'], null );
    if ( ! is_array( $data ) ) {
      return null;
    }
    $mapper = $source['mapper'];
    return $this->$mapper( $data, $source );
  }

  /**
   * WP Mail SMTP and Easy WP SMTP encrypt the SMTP password (sodium secretbox, the
   * nonce in front, all base64), with a key from a wp-config constant or their
   * "<option>_mail_key" option. Copying it as-is imported a password that could
   * never log in. Read it the way they do: anything that does not decrypt is
   * returned unchanged, which also covers passwords saved before they encrypted.
   */
  private static function wpms_password( $stored, $source ) {
    if ( $stored === '' || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
      return $stored;
    }
    if ( defined( $source['key_constant'] ) ) {
      $key = constant( $source['key_constant'] );
    } else {
      $option = get_option( $source['option'] . '_mail_key' );
      $key = $option === false ? '' : base64_decode( $option );
    }
    $decoded = base64_decode( $stored, true );
    if ( ! $key || $decoded === false || strlen( $decoded ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
      return $stored;
    }
    try {
      $plain = sodium_crypto_secretbox_open(
        substr( $decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
        substr( $decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
        $key
      );
    } catch ( \Throwable $e ) {
      return $stored;
    }
    return $plain === false ? $stored : $plain;
  }

  /** Their 'yes'/'no' of older versions and the booleans of newer ones, as one bool. */
  private static function truthy( $value ) {
    return $value === true || $value === 1 || $value === '1' || $value === 'yes' || $value === 'on';
  }

  /**
   * A Mailgun plugin setting, whichever way it was set: the plugin lets a
   * wp-config constant win over the stored option, so we read it the same way
   * or we would import an empty string over a working setup.
   */
  private static function mailgun_setting( $data, $key, $constant ) {
    if ( defined( $constant ) && constant( $constant ) ) {
      return constant( $constant );
    }
    return $data[ $key ] ?? '';
  }

  /**
   * The official Mailgun plugin. It sends either through the HTTP API or through
   * Mailgun's SMTP endpoint, and those are two different providers here.
   */
  private function map_mailgun( $data ) {
    $region  = strtolower( (string) self::mailgun_setting( $data, 'region', 'MAILGUN_REGION' ) ) === 'eu' ? 'eu' : 'us';
    $use_api = self::truthy( self::mailgun_setting( $data, 'useAPI', 'MAILGUN_USEAPI' ) );

    if ( $use_api ) {
      $provider = 'mailgun';
      $creds    = [
        'api_key' => (string) self::mailgun_setting( $data, 'apiKey', 'MAILGUN_APIKEY' ),
        'domain'  => (string) self::mailgun_setting( $data, 'domain', 'MAILGUN_DOMAIN' ),
        'region'  => $region,
      ];
    } else {
      // SMTP mode: the credentials are a mailbox, not an API key, so this lands
      // on our plain SMTP provider pointed at Mailgun's endpoint.
      $sectype  = strtolower( (string) self::mailgun_setting( $data, 'sectype', 'MAILGUN_SECTYPE' ) ) === 'ssl' ? 'ssl' : 'tls';
      $provider = 'smtp';
      $creds    = [
        'host'       => $region === 'eu' ? 'smtp.eu.mailgun.org' : 'smtp.mailgun.org',
        'port'       => $sectype === 'ssl' ? 465 : 587,
        'encryption' => $sectype,
        'autotls'    => true,
        'auth'       => true,
        'username'   => (string) self::mailgun_setting( $data, 'username', 'MAILGUN_USERNAME' ),
        'password'   => (string) self::mailgun_setting( $data, 'password', 'MAILGUN_PASSWORD' ),
      ];
      if ( empty( $creds['username'] ) || empty( $creds['password'] ) ) {
        return null;
      }
    }

    foreach ( $this->required_fields( $provider ) as $field ) {
      if ( empty( $creds[ $field ] ) ) {
        return null;
      }
    }

    return [
      'provider'   => $provider,
      'creds'      => $creds,
      'from_email' => sanitize_email( (string) self::mailgun_setting( $data, 'from-address', 'MAILGUN_FROM_ADDRESS' ) ),
      'from_name'  => sanitize_text_field( (string) self::mailgun_setting( $data, 'from-name', 'MAILGUN_FROM_NAME' ) ),
      'force_from' => self::truthy( $data['override-from'] ?? false ),
      'warnings'   => [],
    ];
  }

  /** The WP Mail SMTP option shape (shared by Easy WP SMTP). */
  private function map_wpms( $data, $source ) {
    if ( empty( $data['mail']['mailer'] ) ) {
      return null;
    }
    // Mailers with no Meow Mailer equivalent (PHP mail, SMTP.com, SendLayer,
    // SparkPost…) are left out on purpose: an import must never half-work.
    $mailers = [
      'smtp'       => 'smtp',
      'mailgun'    => 'mailgun',
      'sendgrid'   => 'sendgrid',
      'sendinblue' => 'brevo',
      'postmark'   => 'postmark',
      'amazonses'  => 'ses',
      'gmail'      => 'gmail',
      'outlook'    => 'outlook',
      'zoho'       => 'zoho',
      'smtp2go'    => 'smtp2go',
      'mailjet'    => 'mailjet',
      'resend'     => 'resend',
      'mailersend' => 'mailersend',
    ];
    $mailer   = (string) $data['mail']['mailer'];
    $provider = $mailers[ $mailer ] ?? null;
    if ( ! $provider ) {
      return null;
    }

    $src      = is_array( $data[ $mailer ] ?? null ) ? $data[ $mailer ] : [];
    $creds    = [];
    $warnings = [];

    switch ( $provider ) {
      case 'smtp':
        $creds = [
          'host'       => (string) ( $src['host'] ?? '' ),
          'port'       => intval( $src['port'] ?? 0 ) ?: 587,
          'encryption' => in_array( $src['encryption'] ?? '', [ 'tls', 'ssl', 'none' ], true ) ? $src['encryption'] : 'none',
          'autotls'    => self::truthy( $src['autotls'] ?? true ),
          'auth'       => self::truthy( $src['auth'] ?? true ),
          'username'   => (string) ( $src['user'] ?? '' ),
          'password'   => self::wpms_password( (string) ( $src['pass'] ?? '' ), $source ),
        ];
        break;
      case 'mailgun':
        $creds = [
          'api_key' => (string) ( $src['api_key'] ?? '' ),
          'domain'  => (string) ( $src['domain'] ?? '' ),
          'region'  => strtolower( (string) ( $src['region'] ?? '' ) ) === 'eu' ? 'eu' : 'us',
        ];
        break;
      case 'brevo':
      case 'sendgrid':
      case 'smtp2go':
      case 'resend':
      case 'mailersend':
        $creds = [ 'api_key' => (string) ( $src['api_key'] ?? '' ) ];
        break;
      case 'mailjet':
        $creds = [
          'api_key'    => (string) ( $src['api_key'] ?? '' ),
          'secret_key' => (string) ( $src['secret_key'] ?? '' ),
        ];
        break;
      case 'postmark':
        $creds = [ 'server_token' => (string) ( $src['server_api_token'] ?? '' ) ];
        if ( ! empty( $src['message_stream'] ) ) {
          $creds['message_stream'] = (string) $src['message_stream'];
        }
        break;
      case 'ses':
        // Their naming, not a mix-up: WP Mail SMTP stores the IAM pair under
        // client_id / client_secret.
        $creds = [
          'access_key' => (string) ( $src['client_id'] ?? '' ),
          'secret_key' => (string) ( $src['client_secret'] ?? '' ),
          'region'     => (string) ( $src['region'] ?? 'us-east-1' ),
        ];
        break;
      case 'gmail':
      case 'outlook':
      case 'zoho':
        $creds = [
          'client_id'     => (string) ( $src['client_id'] ?? '' ),
          'client_secret' => (string) ( $src['client_secret'] ?? '' ),
        ];
        if ( $provider === 'zoho' ) {
          $creds['datacenter'] = Meow_MWMAIL_Core::zoho_datacenter( (string) ( $src['domain'] ?? '' ) );
        }
        // The tokens themselves are bound to the other plugin's redirect URI, so
        // they cannot come along: only the app credentials do.
        $warnings[] = __( 'The account connection itself cannot be copied. Add the Meow Mailer redirect URI to your OAuth app, then connect your account again.', 'meow-mailer' );
        break;
    }

    foreach ( $this->required_fields( $provider ) as $field ) {
      if ( empty( $creds[ $field ] ) ) {
        return null;
      }
    }

    $mail = $data['mail'];
    return [
      'provider'   => $provider,
      'creds'      => $creds,
      'from_email' => sanitize_email( $mail['from_email'] ?? '' ),
      'from_name'  => sanitize_text_field( $mail['from_name'] ?? '' ),
      'force_from' => self::truthy( $mail['from_email_force'] ?? false ),
      'warnings'   => $warnings,
    ];
  }

  /** Without these, the imported provider could not send: don't offer it at all. */
  private function required_fields( $provider ) {
    switch ( $provider ) {
      case 'smtp':     return [ 'host' ];
      case 'mailgun':  return [ 'api_key', 'domain' ];
      case 'ses':      return [ 'access_key', 'secret_key' ];
      case 'mailjet':  return [ 'api_key', 'secret_key' ];
      case 'postmark': return [ 'server_token' ];
      case 'gmail':
      case 'outlook':
      case 'zoho':     return [ 'client_id', 'client_secret' ];
      default:         return [ 'api_key' ];
    }
  }
}
