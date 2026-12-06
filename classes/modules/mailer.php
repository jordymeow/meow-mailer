<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * The dispatcher. Intercepts every wp_mail() call via `pre_wp_mail`, normalizes
 * the message, logs it, honours offline mode, and routes it to the one active
 * provider. This is the single code path for sending, logging and resending.
 */
class Meow_MWMAIL_Modules_Mailer {

  /** When this request last called a provider, for the Sending Speed setting. */
  private $last_send_at = 0.0;

  private $core = null;
  private $queue = [];           // emails deferred for background sending
  private $shutdown_hooked = false;
  private $bypass = false;       // let WordPress send this one itself
  private $own_action = false;   // we are the ones firing wp_mail_succeeded/failed

  // Which provider actually sent the last dispatched email. The return value only
  // says whether it went, and after a rescue that is not the same thing: the test
  // email needs to know who really sent it before it congratulates anyone.
  public $last_provider = null;
  // What the main provider answered when the fallback had to step in on the last
  // dispatch, empty otherwise. The log keeps it too, but the test button needs it
  // right away: a rescued test that only says "sent" hides the very error being tested for.
  public $last_error = '';

  public function __construct( $core ) {
    $this->core = $core;
    add_filter( 'pre_wp_mail', [ $this, 'pre_wp_mail' ], self::send_priority(), 2 );

    // With no provider chosen we stay out of the delivery path, but the log is
    // still worth keeping: watching what WordPress sends changes nothing about how
    // it is sent, and "why is my log empty" is otherwise the first thing anyone
    // installing an email logger asks. Core reports both outcomes for us.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
    add_action( 'wp_mail_succeeded', [ $this, 'log_native_sent' ] );
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
    add_action( 'wp_mail_failed', [ $this, 'log_native_failed' ] );
  }

  #region Logging WordPress's own sends

  public function log_native_sent( $atts ) {
    $this->log_native( is_array( $atts ) ? $atts : [], 'sent', '' );
  }

  public function log_native_failed( $error ) {
    $atts = is_wp_error( $error ) ? $error->get_error_data() : [];
    $this->log_native( is_array( $atts ) ? $atts : [], 'failed', is_wp_error( $error ) ? $error->get_error_message() : '' );
  }

  private function log_native( $atts, $status, $error ) {
    // Only when WordPress did the sending. Once a provider is set we route the
    // email ourselves and have already logged it, and these same actions are what
    // we fire afterwards, so without this every email would be recorded twice.
    if ( $this->own_action || $this->core->get_option( 'provider', 'none' ) !== 'none' ) {
      return;
    }
    if ( ! $this->core->get_option( 'logs_enabled', true ) || empty( $atts ) ) {
      return;
    }

    $email = $this->normalize( $atts );
    $this->log_email( $email, $status, $error, 'wordpress', (bool) $this->core->get_option( 'log_body', true ) );
  }

  #endregion

  /**
   * Where we sit on `pre_wp_mail`. Early by default, but after Mail Queue (WDM) when it
   * is active: it holds emails back to pace them, and steps aside for any filter that
   * already sent the email. Running first would send everything at once and silently
   * defeat the pacing. Running after it, it queues, then releases each email later
   * through wp_mail(), which brings it back to us.
   */
  private static function send_priority() {
    $queue = function_exists( 'wdm_wpma_prewpmail' ) ? has_filter( 'pre_wp_mail', 'wdm_wpma_prewpmail' ) : false;
    return $queue === false ? 10 : (int) $queue + 1;
  }

  /**
   * @param null|bool $short_circuit
   * @param array     $atts  to, subject, message, headers, attachments
   * @return bool
   */
  public function pre_wp_mail( $short_circuit, $atts ) {
    // Respect anything a plugin returned earlier in the filter chain.
    if ( null !== $short_circuit ) {
      return $short_circuit;
    }

    // A failure alert must not travel through the provider it is reporting on, so
    // that path asks us to stand aside and let WordPress send it natively.
    if ( $this->bypass ) {
      return $short_circuit;
    }

    // Provider "none": stay completely out of the way and let WordPress send as
    // usual and don't log. This is the default so activating doesn't hijack mail.
    if ( ( $this->core->get_option( 'provider', 'none' ) ) === 'none' ) {
      return $short_circuit;
    }

    // Note: do NOT apply the `wp_mail` filter here. Core runs it just before
    // `pre_wp_mail`, so $atts already went through it. Applying it again would run
    // every hooked filter twice, duplicating whatever they append (signatures,
    // subject prefixes, extra Bcc headers…).
    $email           = $this->normalize( $atts );
    $active_provider  = $email['provider'] ?? $this->core->get_option( 'provider', 'none' );

    // Other plugins add part of the message on `phpmailer_init`, an invoice PDF built
    // in memory being the usual one. Collect it here, before the provider is chosen
    // and before anything is deferred: the hook needs the request that triggered the
    // email to still be alive, and doing it once means the fallback sends exactly
    // what the primary provider would have sent.
    $email = $this->core->phpmailer->collect( $email );

    // Background sending: hand the page back to the visitor immediately and do
    // the actual network send on shutdown (after the response is flushed). Offline
    // just logs (no network), so there's nothing to defer. We never defer messages
    // with attachments: the caller may delete temp files once wp_mail() returns,
    // and they'd be gone by shutdown. Nor in WP-CLI or cron: no visitor is waiting
    // there, and a long run could outlive the stale Pending sweep.
    if ( $this->core->get_option( 'send_in_background', false )
      && $active_provider !== 'offline'
      && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI )
      && empty( $email['attachments'] ) && empty( $email['embeds'] )
      && ! $this->has_extra_paths( $email ) ) {
      $this->enqueue( $email );
      return true;
    }

    $result = $this->dispatch( $email );

    return ! is_wp_error( $result );
  }

  /**
   * Run $callback with our wp_mail() interception turned off, so WordPress sends
   * with its own PHPMailer. Used for the failure alert: routing that through the
   * provider that just failed would lose exactly the message you needed.
   */
  public function without_routing( $callback ) {
    $previous     = $this->bypass;
    $this->bypass = true;
    try {
      return $callback();
    } finally {
      $this->bypass = $previous;
    }
  }

  #region Background queue

  private function enqueue( $email ) {
    $options      = $this->core->get_all_options();
    $logs_enabled = ! empty( $options['logs_enabled'] );
    $store_body   = ! empty( $options['log_body'] );
    $provider_key = $email['provider'] ?? ( $options['provider'] ?? 'none' );

    // Record it as Pending now so it shows in the log right away.
    $log_id = $logs_enabled ? $this->log_email( $email, 'pending', '', $provider_key, $store_body ) : null;

    $this->queue[] = [ 'email' => $email, 'provider' => $provider_key, 'log_id' => $log_id ];

    if ( ! $this->shutdown_hooked ) {
      add_action( 'shutdown', [ $this, 'process_queue' ], 1 );
      $this->shutdown_hooked = true;
    }
  }

  public function process_queue() {
    if ( empty( $this->queue ) ) {
      return;
    }
    // Flush the response to the browser first, then keep working in the background.
    if ( function_exists( 'fastcgi_finish_request' ) ) {
      @fastcgi_finish_request();
    }

    foreach ( $this->queue as $item ) {
      $attempt = $this->send_with_fallback( $item['provider'], $item['email'] );
      $result  = $attempt['result'];
      $status  = is_wp_error( $result ) ? 'failed' : 'sent';
      $error   = is_wp_error( $result ) ? $result->get_error_message() : $attempt['primary_error'];
      if ( $item['log_id'] ) {
        // The row was written as Pending against the primary; if the fallback is the
        // one that got it out, the log has to say so or it names the wrong sender.
        $this->core->logs->update( $item['log_id'], [
          'status'     => $status,
          'error'      => $error,
          'provider'   => $attempt['provider'],
          'email_from' => $this->format_from( $attempt['email'] ?? $item['email'] ),
        ] );
      } elseif ( $status === 'failed' && $this->core->get_option( 'logs_enabled', true ) && $this->skips_logging( $item['email'] ) ) {
        // A newsletter was not logged as Pending, but its failure still belongs there.
        $this->log_email( $attempt['email'] ?? $item['email'], 'failed', $error, $attempt['provider'], (bool) $this->core->get_option( 'log_body', true ) );
      }
      // A listener that throws must not cost the emails still waiting behind this one.
      try {
        $this->fire_mail_action( $result, $item['email'] );
      } catch ( Throwable $e ) {
        $this->core->log( 'A wp_mail listener failed during Background Send: ' . $e->getMessage() );
      }
    }
    $this->queue = [];
  }

  #endregion

  /**
   * Send a normalized email through the active provider (or offline), and log it.
   * Reused by resend and test-email.
   *
   * @return true|WP_Error
   */
  public function dispatch( $email ) {
    $options       = $this->core->get_all_options();
    $logs_enabled  = ! empty( $options['logs_enabled'] );
    $store_body    = ! empty( $options['log_body'] );
    $provider_key  = $email['provider'] ?? ( $options['provider'] ?? 'none' );

    // A resend or a test email comes straight in here, without passing through
    // wp_mail(), so this is where those get their turn at `phpmailer_init`.
    if ( empty( $email['phpmailer_init_done'] ) ) {
      $email = $this->core->phpmailer->collect( $email );
    }

    // Offline provider: never send, just keep a record.
    $this->last_error = '';
    if ( $provider_key === 'offline' ) {
      $this->last_provider = 'offline';
      if ( $logs_enabled ) {
        $this->log_email( $email, 'offline', '', 'offline', $store_body );
      }
      return true;
    }

    $attempt = $this->send_with_fallback( $provider_key, $email );
    $result  = $attempt['result'];
    // A rescue may have changed the sender (Backup From): log what really went out.
    $email   = $attempt['email'] ?? $email;
    $this->last_provider = $attempt['provider'];
    $this->last_error    = $attempt['primary_error'];

    // The mailer filled the route in on its own copy; the log should read as sent.
    if ( ! empty( $email['test'] ) ) {
      $email['message'] = str_replace( '{route}', Meow_MWMAIL_Core::provider_label( $attempt['provider'] ), $email['message'] );
    }

    if ( $logs_enabled ) {
      $status = is_wp_error( $result ) ? 'failed' : 'sent';
      // On a rescue the row reads Sent, but it keeps the primary's error so the log
      // still shows which provider let you down and why.
      $error  = is_wp_error( $result ) ? $result->get_error_message() : $attempt['primary_error'];
      $this->log_email( $email, $status, $error, $attempt['provider'], $store_body );
    }

    $this->fire_mail_action( $result, $email );

    return $result;
  }

  /** Keep WordPress's wp_mail_succeeded / wp_mail_failed contract intact for listeners. */
  private function fire_mail_action( $result, $email ) {
    // Flagged so our own listener above can tell these apart from the ones core
    // fires when it sends by itself.
    $this->own_action = true;
    try {
      if ( is_wp_error( $result ) ) {
        do_action( 'wp_mail_failed', $result ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
        return;
      }
      // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
      do_action( 'wp_mail_succeeded', [
        'to'          => $email['to'],
        'subject'     => $email['subject'],
        'message'     => $email['message'],
        'headers'     => $email['headers_raw'],
        'attachments' => $email['attachments'],
      ] );
    } finally {
      $this->own_action = false;
    }
  }

  #region Fallback

  /**
   * Send through $provider_key, and if that fails, through the configured fallback.
   * One extra attempt, immediately, and never more than that.
   *
   * Deliberately no transient/permanent distinction: a bad API key, a rate limit and
   * a provider outage all mean the same thing here, which is "ask the other one". A
   * permanent failure (an address that does not exist) simply fails twice, and the
   * log keeps both errors.
   *
   * @return array  result (true|WP_Error), provider (the one that ended up sending),
   *                primary_error (empty unless the fallback rescued the email).
   */
  private function send_with_fallback( $provider_key, $email ) {
    $result = $this->send_with_provider( $provider_key, $email );
    if ( ! is_wp_error( $result ) ) {
      return [ 'result' => $result, 'provider' => $provider_key, 'primary_error' => '' ];
    }

    $fallback = $this->fallback_for( $provider_key );
    if ( $fallback === null ) {
      return [ 'result' => $result, 'provider' => $provider_key, 'primary_error' => '' ];
    }

    $primary_error = $result->get_error_message();
    $email         = $this->email_for_fallback( $email, $fallback );
    $result        = $this->send_with_provider( $fallback, $email );

    if ( is_wp_error( $result ) ) {
      // Both are down. Report it as one failure, naming both, rather than hiding the
      // primary behind whatever the backup happened to say.
      return [
        'result'   => new WP_Error( $result->get_error_code(), sprintf(
          /* translators: 1: error from the main provider, 2: error from the fallback provider. */
          __( '%1$s (the fallback failed too: %2$s)', 'meow-mailer' ),
          $primary_error,
          $result->get_error_message()
        ) ),
        'provider'      => $provider_key,
        'primary_error' => '',
      ];
    }

    if ( $this->core->alerts ) {
      $this->core->alerts->on_rescued( $primary_error );
    }

    return [ 'result' => true, 'provider' => $fallback, 'primary_error' => $primary_error, 'email' => $email ];
  }

  /**
   * The email as the fallback should send it. A backup account is often authenticated
   * on another domain than the main one (an agency's one shared domain, typically), and
   * sending from the original address would fail SPF and DKIM there. So when a Backup
   * From is set, the fallback sends from it, and the original From becomes the Reply-To
   * so replies still reach the right place (unless the email already had one).
   */
  public function email_for_fallback( $email, $fallback ) {
    $from = trim( (string) $this->core->get_option( 'fallback_from_email', '' ) );
    if ( $from !== '' && is_email( $from ) ) {
      if ( empty( $email['reply_to'] ) && ! empty( $email['from_email'] ) ) {
        $email['reply_to'] = [ $this->format_from( $email ) ];
      }
      $email['from_email'] = $from;
      $name = trim( (string) $this->core->get_option( 'fallback_from_name', '' ) );
      if ( $name !== '' ) {
        $email['from_name'] = self::fill_placeholders( $name );
      }
    }

    /**
     * The email exactly as the fallback provider will receive it.
     *
     * @param array  $email     the normalized email
     * @param string $fallback  the fallback provider key
     */
    return apply_filters( 'mwmail_fallback_email', $email, $fallback );
  }

  /**
   * The fallback to use when $provider_key fails, or null when there is none worth
   * trying. Falling back to the provider that just failed, or to a mode that does not
   * send at all, would only cost the visitor another round trip.
   */
  private function fallback_for( $provider_key ) {
    $fallback = $this->core->get_option( 'fallback_provider', 'none' );
    if ( ! is_string( $fallback ) || $fallback === '' ) {
      return null;
    }
    if ( in_array( $fallback, [ 'none', 'offline' ], true ) || $fallback === $provider_key ) {
      return null;
    }
    return $fallback;
  }

  #endregion

  /**
   * Who owns wp_mail(). Core declares it as a pluggable function, so any plugin or
   * mu-plugin that loads earlier can define its own, and core's version is then never
   * loaded at all. When that happens `pre_wp_mail` never fires and this plugin is
   * bypassed entirely: provider and fallback alike, silently, with nothing to show
   * for it. It is the one failure mode the logs cannot report, because no email ever
   * reaches them, so it has to be detected rather than waited for.
   *
   * @return string|null  Path of the file that claimed wp_mail(), relative to
   *                      wp-content when it sits there, or null when core owns it.
   */
  public static function wp_mail_owner() {
    if ( ! function_exists( 'wp_mail' ) ) {
      return null;
    }
    try {
      $file = ( new ReflectionFunction( 'wp_mail' ) )->getFileName();
    } catch ( Throwable $e ) {
      return null;
    }
    if ( empty( $file ) ) {
      return null;
    }
    $file     = wp_normalize_path( $file );
    $expected = '/wp-includes/pluggable.php';
    if ( substr( $file, -strlen( $expected ) ) === $expected ) {
      return null;
    }
    // Shown to a human, so trim the server's directory layout off the front and
    // leave the part that names the culprit.
    $content = wp_normalize_path( WP_CONTENT_DIR );
    if ( strpos( $file, $content ) === 0 ) {
      $file = ltrim( substr( $file, strlen( $content ) ), '/' );
    }
    return $file;
  }

  /**
   * One send, paced by the Sending Speed setting, and tried once more when the
   * provider answers that it is going too fast (HTTP 429).
   */
  private function attempt( $mailer, $email ) {
    $this->pace();
    $result = $mailer->send( $email );
    if ( is_wp_error( $result ) && $result->get_error_code() === 'mwmail_http_429' ) {
      sleep( 1 );
      $this->pace();
      $result = $mailer->send( $email );
    }
    return $result;
  }

  /**
   * Wait just long enough to stay under the Sending Speed setting. Counted within
   * this request, which is where bulk sending happens (a newsletter batch runs in
   * one long request); two requests sending at the same moment are not coordinated.
   */
  private function pace() {
    $rate = (int) $this->core->get_option( 'max_per_second', 0 );
    if ( $rate > 0 && $this->last_send_at > 0 ) {
      $wait = ( 1 / $rate ) - ( microtime( true ) - $this->last_send_at );
      if ( $wait > 0 ) {
        usleep( (int) ( $wait * 1000000 ) );
      }
    }
    $this->last_send_at = microtime( true );
  }

  private function send_with_provider( $provider_key, $email ) {
    $class = 'Meow_MWMAIL_Mailers_' . ucfirst( $provider_key );
    if ( ! class_exists( $class ) ) {
      /* translators: %s: the provider key/slug that was not recognised. */
      return new WP_Error( 'mwmail_no_provider', sprintf( __( 'Unknown email provider: %s', 'meow-mailer' ), $provider_key ) );
    }
    // Said here, in words, rather than letting the provider reject a password that
    // is really a blob of ciphertext: that error would look like a wrong password.
    if ( ! empty( $this->core->unreadable_secrets( $provider_key ) ) ) {
      return new WP_Error( 'mwmail_encryption', sprintf(
        /* translators: %s: the provider key/slug. */
        __( 'The stored credentials for %s cannot be read: they were encrypted with security keys this site no longer has. Enter them again in the settings, or turn credential encryption off.', 'meow-mailer' ),
        $provider_key
      ) );
    }
    if ( ! empty( $email['test'] ) ) {
      $email['message'] = str_replace( '{route}', Meow_MWMAIL_Core::provider_label( $provider_key ), $email['message'] );
    }
    try {
      $credentials = $this->core->get_provider_options( $provider_key );
      $mailer      = new $class( $this->core, $credentials );
      $result      = $this->attempt( $mailer, $email );
      // Custom headers used to be dropped, so they could never cost an email. If a
      // provider now refuses one that carried some (an odd header from another
      // plugin, a plan that does not allow them), it goes once more without them:
      // at worst, the email leaves exactly as it did before.
      if ( is_wp_error( $result ) && ! empty( $email['custom_headers'] )
        && in_array( $result->get_error_code(), [ 'mwmail_http_400', 'mwmail_http_422' ], true ) ) {
        $retry = $this->attempt( $mailer, array_merge( $email, [ 'custom_headers' => [] ] ) );
        if ( is_wp_error( $retry ) ) {
          return $result;
        }
        $this->core->log( sprintf( '%s refused the custom headers, sent without them: %s', $provider_key, $result->get_error_message() ) );
        return $retry;
      }
      return $result;
    } catch ( Throwable $e ) {
      return new WP_Error( 'mwmail_send_failed', $e->getMessage() );
    }
  }

  /**
   * Whether this email stays out of the log because it is a newsletter, recognised by
   * its List-Unsubscribe header, which every bulk sender sets. A campaign is thousands
   * of near-identical rows that bury the emails worth looking at, so with Log
   * Newsletters off, only the ones that fail are kept.
   */
  private function skips_logging( $email ) {
    if ( $this->core->get_option( 'log_newsletters', true ) ) {
      return false;
    }
    foreach ( array_keys( (array) ( $email['custom_headers'] ?? [] ) ) as $name ) {
      if ( strcasecmp( (string) $name, 'List-Unsubscribe' ) === 0 ) {
        return true;
      }
    }
    return false;
  }

  private function log_email( $email, $status, $error, $provider, $store_body ) {
    if ( in_array( $status, [ 'sent', 'pending' ], true ) && $this->skips_logging( $email ) ) {
      return null;
    }
    try {
      return $this->core->logs->insert( [
        'created'     => current_time( 'mysql' ),
        'email_to'    => implode( ', ', (array) $email['to'] ),
        'email_from'  => $this->format_from( $email ),
        'subject'     => (string) $email['subject'],
        'headers'     => wp_json_encode( $email['headers_raw'] ),
        'body'        => $store_body ? (string) $email['message'] : '',
        'attachments' => implode( ', ', array_merge( $this->file_names( $email['attachments'] ), $this->extra_names( $email ) ) ),
        'files'       => $this->stored_files( $email ),
        'provider'    => $provider,
        'status'      => $status,
        'error'       => (string) $error,
      ] );
    } catch ( Throwable $e ) {
      $this->core->log( 'Failed to log email: ' . $e->getMessage() );
      return null;
    }
  }

  /**
   * The attached files as JSON with base64 content, for the log, or null when the
   * feature is off or the email carries nothing worth keeping.
   *
   * This is what makes a resend able to attach the invoice again. The bytes are the
   * only part of an email we cannot rebuild later: a PDF generated in memory during
   * a WooCommerce order is gone the moment that request ends, and the plugin that
   * built it will not build it again outside its own context.
   */
  private function stored_files( $email ) {
    if ( ! $this->core->get_option( 'store_attachments', false ) ) {
      return null;
    }
    // No column to put them in (the migration could not add it), so there is
    // nothing to build. Writing the key anyway would fail the whole insert and cost
    // the site its log entry, which is a much worse trade than losing the files.
    if ( ! $this->core->logs->can_store_files() ) {
      return null;
    }

    $files = [];
    foreach ( (array) $email['attachments'] as $name => $path ) {
      $files[] = [
        'name'    => is_string( $name ) ? $name : basename( $path ),
        'content' => Meow_MWMAIL_Mailers_Base::read_file( $path ),
        'inline'  => false,
        'cid'     => '',
      ];
    }
    foreach ( ( $email['embeds'] ?? [] ) as $cid => $path ) {
      $files[] = [
        'name'    => basename( $path ),
        'content' => Meow_MWMAIL_Mailers_Base::read_file( $path ),
        'inline'  => true,
        'cid'     => (string) $cid,
      ];
    }
    foreach ( Meow_MWMAIL_Mailers_Base::extra_files( $email ) as $file ) {
      $files[] = [
        'name'    => $file['name'],
        'content' => $file['content'] !== null ? $file['content'] : Meow_MWMAIL_Mailers_Base::read_file( $file['path'] ),
        'type'    => $file['type'],
        'inline'  => $file['inline'],
        'cid'     => $file['cid'],
      ];
    }

    $total   = 0;
    $payload = [];
    foreach ( $files as $file ) {
      if ( $file['content'] === null || $file['content'] === '' ) {
        continue;
      }
      $total += strlen( $file['content'] );
      $payload[] = [
        'name'    => $file['name'],
        'type'    => $file['type'] ?? '',
        'inline'  => $file['inline'],
        'cid'     => $file['cid'],
        'content' => base64_encode( $file['content'] ),
      ];
    }
    if ( empty( $payload ) ) {
      return null;
    }
    // All of it or none of it, so the log never promises a resend it can only
    // half deliver.
    if ( $total > Meow_MWMAIL_Modules_Logs::stored_limit() ) {
      $this->core->log( sprintf( 'Attachments not stored for resend: %d bytes is over the limit.', $total ) );
      return null;
    }

    return wp_json_encode( $payload );
  }

  /** The names of the files another plugin attached through `phpmailer_init`. */
  private function extra_names( $email ) {
    $names = [];
    foreach ( (array) ( $email['extra_attachments'] ?? [] ) as $file ) {
      if ( is_array( $file ) && empty( $file['inline'] ) && ! empty( $file['name'] ) ) {
        $names[] = (string) $file['name'];
      }
    }
    return $names;
  }

  /**
   * Whether any file added through `phpmailer_init` is a path on disk. Those cannot
   * be deferred to shutdown, for the same reason wp_mail() attachments cannot: the
   * caller is free to delete its temp file as soon as wp_mail() returns. Content
   * already in memory has no such problem.
   */
  private function has_extra_paths( $email ) {
    foreach ( (array) ( $email['extra_attachments'] ?? [] ) as $file ) {
      if ( is_array( $file ) && empty( $file['content'] ) && ! empty( $file['path'] ) ) {
        return true;
      }
    }
    return false;
  }

  /** The names the recipient sees: the array key when there is one, the file name otherwise. */
  private function file_names( $files ) {
    $names = [];
    foreach ( (array) $files as $name => $path ) {
      $names[] = is_string( $name ) ? $name : basename( $path );
    }
    return $names;
  }

  private function format_from( $email ) {
    return self::format_address( (string) $email['from_email'], (string) ( $email['from_name'] ?? '' ) );
  }

  /**
   * Split an address list on the commas that separate addresses. A comma inside
   * quotes or <> belongs to a name, and so does one in an unquoted name such as
   * `Smith, John <john@site.com>`, which forms build from what visitors type: a piece
   * without an @ is a name fragment, so it joins the next one. Core's plain
   * explode( ',' ) turns those into broken names and bogus recipients.
   *
   * @return array  Each address normalized by format_address().
   */
  public static function split_addresses( $list, $quotes = true ) {
    $list   = (string) $list;
    $parts  = [];
    $buffer = '';
    $quoted = $angle = false;
    $length = strlen( $list );
    for ( $i = 0; $i < $length; $i++ ) {
      $char = $list[ $i ];
      if ( $char === '\\' && $quoted && $i + 1 < $length ) {
        $buffer .= $char . $list[ ++$i ];
        continue;
      }
      if ( $char === '"' && $quotes ) {
        $quoted = ! $quoted;
      } elseif ( ! $quoted && $char === '<' ) {
        $angle = true;
      } elseif ( ! $quoted && $char === '>' ) {
        $angle = false;
      } elseif ( $char === ',' && ! $quoted && ! $angle ) {
        $parts[] = $buffer;
        $buffer  = '';
        continue;
      }
      $buffer .= $char;
    }
    $parts[] = $buffer;
    // A stray quote (Pat 5" Tall) never closes, and would swallow every address after
    // it: read the line again with quotes as plain characters.
    if ( $quoted ) {
      return self::split_addresses( $list, false );
    }

    $out     = [];
    $pending = null;
    foreach ( $parts as $part ) {
      if ( trim( $part ) === '' ) {
        continue;
      }
      // Only a "Name <email>" can carry the fragment; before a bare email it was junk.
      if ( $pending !== null && preg_match( '/<[^<>]+>\s*$/', $part ) ) {
        $part = $pending . ',' . $part;
      }
      if ( strpos( $part, '@' ) === false ) {
        $pending = $pending === null ? $part : $pending . ',' . $part;
        continue;
      }
      $pending = null;
      list( $address, $name ) = self::parse_address( $part );
      if ( $address !== '' ) {
        $out[] = self::format_address( $address, $name );
      }
    }
    return $out;
  }

  /**
   * An address and its display name, from "Name <email>", "\"Name\" <email>" or a bare email.
   *
   * @return array  [ email, name ]
   */
  public static function parse_address( $address ) {
    $address = trim( (string) $address );
    $name    = '';
    if ( preg_match( '/^(.*)<([^<>]+)>$/s', $address, $m ) ) {
      $name    = trim( $m[1] );
      $address = trim( $m[2] );
      if ( strlen( $name ) >= 2 && $name[0] === '"' && substr( $name, -1 ) === '"' ) {
        $name = str_replace( [ '\\"', '\\\\' ], [ '"', '\\' ], substr( $name, 1, -1 ) );
      } else {
        $name = trim( $name, ' "' );
      }
    }
    return [ $address, $name ];
  }

  /**
   * "Name <email>", with the name quoted when it holds a character that would
   * otherwise break the header (a comma reads as a second address). Providers that
   * take the header as a string pass it on as is, so it has to be valid here.
   */
  public static function format_address( $address, $name = '' ) {
    $name = trim( (string) $name );
    if ( $name === '' ) {
      return (string) $address;
    }
    if ( preg_match( '/[()<>\[\]:;@\\\\,"]/', $name ) ) {
      $name = '"' . addcslashes( $name, '"\\' ) . '"';
    }
    return $name . ' <' . $address . '>';
  }

  /**
   * Turn raw wp_mail() arguments into a normalized structure. Mirrors the parsing
   * WordPress core does in wp_mail() so behaviour stays identical.
   */
  public function normalize( $atts ) {
    $to          = $atts['to'] ?? [];
    $subject     = $atts['subject'] ?? '';
    $message     = $atts['message'] ?? '';
    $headers     = $atts['headers'] ?? '';
    $attachments = $this->normalize_files( $atts['attachments'] ?? [] );
    $embeds      = $this->normalize_files( $atts['embeds'] ?? [] ); // inline images, since WP 6.9

    // Array items too: core leaves them as they are, which is how a comma name in one reached the providers unquoted.
    $to = array_merge( [], ...array_values( array_map( [ self::class, 'split_addresses' ], (array) $to ) ) );

    $from_email = $from_name = $return_path = '';
    $content_type = 'text/plain';
    $charset      = get_bloginfo( 'charset' );
    $custom_headers = [];

    $header_lines = self::header_lines( $headers );

    // Cc / Bcc / Reply-To come from one shared parser, so the logs can read the very
    // same addresses back out of the headers they stored.
    $extra    = self::extra_recipients( $header_lines );
    $cc       = $extra['cc'];
    $bcc      = $extra['bcc'];
    $reply_to = $extra['reply_to'];

    foreach ( self::header_pairs( $header_lines ) as $pair ) {
      list( $name, $content ) = $pair;

      switch ( strtolower( $name ) ) {
        case 'from':
          $from = $this->parse_from( $content );
          $from_email = $from['email'];
          $from_name  = $from['name'];
          break;
        case 'content-type':
          if ( strpos( $content, ';' ) !== false ) {
            list( $type, $charset_content ) = explode( ';', $content, 2 );
            $content_type = trim( $type );
            if ( stripos( $charset_content, 'charset=' ) !== false ) {
              $charset = trim( str_replace( [ 'charset=', '"' ], '', $charset_content ) );
            }
          } else {
            $content_type = trim( $content );
          }
          break;
        case 'return-path':
          // Taken as the envelope sender rather than passed along as a header: as a
          // header it is rewritten by the receiving server at delivery and does
          // nothing, which is the trap anyone setting one falls into.
          $return_path = trim( $content );
          break;
        case 'cc':
        case 'bcc':
        case 'reply-to':
          // Already collected above. Still listed here so they never fall through to
          // the default branch and get re-sent as custom headers (duplicate recipients).
          break;
        default:
          if ( $name !== '' ) {
            $custom_headers[ $name ] = $content;
          }
          break;
      }
    }

    // Apply the plugin's From / Reply-To overrides.
    $options = $this->core->get_all_options();
    $force   = ! empty( $options['force_from'] );
    if ( $from_email === '' && ! empty( $options['from_email'] ) ) {
      $from_email = $options['from_email'];
    }
    if ( $from_name === '' && ! empty( $options['from_name'] ) ) {
      $from_name = self::fill_placeholders( $options['from_name'] );
    }
    // Fall back to WordPress defaults if still empty.
    if ( $from_email === '' ) {
      $from_email = $this->default_from_email();
    }
    if ( empty( $reply_to ) && ! empty( $options['reply_to'] ) ) {
      $reply_to = self::split_addresses( self::fill_placeholders( $options['reply_to'] ) );
    }
    // A header on the message wins over the setting: it is per-email and deliberate,
    // where the setting is the site-wide default.
    if ( $return_path === '' && ! empty( $options['return_path'] ) ) {
      $return_path = self::fill_placeholders( $options['return_path'] );
    }

    // Allow core's wp_mail_from / wp_mail_from_name filters to keep working.
    $from_email = apply_filters( 'wp_mail_from', $from_email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
    $from_name  = apply_filters( 'wp_mail_from_name', $from_name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook

    // Matched on the From the email arrived with, so Force From cannot hide it.
    $route = empty( $atts['provider'] ) ? $this->route_for( $from_email, $options ) : null;

    // Force From has the last word, over those filters too: WooCommerce and others
    // set their own address through wp_mail_from, which the provider may not have
    // verified, and forcing exists precisely to stop that. A routed email is the
    // exception: it keeps the address it was routed by.
    $force = $force && $route === null;
    if ( $force && ! empty( $options['from_email'] ) ) {
      $from_email = $options['from_email'];
    }
    if ( $force && ! empty( $options['from_name'] ) ) {
      $from_name = self::fill_placeholders( $options['from_name'] );
    }

    return [
      'to'           => array_values( $to ),
      'subject'      => $subject,
      'message'      => $message,
      'attachments'  => $attachments,
      'embeds'       => $embeds,
      // Filled in by the phpmailer_init compatibility layer: files other plugins
      // attach, which unlike the two above can be content held in memory.
      'extra_attachments' => [],
      'cc'           => array_values( array_filter( $cc ) ),
      'bcc'          => array_values( array_filter( $bcc ) ),
      'reply_to'     => array_values( array_filter( $reply_to ) ),
      'from_email'   => $from_email,
      'from_name'    => $from_name,
      'return_path'  => $return_path,
      'content_type' => apply_filters( 'wp_mail_content_type', $content_type ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
      'charset'      => apply_filters( 'wp_mail_charset', $charset ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress hook
      'custom_headers' => $custom_headers,
      'headers_raw'  => $header_lines,
      'provider'     => $atts['provider'] ?? $route,
      // A test email names the route that delivered it, which is only known once the
      // fallback has or has not stepped in, so the mailer fills it in at send time.
      'test'         => ! empty( $atts['test'] ),
    ];
  }

  /**
   * The placeholders the sender settings accept, filled in for this site. Only our own
   * settings go through this, never a header another plugin set, and it is what lets
   * one configuration be reused across many sites (each gets its own name and admin).
   */
  public static function fill_placeholders( $value ) {
    return strtr( (string) $value, [
      '{site_name}'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
      '{admin_email}' => (string) get_option( 'admin_email' ),
    ] );
  }

  /** Headers as an array of lines, either shape wp_mail() accepts. */
  private static function header_lines( $headers ) {
    if ( is_array( $headers ) ) {
      return $headers;
    }
    return explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
  }

  /**
   * Header lines as [ name, content ] pairs. wp_mail() takes both "Key: Value"
   * strings and an associative array, so both have to be understood here.
   */
  private static function header_pairs( $header_lines ) {
    $pairs = [];
    foreach ( (array) $header_lines as $key => $line ) {
      if ( is_string( $key ) ) {
        $name    = trim( $key );
        $content = trim( (string) $line );
        // Gravity Forms (and a few others) pass an associative array whose values
        // repeat the header name: [ 'Bcc' => 'Bcc: admin@site.com' ]. Core ignores the
        // keys and always parses the value, so the prefix has to be dropped here too,
        // otherwise it stays glued to the address and the recipient is silently lost.
        if ( $name !== '' && stripos( $content, $name . ':' ) === 0 ) {
          $content = trim( substr( $content, strlen( $name ) + 1 ) );
        }
        $pairs[] = [ $name, $content ];
      } elseif ( is_string( $line ) && strpos( $line, ':' ) !== false ) {
        list( $name, $content ) = explode( ':', trim( $line ), 2 );
        $pairs[] = [ trim( $name ), trim( $content ) ];
      }
    }
    return $pairs;
  }

  /**
   * The Cc / Bcc / Reply-To addresses a set of headers carries. Used when sending,
   * and again by the logs: only the "To" is stored as its own column, so this is
   * what makes the other recipients visible in the admin instead of looking dropped.
   *
   * @return array  cc, bcc, reply_to, each a list of addresses.
   */
  public static function extra_recipients( $headers ) {
    $out = [ 'cc' => [], 'bcc' => [], 'reply_to' => [] ];
    $map = [ 'cc' => 'cc', 'bcc' => 'bcc', 'reply-to' => 'reply_to' ];

    foreach ( self::header_pairs( self::header_lines( $headers ) ) as $pair ) {
      list( $name, $content ) = $pair;
      $key = $map[ strtolower( $name ) ] ?? null;
      if ( $key !== null ) {
        $out[ $key ] = array_merge( $out[ $key ], self::split_addresses( $content ) );
      }
    }
    foreach ( $out as $key => $list ) {
      $out[ $key ] = array_values( array_filter( $list ) );
    }
    return $out;
  }

  /**
   * File lists exactly as wp_mail() accepts them: an array or newline-separated
   * paths. The keys carry meaning (the filename the recipient should see for an
   * attachment, the Content-ID for an embed), so they must be preserved, never
   * run through array_values().
   */
  private function normalize_files( $files ) {
    if ( ! is_array( $files ) ) {
      $files = explode( "\n", str_replace( "\r\n", "\n", (string) $files ) );
    }
    $files = array_filter( $files, 'is_string' );
    return array_filter( array_map( 'trim', $files ) );
  }

  /**
   * The provider an email is routed to by its From address, if any. Only while a
   * real provider sends the rest: in Offline mode a route must not start sending.
   */
  private function route_for( $from_email, $options ) {
    $route = (string) ( $options['route_provider'] ?? 'none' );
    $main  = (string) ( $options['provider'] ?? 'none' );
    if ( in_array( $route, [ 'none', 'offline', $main ], true ) || in_array( $main, [ 'none', 'offline' ], true ) ) {
      return null;
    }
    $addresses = array_map( 'strtolower', array_map( 'trim', explode( ',', (string) ( $options['route_from'] ?? '' ) ) ) );
    return in_array( strtolower( trim( (string) $from_email ) ), $addresses, true ) ? $route : null;
  }

  private function parse_from( $content ) {
    list( $email, $name ) = self::parse_address( $content );
    return [ 'name' => $name, 'email' => $email ];
  }

  private function default_from_email() {
    $sitename = wp_parse_url( network_home_url(), PHP_URL_HOST );
    if ( $sitename === null ) {
      $sitename = 'localhost';
    }
    if ( strpos( $sitename, 'www.' ) === 0 ) {
      $sitename = substr( $sitename, 4 );
    }
    return 'wordpress@' . $sitename;
  }
}
