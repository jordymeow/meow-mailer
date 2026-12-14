<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meow_MWMAIL_Core {

  public $admin = null;
  public $rest = null;
  public $logs = null;
  public $mailer = null;
  public $phpmailer = null;
  public $alerts = null;
  public $notifications = null;
  public $is_rest = false;
  public $events = null;

  private $option_name = 'mwmail_options';

  // The network-mode flag. It decides *where* the options are stored, so it can
  // never live inside the options themselves, always at network level.
  private $network_option = 'mwmail_network';

  // Sent to the browser in place of a stored secret; on save, this value means
  // "keep the existing secret" so credentials never round-trip through the client.
  const SECRET_MASK = '••••••••';

  // Id of the newest failed email the admin acknowledged by dismissing the notice.
  const NOTICE_SEEN_OPTION = 'mwmail_failures_seen';

  public function __construct() {
    $this->is_rest = MeowKit_MWMAIL_Helpers::is_rest();

    // The logs module and the mailer dispatcher must exist on every request so that
    // wp_mail() is intercepted wherever it is called.
    $this->logs      = new Meow_MWMAIL_Modules_Logs( $this );
    $this->mailer    = new Meow_MWMAIL_Modules_Mailer( $this );
    $this->phpmailer = new Meow_MWMAIL_Modules_Phpmailer( $this );
    $this->alerts    = new Meow_MWMAIL_Modules_Alerts( $this );
    $this->events    = new Meow_MWMAIL_Modules_Events( $this );

    // Also on every request: the core notifications it suppresses are triggered from
    // the front-end (a comment, a registration) as often as from the admin.
    $this->notifications = new Meow_MWMAIL_Modules_Notifications( $this );

    // Daily prune of old logs (when a retention is configured).
    add_action( 'mwmail_prune_logs', [ $this, 'prune_logs' ] );
    if ( ! wp_next_scheduled( 'mwmail_prune_logs' ) ) {
      wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mwmail_prune_logs' );
    }

    add_action( 'init', [ $this, 'init' ] );
  }

  public function init() {
    if ( is_admin() ) {
      $this->admin = new Meow_MWMAIL_Admin( $this );
    }
    if ( $this->is_rest ) {
      $this->rest = new Meow_MWMAIL_Rest( $this );
    }
  }

  #region Access & Security

  public function can_access_settings() {
    return apply_filters( 'mwmail_allow_setup', current_user_can( 'manage_options' ) );
  }

  /**
   * Reading a shared group is enough to see it; changing it is not. A site admin
   * saving a shared group would silently reconfigure every other site of the
   * network, so only a network admin may write those. Groups that are not shared
   * still belong to the site, and its admin keeps full control of them.
   */
  public function can_edit_group( $group ) {
    if ( ! $this->can_access_settings() ) {
      return false;
    }
    if ( ! $this->is_group_shared( $group ) ) {
      return true; // the site owns this group outright
    }
    // A shared group belongs to the network, and the network is configured from
    // the main site. Even a super admin does not edit it from a subsite, where
    // it would look like a local change but affect everyone.
    return is_super_admin() && is_main_site();
  }


  #endregion

  #region Network (Multisite)

  /**
   * The option groups that can be shared network-wide. 'provider' is what shared
   * settings *means*, that is, set the provider up once for the whole network, so it is
   * always shared once the mode is on. The other two are opt-in: a network often
   * wants one mail account but a different sender per site.
   *
   * Logs are never in here: each site has its own table and always sees only its
   * own emails.
   */
  const NETWORK_GROUPS = [
    'provider' => [ 'provider', 'fallback_provider', 'fallback_from_email', 'fallback_from_name', 'route_from', 'route_provider', 'providers', 'encrypt_secrets' ],
    'sender'   => [ 'from_email', 'from_name', 'force_from', 'reply_to', 'return_path' ],
    'delivery' => [ 'logs_enabled', 'log_body', 'store_attachments', 'log_retention_days', 'send_in_background', 'max_per_second', 'log_newsletters' ],
  ];

  /** The groups that are shareable on top of 'provider'. */
  const NETWORK_OPTIONAL_GROUPS = [ 'sender', 'delivery' ];

  /**
   * Network mode: the provider (and optionally more) comes from one shared
   * configuration instead of this site's own. Off is the default, and makes
   * every site behave exactly like a standalone install.
   */
  public function is_network_mode() {
    return is_multisite() && is_array( get_site_option( $this->network_option, false ) );
  }

  /** Which groups are currently read from the network store. */
  public function network_groups() {
    if ( ! $this->is_network_mode() ) {
      return [];
    }
    $stored = get_site_option( $this->network_option, [] );
    $groups = [ 'provider' ];
    foreach ( self::NETWORK_OPTIONAL_GROUPS as $group ) {
      if ( ! empty( $stored[ $group ] ) ) {
        $groups[] = $group;
      }
    }
    return $groups;
  }

  public function is_group_shared( $group ) {
    return in_array( $group, $this->network_groups(), true );
  }

  /** Everything the admin app needs to render the multisite state. */
  public function network_state() {
    $shared = [];
    $can_edit = [];
    foreach ( array_keys( self::NETWORK_GROUPS ) as $group ) {
      $shared[ $group ]   = $this->is_group_shared( $group );
      $can_edit[ $group ] = $this->can_edit_group( $group );
    }
    return [
      'is_multisite'   => is_multisite(),
      'is_super_admin' => is_super_admin(),
      'is_main_site'   => is_main_site(),
      'site_count'     => is_multisite() ? (int) get_blog_count() : 1,
      'enabled'        => $this->is_network_mode(),
      'shared'         => $shared,
      'can_edit'       => $can_edit,
      // Where the shared configuration actually lives, for the "managed there" link.
      'config_url'     => is_multisite()
        ? get_admin_url( get_main_site_id(), 'admin.php?page=mwmail_settings' ) : '',
    ];
  }

  /** Every option name that currently lives in the network store. */
  private function shared_keys() {
    $keys = [];
    foreach ( $this->network_groups() as $group ) {
      $keys = array_merge( $keys, self::NETWORK_GROUPS[ $group ] );
    }
    return $keys;
  }

  /**
   * Turn sharing on/off, and pick which optional groups come along. Returns the
   * stored shape: false, or [ 'sender' => bool, 'delivery' => bool ].
   */
  public function set_network_mode( $enabled, $groups = [] ) {
    if ( ! is_multisite() ) {
      return false;
    }
    if ( ! $enabled ) {
      update_site_option( $this->network_option, false );
      return false;
    }

    $was     = $this->network_groups();
    $network = $this->read_options( true );
    $site    = $this->read_options( false );

    // Seed each group from this site as it starts being shared. Without this the
    // network store would hand every site an empty (or long-stale) config, and
    // mail would break network-wide the moment the switch is flipped.
    $becoming = [ 'provider' ];
    foreach ( self::NETWORK_OPTIONAL_GROUPS as $group ) {
      if ( ! empty( $groups[ $group ] ) ) {
        $becoming[] = $group;
      }
    }
    foreach ( array_diff( $becoming, $was ) as $group ) {
      foreach ( self::NETWORK_GROUPS[ $group ] as $key ) {
        if ( array_key_exists( $key, $site ) ) {
          $network[ $key ] = $site[ $key ];
        }
      }
    }
    update_site_option( $this->option_name, $network );

    $stored = [];
    foreach ( self::NETWORK_OPTIONAL_GROUPS as $group ) {
      $stored[ $group ] = ! empty( $groups[ $group ] );
    }
    update_site_option( $this->network_option, $stored );
    return $stored;
  }

  #endregion

  #region Options

  public function list_options() {
    return [
      // 'none' = stay out of the way (don't touch wp_mail). 'offline' = log only,
      // never send. Anything else = route through that provider.
      'provider'           => 'none',
      // Only ever used when the provider above fails on a given email. 'none' = no
      // fallback, 'wordpress' = let WordPress send it the way it would without us.
      'fallback_provider'  => 'none',
      // Optional: the sender the fallback uses, for a backup account authenticated on
      // another domain (one shared domain across an agency's sites, say).
      'fallback_from_email' => '',
      'fallback_from_name'  => '',
      // Emails sent from these addresses (comma separated) go through route_provider
      // instead, a newsletter address through a bulk provider, say.
      'route_from'          => '',
      'route_provider'      => 'none',
      'from_email'         => '',
      'from_name'          => '',
      'force_from'         => false,
      'reply_to'           => '',
      // The envelope sender, where bounces are returned. Empty means the From
      // address, which is what a mail server uses when nothing says otherwise.
      'return_path'        => '',
      'logs_enabled'       => true,
      'log_body'           => true,
      // Off: emails carrying List-Unsubscribe (newsletters) are only logged when they fail.
      'log_newsletters'    => true,
      // Keep the attached files too, so a resend carries them. Off by default: it
      // puts real documents (invoices and the like) in the database, which is a
      // choice a site should make on purpose rather than discover.
      'store_attachments'  => false,
      'log_retention_days' => 0, // 0 = keep forever
      'send_in_background' => false,
      'max_per_second'     => 0, // 0 = as fast as WordPress sends
      // The secret in the delivery events webhook URLs, created when first shown.
      'events_token'       => '',
      // Mark the contacts behind bounces and spam complaints in FluentCRM.
      'events_fluentcrm'   => false,
      'alerts_enabled'     => false,
      'alerts_email'       => '', // empty = the site admin address
      'alerts_webhook'     => '', // empty = no webhook, the alerts and summary go by email only
      'summary_enabled'    => false,
      'summary_email'      => '', // empty = the site admin address
      'blocked_notifications' => [], // keys from Meow_MWMAIL_Modules_Notifications
      // Store passwords and API keys encrypted. Off by default: it depends on the
      // wp-config security keys staying the same, and only set_encryption() may
      // turn it on, after checking that there is something to encrypt with.
      'encrypt_secrets'    => false,
      'providers'          => $this->default_providers(),
    ];
  }

  public function default_providers() {
    return [
      'smtp'       => [ 'host' => '', 'port' => 587, 'encryption' => 'tls', 'autotls' => true, 'auth' => true, 'username' => '', 'password' => '' ],
      'smtp_secondary' => [ 'host' => '', 'port' => 587, 'encryption' => 'tls', 'autotls' => true, 'auth' => true, 'username' => '', 'password' => '' ],
      'mailgun'    => [ 'api_key' => '', 'domain' => '', 'region' => 'us', 'webhook_key' => '' ],
      'brevo'      => [ 'api_key' => '' ],
      'sendgrid'   => [ 'api_key' => '' ],
      'ses'        => [ 'access_key' => '', 'secret_key' => '', 'region' => 'us-east-1' ],
      'postmark'   => [ 'server_token' => '', 'message_stream' => 'outbound' ],
      'smtp2go'    => [ 'api_key' => '' ],
      'mailjet'    => [ 'api_key' => '', 'secret_key' => '' ],
      'resend'     => [ 'api_key' => '' ],
      'emailit'    => [ 'api_key' => '', 'webhook_key' => '' ],
      'mailersend' => [ 'api_key' => '' ],
      'maileroo'   => [ 'api_key' => '' ],
      'gmail'      => [ 'client_id' => '', 'client_secret' => '', 'access_token' => '', 'refresh_token' => '', 'expires' => 0 ],
      'outlook'    => [ 'client_id' => '', 'client_secret' => '', 'tenant' => 'common', 'access_token' => '', 'refresh_token' => '', 'expires' => 0 ],
      // App-only: token_for ties the cached token to the credentials that fetched it.
      'microsoft'  => [ 'tenant' => '', 'client_id' => '', 'auth' => 'certificate', 'certificate' => '', 'client_secret' => '', 'mailbox' => '', 'access_token' => '', 'expires' => 0, 'token_for' => '' ],
      'zoho'     => [ 'client_id' => '', 'client_secret' => '', 'datacenter' => 'zoho.com', 'access_token' => '', 'refresh_token' => '', 'expires' => 0, 'account_id' => '', 'addresses' => [], 'primary_address' => '' ],
      'zeptomail' => [ 'api_key' => '', 'region' => 'com' ],
    ];
  }

  /** Providers whose endpoints are authorized through OAuth rather than a key. */
  const OAUTH_PROVIDERS = [ 'gmail', 'outlook', 'zoho' ];

  /** The name a provider goes by in the UI (the same list as PROVIDERS in app/js/providers.js). */
  public static function provider_label( $key ) {
    $labels = [
      'wordpress'  => 'WordPress (Server Mail)',
      'smtp'       => 'Generic SMTP',
      'smtp_secondary' => 'Generic SMTP (Second Server)',
      'mailgun'    => 'Mailgun',
      'brevo'      => 'Brevo',
      'sendgrid'   => 'SendGrid',
      'ses'        => 'Amazon SES',
      'postmark'   => 'Postmark',
      'smtp2go'    => 'SMTP2GO',
      'mailjet'    => 'Mailjet',
      'resend'     => 'Resend',
      'emailit'    => 'Emailit',
      'mailersend' => 'MailerSend',
      'maileroo'   => 'Maileroo',
      'gmail'      => 'Gmail / Google Workspace',
      'outlook'    => 'Microsoft 365 / Outlook',
      'microsoft'  => 'Microsoft 365 (App-only)',
      'zoho'       => 'Zoho Mail',
      'zeptomail'  => 'ZeptoMail (Zoho CPaaS)',
    ];
    return $labels[ $key ] ?? (string) $key;
  }

  /**
   * The saved value that varies a provider's OAuth URLs: the Microsoft tenant, or
   * the Zoho data center. Kept here so the REST builder and the admin callback
   * cannot drift apart and produce a token request aimed at the wrong host.
   */
  public static function oauth_variant( $creds ) {
    return $creds['tenant'] ?? $creds['datacenter'] ?? '';
  }

  /**
   * OAuth endpoints/scope per provider. Both the REST auth-url builder and the
   * admin callback use this so the two stay in sync.
   */
  public static function oauth_config( $provider, $variant = '' ) {
    if ( $provider === 'gmail' ) {
      return [
        'auth'  => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token' => 'https://oauth2.googleapis.com/token',
        'scope' => 'https://www.googleapis.com/auth/gmail.send',
        'extra' => [ 'access_type' => 'offline', 'prompt' => 'consent' ],
      ];
    }
    if ( $provider === 'outlook' ) {
      $tenant = $variant ?: 'common';
      return [
        'auth'  => "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/authorize",
        'token' => "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token",
        'scope' => 'https://graph.microsoft.com/Mail.Send offline_access',
        'extra' => [ 'response_mode' => 'query', 'prompt' => 'consent' ],
      ];
    }
    if ( $provider === 'zoho' ) {
      // Zoho keeps each region's accounts on its own host and they do not share
      // data, so the whole flow has to happen on the user's own data center.
      $dc = self::zoho_datacenter( $variant );
      return [
        'auth'  => "https://accounts.{$dc}/oauth/v2/auth",
        'token' => "https://accounts.{$dc}/oauth/v2/token",
        'scope' => 'ZohoMail.messages.CREATE,ZohoMail.accounts.READ',
        'extra' => [ 'access_type' => 'offline', 'prompt' => 'consent' ],
      ];
    }
    return null;
  }

  /** The Zoho data centers, as their domain suffix. Anything else falls back to the US one. */
  public static function zoho_datacenters() {
    return [ 'zoho.com', 'zoho.eu', 'zoho.in', 'zoho.com.au', 'zoho.jp', 'zoho.com.cn', 'zohocloud.ca' ];
  }

  public static function zoho_datacenter( $value ) {
    return in_array( $value, self::zoho_datacenters(), true ) ? $value : 'zoho.com';
  }

  /** Raw stored options, from this site or from the network. */
  private function read_options( $network ) {
    $options = $network
      ? get_site_option( $this->option_name, [] )
      : get_option( $this->option_name, [] );
    return is_array( $options ) ? $options : [];
  }

  public function get_all_options() {
    $options = $this->read_options( false );

    // Shared groups override this site's own values, group by group. Anything not
    // shared stays exactly as the site stored it.
    $shared_keys = $this->shared_keys();
    if ( ! empty( $shared_keys ) ) {
      $shared = $this->read_options( true );
      foreach ( $shared_keys as $key ) {
        if ( array_key_exists( $key, $shared ) ) {
          $options[ $key ] = $shared[ $key ];
        }
      }
    }

    $defaults = $this->list_options();
    $options  = array_merge( $defaults, $options );

    // Deep-merge the providers so newly-added providers always have their defaults.
    $options['providers'] = is_array( $options['providers'] ) ? $options['providers'] : [];
    foreach ( $defaults['providers'] as $key => $fields ) {
      $options['providers'][ $key ] = array_merge( $fields, $options['providers'][ $key ] ?? [] );
    }
    return $this->decrypt_secrets( $options );
  }

  public function get_option( $option, $default = null ) {
    $options = $this->get_all_options();
    return $options[ $option ] ?? $default;
  }

  /** Credential fields that must never be exposed to the browser. */
  public function secret_fields() {
    return [ 'password', 'api_key', 'secret_key', 'server_token', 'client_secret', 'certificate', 'access_token', 'refresh_token', 'webhook_key' ];
  }

  /**
   * The provider fields a wp-config.php constant is in charge of, as provider => [ field, ... ].
   * Names only: the values stay in wp-config.php and never reach the browser. Without
   * this the settings screen sees an empty field, and reads a provider that sends
   * perfectly well as one that was never set up.
   */
  public function constant_fields() {
    $out = [];
    foreach ( $this->get_all_options()['providers'] as $provider => $fields ) {
      foreach ( array_keys( (array) $fields ) as $field ) {
        if ( defined( 'MWMAIL_' . strtoupper( $provider ) . '_' . strtoupper( $field ) ) ) {
          $out[ $provider ][] = $field;
        }
      }
    }
    return $out;
  }

  /** Options safe to send to the client: stored secrets replaced by a mask. */
  public function get_masked_options() {
    $options = $this->get_all_options();
    $secrets = $this->secret_fields();
    foreach ( $options['providers'] as $provider => $fields ) {
      foreach ( $secrets as $field ) {
        if ( ! empty( $fields[ $field ] ) ) {
          $options['providers'][ $provider ][ $field ] = self::SECRET_MASK;
        }
      }
    }
    return $options;
  }

  /**
   * Merge an options payload coming from the client into the stored options.
   * Providers are deep-merged and masked secrets are preserved, so the UI can
   * re-save the whole object without ever wiping a credential or OAuth token.
   */
  public function merge_options( $incoming ) {
    $merged  = $this->get_all_options();
    $secrets = $this->secret_fields();

    foreach ( (array) $incoming as $key => $value ) {
      // Only set_encryption() flips this, after its checks. The client sends the
      // whole options object back on every save, so it has to be ignored here.
      if ( $key === 'encrypt_secrets' ) {
        continue;
      }
      if ( $key === 'providers' && is_array( $value ) ) {
        foreach ( $value as $provider => $fields ) {
          if ( ! is_array( $fields ) ) {
            continue;
          }
          $merged['providers'][ $provider ] = $merged['providers'][ $provider ] ?? [];
          foreach ( $fields as $field => $field_value ) {
            if ( in_array( $field, $secrets, true ) && $field_value === self::SECRET_MASK ) {
              continue; // keep the existing secret
            }
            $merged['providers'][ $provider ][ $field ] = $field_value;
          }
        }
      } else {
        $merged[ $key ] = $value;
      }
    }
    return $merged;
  }

  /**
   * Credentials for a provider, allowing PHP constants to override what's in the
   * database (so secrets can live in wp-config.php instead of the options table).
   * Constant name pattern: MWMAIL_<PROVIDER>_<FIELD>, e.g. MWMAIL_SMTP_PASSWORD.
   */
  public function get_provider_options( $provider ) {
    $all    = $this->get_all_options();
    $fields = $all['providers'][ $provider ] ?? [];
    foreach ( $fields as $field => $value ) {
      $const = 'MWMAIL_' . strtoupper( $provider ) . '_' . strtoupper( $field );
      if ( defined( $const ) ) {
        $fields[ $field ] = constant( $const );
      }
    }
    return $fields;
  }

  public function update_options( $options ) {
    $options     = $this->encrypt_secrets( $options );
    $shared_keys = $this->shared_keys();
    if ( empty( $shared_keys ) ) {
      update_option( $this->option_name, $options, false );
      return $this->get_all_options();
    }

    // Route each option to the store that owns it, so a shared group is written
    // once for the network while the rest stays on this site.
    $network = $this->read_options( true );
    $site    = $this->read_options( false );
    foreach ( $options as $key => $value ) {
      if ( in_array( $key, $shared_keys, true ) ) {
        $network[ $key ] = $value;
      }
      else {
        $site[ $key ] = $value;
      }
    }
    update_site_option( $this->option_name, $network );
    update_option( $this->option_name, $site, false );
    return $this->get_all_options();
  }

  /**
   * Drop the options the current user may not write. A site admin can still save
   * the groups their site owns; the shared ones are silently left untouched.
   */
  public function strip_locked_options( $options ) {
    foreach ( self::NETWORK_GROUPS as $group => $keys ) {
      if ( $this->can_edit_group( $group ) ) {
        continue;
      }
      foreach ( $keys as $key ) {
        unset( $options[ $key ] );
      }
    }
    return $options;
  }

  public function update_option( $option, $value ) {
    $options            = $this->get_all_options();
    $options[ $option ] = $value;
    return $this->update_options( $options );
  }

  /**
   * Keep only the options this plugin actually defines, provider credentials field by
   * field. An import is a file the admin picked off their own disk, and without this
   * whatever it happened to contain would be written into the options row and then
   * travel onwards into every later export.
   */
  public function filter_known_options( $incoming ) {
    if ( ! is_array( $incoming ) ) {
      return [];
    }
    $defaults = $this->list_options();
    $clean    = [];

    foreach ( $incoming as $key => $value ) {
      // 'providers' is a map of maps, so it is rebuilt below rather than copied.
      if ( $key !== 'providers' && array_key_exists( $key, $defaults ) ) {
        $clean[ $key ] = $value;
      }
    }

    if ( ! empty( $incoming['providers'] ) && is_array( $incoming['providers'] ) ) {
      foreach ( $defaults['providers'] as $provider => $fields ) {
        $given = $incoming['providers'][ $provider ] ?? null;
        if ( ! is_array( $given ) ) {
          continue;
        }
        foreach ( array_keys( $fields ) as $field ) {
          if ( array_key_exists( $field, $given ) ) {
            $clean['providers'][ $provider ][ $field ] = $given[ $field ];
          }
        }
      }
    }

    return $clean;
  }

  public function reset_options() {
    // A site admin resetting only clears the groups their site actually owns.
    return $this->update_options( $this->strip_locked_options( $this->list_options() ) );
  }

  #endregion

  #region Encryption

  // What an encrypted value starts with in the options row. Anything without it is
  // plain text, which is how installs from before encryption (and after turning it
  // off) keep working with no migration step.
  const CIPHER_PREFIX = 'mwmail:v1:';

  // provider => [ field => reason ] for the stored secrets the current key cannot
  // open. Refreshed on every read of the options.
  private $unreadable = [];

  /**
   * The key the secrets are encrypted with, or null when there is nothing safe to
   * derive it from. MWMAIL_ENCRYPTION_KEY wins, so a site whose security keys get
   * rotated can pin one. Otherwise it comes from two of the wp-config security keys,
   * hashed down to the size libsodium wants. Never wp_salt(): that quietly falls back
   * to a key stored in the database, which is exactly what this protects against.
   */
  private function encryption_key() {
    if ( defined( 'MWMAIL_ENCRYPTION_KEY' ) && is_string( MWMAIL_ENCRYPTION_KEY ) && MWMAIL_ENCRYPTION_KEY !== '' ) {
      $material = MWMAIL_ENCRYPTION_KEY;
    }
    else {
      foreach ( [ 'AUTH_KEY', 'SECURE_AUTH_KEY' ] as $name ) {
        $value = defined( $name ) ? constant( $name ) : '';
        if ( ! is_string( $value ) || $value === '' || $value === 'put your unique phrase here' ) {
          return null;
        }
      }
      $material = AUTH_KEY . '|' . SECURE_AUTH_KEY;
    }
    return hash( 'sha256', 'mwmail-secrets|' . $material, true );
  }

  /** Why encryption cannot be turned on here, or null when it can. */
  public function encryption_blocker() {
    if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
      return __( 'PHP on this server was built without the Sodium extension, which does the encrypting.', 'meow-mailer' );
    }
    if ( $this->encryption_key() === null ) {
      return __( 'AUTH_KEY and SECURE_AUTH_KEY in wp-config.php are missing or still set to their placeholder, so there is nothing safe to derive an encryption key from.', 'meow-mailer' );
    }
    return null;
  }

  // Stored with each value so a key that changed can be told apart from data that
  // was damaged. Short, since it only has to answer "same key or not".
  private function key_fingerprint( $key ) {
    return substr( hash( 'sha256', 'mwmail-fingerprint|' . $key ), 0, 8 );
  }

  public function is_encrypted_value( $value ) {
    return is_string( $value ) && strpos( $value, self::CIPHER_PREFIX ) === 0;
  }

  private function encrypt_value( $value, $key ) {
    $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $box   = sodium_crypto_secretbox( $value, $nonce, $key );
    return self::CIPHER_PREFIX . $this->key_fingerprint( $key ) . ':' . base64_encode( $nonce . $box );
  }

  /**
   * The plain text behind a stored value, as [ value, error ]. The error is 'key'
   * when it was encrypted under other security keys, 'corrupt' when the data itself
   * does not open. Memoized for the request: the options are read many times.
   */
  private function decrypt_value( $value, $key ) {
    static $cache = [];
    if ( isset( $cache[ $value ] ) ) {
      return $cache[ $value ];
    }
    $opened = [ null, 'corrupt' ];
    $parts  = explode( ':', substr( $value, strlen( self::CIPHER_PREFIX ) ), 2 );
    if ( count( $parts ) === 2 && function_exists( 'sodium_crypto_secretbox_open' ) ) {
      if ( $key === null || $parts[0] !== $this->key_fingerprint( $key ) ) {
        $opened = [ null, 'key' ];
      }
      else {
        $raw = base64_decode( $parts[1], true );
        if ( $raw !== false && strlen( $raw ) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
          $nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
          $plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, $key );
          if ( $plain !== false ) {
            $opened = [ $plain, null ];
          }
        }
      }
    }
    $cache[ $value ] = $opened;
    return $opened;
  }

  /** Replace the stored ciphertext of every secret by its plain text, noting what will not open. */
  private function decrypt_secrets( $options ) {
    $this->unreadable = [];
    $key = false; // derived on first use, since most installs have nothing encrypted
    foreach ( $options['providers'] as $provider => $fields ) {
      foreach ( $this->secret_fields() as $field ) {
        if ( ! $this->is_encrypted_value( $fields[ $field ] ?? null ) ) {
          continue;
        }
        if ( $key === false ) {
          $key = $this->encryption_key();
        }
        list( $plain, $error ) = $this->decrypt_value( $fields[ $field ], $key );
        if ( $error ) {
          // Left exactly as stored, ciphertext and all, so it round-trips through a
          // save intact and is still there to read the day the right keys come back.
          $this->unreadable[ $provider ][ $field ] = $error;
          continue;
        }
        $options['providers'][ $provider ][ $field ] = $plain;
      }
    }
    return $options;
  }

  /** The write-side twin: ciphertext for every secret when encryption is on, else untouched. */
  private function encrypt_secrets( $options ) {
    if ( empty( $options['encrypt_secrets'] ) || $this->encryption_blocker() !== null ) {
      return $options;
    }
    $key = $this->encryption_key();
    foreach ( ( $options['providers'] ?? [] ) as $provider => $fields ) {
      if ( ! is_array( $fields ) ) {
        continue;
      }
      foreach ( $this->secret_fields() as $field ) {
        $value = $fields[ $field ] ?? '';
        if ( ! is_string( $value ) || $value === '' || $this->is_encrypted_value( $value ) ) {
          continue;
        }
        $options['providers'][ $provider ][ $field ] = $this->encrypt_value( $value, $key );
      }
    }
    return $options;
  }

  /**
   * The secrets of $provider that cannot be used to send: unreadable in the database
   * and not overridden by a wp-config constant. Empty means the mailer can go ahead.
   */
  public function unreadable_secrets( $provider ) {
    $this->get_all_options();
    $fields = [];
    foreach ( array_keys( $this->unreadable[ $provider ] ?? [] ) as $field ) {
      if ( ! defined( 'MWMAIL_' . strtoupper( $provider ) . '_' . strtoupper( $field ) ) ) {
        $fields[] = $field;
      }
    }
    return $fields;
  }

  /** Everything the admin app and the notices need to show the state of encryption. */
  public function security_state() {
    $options = $this->get_all_options();
    return [
      'enabled'    => ! empty( $options['encrypt_secrets'] ),
      'blocker'    => $this->encryption_blocker(),
      'custom_key' => defined( 'MWMAIL_ENCRYPTION_KEY' ),
      'unreadable' => (object) $this->unreadable,
    ];
  }

  /**
   * Turn encryption on or off. On rewrites every stored secret as ciphertext, off
   * puts them back in plain text. A secret the current key cannot open has no plain
   * text to put back, so turning off clears it, and reports which ones.
   *
   * @return array|WP_Error  [ 'cleared' => [ provider => [ field, ... ] ] ]
   */
  public function set_encryption( $enabled ) {
    $enabled = (bool) $enabled;
    if ( $enabled ) {
      $blocker = $this->encryption_blocker();
      if ( $blocker !== null ) {
        return new WP_Error( 'mwmail_encryption', $blocker );
      }
      // A round trip before anything is written, so a broken Sodium build is found
      // here rather than by the next email.
      $key = $this->encryption_key();
      list( $probe, ) = $this->decrypt_value( $this->encrypt_value( 'probe', $key ), $key );
      if ( $probe !== 'probe' ) {
        return new WP_Error( 'mwmail_encryption', __( 'Encryption did not pass its self-test on this server, so nothing was changed.', 'meow-mailer' ) );
      }
    }

    $options = $this->get_all_options();
    $cleared = [];
    if ( ! $enabled ) {
      foreach ( $this->unreadable as $provider => $fields ) {
        foreach ( array_keys( $fields ) as $field ) {
          $options['providers'][ $provider ][ $field ] = '';
          $cleared[ $provider ][] = $field;
        }
      }
    }
    $options['encrypt_secrets'] = $enabled;
    $this->update_options( $options );
    return [ 'cleared' => $cleared ];
  }

  #endregion

  public function prune_logs() {
    if ( ! $this->logs ) {
      return;
    }
    $this->logs->fail_stale_pending();
    $days = intval( $this->get_option( 'log_retention_days', 0 ) );
    if ( $days > 0 ) {
      $this->logs->prune( $days );
    }
    // Stored attachments go earlier than the rows that carry them, and keep going
    // even when the logs are kept forever, which is the default.
    $this->logs->prune_files( Meow_MWMAIL_Modules_Logs::stored_days() );
  }

  public function log( $message ) {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
      // Intentional, and only when WP_DEBUG is on. Helps diagnose delivery issues.
      // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log, WordPress.PHP.DevelopmentFunctions.error_log_print_r
      error_log( '[Meow Mailer] ' . ( is_string( $message ) ? $message : print_r( $message, true ) ) );
    }
  }
}
