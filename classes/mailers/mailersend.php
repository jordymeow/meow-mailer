<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meow_MWMAIL_Mailers_Mailersend extends Meow_MWMAIL_Mailers_Base {

  public function send( $email ) {
    $api_key = $this->opt( 'api_key' );
    if ( empty( $api_key ) ) {
      return new WP_Error( 'mwmail_mailersend_config', __( 'MailerSend API key is required.', 'meow-mailer' ) );
    }

    $payload = [
      'from'    => array_filter( [ 'email' => $email['from_email'], 'name' => $email['from_name'] ] ),
      'to'      => $this->recipients( $email['to'] ),
      'subject' => $email['subject'],
    ];
    if ( $email['cc'] ) {
      $payload['cc'] = $this->recipients( $email['cc'] );
    }
    if ( $email['bcc'] ) {
      $payload['bcc'] = $this->recipients( $email['bcc'] );
    }
    if ( $email['reply_to'] ) {
      $rt = $this->recipients( $email['reply_to'] );
      if ( $rt ) {
        $payload['reply_to'] = $rt[0];
      }
    }
    if ( $this->is_html( $email ) ) {
      $payload['html'] = $email['message'];
    } else {
      $payload['text'] = $email['message'];
    }
    $files = $this->attachments_base64( $email );
    if ( $files ) {
      $payload['attachments'] = array_map( function ( $f ) {
        return [ 'content' => $f['content'], 'filename' => $f['filename'], 'disposition' => 'attachment' ];
      }, $files );
    }

    // Custom headers, List-Unsubscribe included, need a Professional plan: lower plans
    // get the whole request refused (422), so it goes out again without them.
    $extra = $this->header_fields( $email );
    $result = $this->post_email( $api_key, $payload + $extra );
    if ( $extra && is_wp_error( $result ) && $result->get_error_code() === 'mwmail_http_422'
      && stripos( $result->get_error_message(), 'plan' ) !== false ) {
      $this->core->log( 'MailerSend: custom headers need a Professional plan, sent without them.' );
      $result = $this->post_email( $api_key, $payload );
    }

    return is_wp_error( $result ) ? $result : true;
  }

  /**
   * MailerSend takes List-Unsubscribe as its own field, holding one address (the URL
   * when there is one, since that is what Gmail and Yahoo ask for), and sets
   * List-Unsubscribe-Post itself.
   */
  private function header_fields( $email ) {
    $fields = [];
    foreach ( $this->extra_headers( $email ) as $name => $value ) {
      if ( strcasecmp( $name, 'List-Unsubscribe' ) === 0 ) {
        if ( preg_match( '/(https:\/\/[^\s<>,]+)/i', $value, $m ) || preg_match( '/(mailto:[^\s<>,]+)/i', $value, $m ) ) {
          $fields['list_unsubscribe'] = $m[1];
        }
      } elseif ( strcasecmp( $name, 'List-Unsubscribe-Post' ) !== 0 ) {
        $fields['headers'][] = [ 'name' => $name, 'value' => $value ];
      }
    }
    return $fields;
  }

  private function post_email( $api_key, $payload ) {
    return $this->http_post( 'https://api.mailersend.com/v1/email', [
      'timeout' => 30,
      'headers' => [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
      ],
      'body'    => wp_json_encode( $payload ),
    ] );
  }
}
