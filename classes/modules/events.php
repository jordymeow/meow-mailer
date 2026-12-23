<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Delivery events: what the provider learned after accepting an email (delivered,
 * bounced, marked as spam), received through its webhooks and written back on the
 * log row it belongs to.
 *
 * The route is public, since providers call it, so nothing reaches the log without
 * the site's secret token in the URL, and Mailgun and Emailit events must also carry a
 * valid signature once their signing key is set. In the log, events only ever find a
 * row by the ID the provider itself returned when it accepted the email. The FluentCRM
 * option goes further: it marks the contact whether or not the email is in the log, so
 * there the token, and the signature when there is one, are all the protection.
 */
class Meow_MWMAIL_Modules_Events {

  const PROVIDERS = [ 'mailgun', 'brevo', 'emailit' ];

  /** A later event never hides a worse one: one bounced recipient keeps the row bounced. */
  const RANK = [ 'delivered' => 1, 'bounced' => 2, 'complained' => 3 ];

  private $core = null;

  public function __construct( $core ) {
    $this->core = $core;
    add_action( 'rest_api_init', [ $this, 'rest_api_init' ] );
    add_action( 'mwmail_email_event', [ $this, 'to_fluentcrm' ], 10, 2 );
  }

  /**
   * Bounces and spam complaints mark the contact in FluentCRM, so its next campaign
   * skips them. FluentCRM does this itself for the providers it supports; this covers
   * the others (Emailit), and saves setting the same webhook up twice. A contact who
   * already unsubscribed keeps that status.
   */
  public function to_fluentcrm( $type, $recipient ) {
    if ( $type === 'delivered' || ! $this->core->get_option( 'events_fluentcrm', false )
      || ! class_exists( 'FluentCrm\\App\\Models\\Subscriber' ) || ! is_email( $recipient ) ) {
      return;
    }
    try {
      $contact = \FluentCrm\App\Models\Subscriber::where( 'email', $recipient )->first();
      if ( $contact && in_array( $contact->status, [ 'subscribed', 'pending', 'transactional' ], true ) ) {
        $contact->updateStatus( $type === 'complained' ? 'complained' : 'bounced' );
      }
    } catch ( Throwable $e ) {
      $this->core->log( 'FluentCRM status update failed: ' . $e->getMessage() );
    }
  }

  public function rest_api_init() {
    register_rest_route( 'meow-mailer/v1', '/events/(?P<provider>mailgun|brevo|emailit)', [
      'methods'             => 'POST',
      'callback'            => [ $this, 'receive' ],
      'permission_callback' => '__return_true', // checked in receive(): token, then signature
    ] );
  }

  /** The secret that makes a webhook URL ours, created the first time it is needed. */
  public function token() {
    $token = (string) $this->core->get_option( 'events_token', '' );
    if ( strlen( $token ) < 20 ) {
      $token = wp_generate_password( 32, false );
      $this->core->update_options( array_merge( $this->core->get_all_options(), [ 'events_token' => $token ] ) );
    }
    return $token;
  }

  public function webhook_url( $provider ) {
    return add_query_arg( 'token', $this->token(), rest_url( 'meow-mailer/v1/events/' . $provider ) );
  }

  public function receive( $request ) {
    // From the URL only: $request['provider'] reads the body and the query string first,
    // and the provider decides which signature is checked.
    $provider = $request->get_url_params()['provider'];
    $expected = (string) $this->core->get_option( 'events_token', '' );
    if ( $expected === '' || ! hash_equals( $expected, (string) $request->get_param( 'token' ) ) ) {
      return new WP_REST_Response( [ 'success' => false ], 403 );
    }

    $raw  = (string) $request->get_body();
    // Decrypted, and from wp-config.php when MWMAIL_MAILGUN_WEBHOOK_KEY is set there.
    $key = (string) ( $this->core->get_provider_options( $provider )['webhook_key'] ?? '' );
    if ( ! $this->signed( $provider, $raw, $request, $key ) ) {
      return new WP_REST_Response( [ 'success' => false ], 401 );
    }

    $events  = $this->parse( $provider, json_decode( $raw, true ) );
    $applied = 0;
    foreach ( $events as $event ) {
      $applied += $this->apply( $provider, $event ) ? 1 : 0;
    }
    return new WP_REST_Response( [ 'success' => true, 'events' => count( $events ), 'matched' => $applied ], 200 );
  }

  /**
   * Whether the payload carries a valid signature. Brevo signs nothing, so its URL
   * token is all there is; Mailgun and Emailit are only trusted on the token alone
   * until their signing key is set.
   */
  private function signed( $provider, $raw, $request, $key ) {
    if ( $key === '' || $provider === 'brevo' ) {
      return true;
    }
    if ( $provider === 'mailgun' ) {
      $sig = ( json_decode( $raw, true ) ?: [] )['signature'] ?? [];
      $ts  = (string) ( $sig['timestamp'] ?? '' );
      if ( $ts === '' || abs( time() - (int) $ts ) > 15 * MINUTE_IN_SECONDS ) {
        return false;
      }
      return hash_equals( hash_hmac( 'sha256', $ts . ( $sig['token'] ?? '' ), $key ), (string) ( $sig['signature'] ?? '' ) );
    }
    // Emailit: HMAC of "timestamp.body" with the whole secret, whsec_ prefix included.
    $ts = (string) $request->get_header( 'x_emailit_timestamp' );
    if ( $ts === '' || abs( time() - (int) $ts ) > 300 ) {
      return false;
    }
    return hash_equals( hash_hmac( 'sha256', $ts . '.' . $raw, $key ), strtolower( (string) $request->get_header( 'x_emailit_signature' ) ) );
  }

  /**
   * The payload as a list of [ id, type, recipient, note ], keeping only what the log
   * shows: delivered, bounced and complained. Temporary failures are left out, since
   * the provider keeps trying and a later event settles them.
   *
   * @return array
   */
  private function parse( $provider, $data ) {
    if ( ! is_array( $data ) ) {
      return [];
    }
    $out = [];
    if ( $provider === 'mailgun' ) {
      $e    = $data['event-data'] ?? [];
      $type = [ 'delivered' => 'delivered', 'complained' => 'complained' ][ $e['event'] ?? '' ] ?? null;
      if ( ( $e['event'] ?? '' ) === 'failed' && ( $e['severity'] ?? '' ) === 'permanent' ) {
        $type = 'bounced';
      }
      $status = $e['delivery-status'] ?? [];
      $out[]  = [ $e['message']['headers']['message-id'] ?? '', $type, $e['recipient'] ?? '',
        ( $status['description'] ?? '' ) ?: ( $status['message'] ?? '' ) ];
    }
    elseif ( $provider === 'brevo' ) {
      $map = [ 'delivered' => 'delivered', 'hard_bounce' => 'bounced', 'blocked' => 'bounced',
        'invalid_email' => 'bounced', 'spam' => 'complained' ];
      foreach ( isset( $data['event'] ) ? [ $data ] : $data as $e ) {
        $out[] = [ $e['message-id'] ?? '', $map[ $e['event'] ?? '' ] ?? null, $e['email'] ?? '', $e['reason'] ?? '' ];
      }
    }
    else {
      // Batches of up to 100. Emailit does not say why something bounced, only that
      // it did, or that it refused to send (rejected, suppressed).
      $map = [ 'email.delivered' => 'delivered', 'email.bounced' => 'bounced', 'email.failed' => 'bounced',
        'email.rejected' => 'bounced', 'email.suppressed' => 'bounced', 'email.complained' => 'complained' ];
      foreach ( isset( $data['type'] ) ? [ $data ] : $data as $e ) {
        $type  = $map[ $e['type'] ?? '' ] ?? null;
        $note  = in_array( $e['type'] ?? '', [ 'email.rejected', 'email.suppressed' ], true ) ? substr( $e['type'], 6 ) : '';
        $out[] = [ $e['object']['id'] ?? '', $type, $e['object']['to'] ?? '', $note ];
      }
    }
    return array_values( array_filter( $out, function ( $e ) {
      return $e[1] !== null && Meow_MWMAIL_Mailers_Base::clean_id( $e[0] ) !== '';
    } ) );
  }

  /** Write one event on its log row, and tell whoever listens. */
  private function apply( $provider, $event ) {
    list( $id, $type, $recipient, $note ) = $event;
    $id     = Meow_MWMAIL_Mailers_Base::clean_id( $id );
    $row    = $this->core->logs->find_by_message_id( $id );
    $log_id = $row ? (int) $row['id'] : 0;

    if ( $row && self::RANK[ $type ] >= ( self::RANK[ $row['delivery'] ] ?? 0 ) ) {
      // Several recipients can each bounce, so each one keeps its line.
      $line = trim( $recipient . ( $note !== '' ? ': ' . $note : '' ) );
      $old  = $row['delivery'] === $type ? trim( (string) $row['delivery_note'] ) : '';
      $keep = $type !== 'delivered' && $line !== '' && strpos( $old, $line ) === false;
      $this->core->logs->update( $log_id, [
        'delivery'      => $type,
        'delivery_note' => $keep ? trim( $old . "\n" . $line ) : $old,
      ] );
    }

    /**
     * A delivery event from the provider, whether or not the email is in the log
     * (a newsletter with Log Newsletters off still reports its bounces).
     *
     * @param string $type       delivered, bounced or complained.
     * @param string $recipient  The address it is about.
     * @param string $note       The provider's reason, when it gives one.
     * @param int    $log_id     The log row, or 0 when the email was not logged.
     * @param string $provider   mailgun, brevo or emailit.
     */
    do_action( 'mwmail_email_event', $type, $recipient, $note, $log_id, $provider );
    return $row !== null;
  }
}
