<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meow_MWMAIL_Mailers_Smtp2go extends Meow_MWMAIL_Mailers_Base {

  public function send( $email ) {
    $api_key = $this->opt( 'api_key' );
    if ( empty( $api_key ) ) {
      return new WP_Error( 'mwmail_smtp2go_config', __( 'SMTP2GO API key is required.', 'meow-mailer' ) );
    }

    $payload = [
      'sender'  => Meow_MWMAIL_Modules_Mailer::format_address( $email['from_email'], $email['from_name'] ),
      'to'      => array_values( $email['to'] ),
      'subject' => $email['subject'],
    ];
    if ( $email['cc'] ) {
      $payload['cc'] = array_values( $email['cc'] );
    }
    if ( $email['bcc'] ) {
      $payload['bcc'] = array_values( $email['bcc'] );
    }
    if ( $email['reply_to'] ) {
      $payload['custom_headers'] = [ [ 'header' => 'Reply-To', 'value' => implode( ',', $email['reply_to'] ) ] ];
    }
    if ( $this->is_html( $email ) ) {
      $payload['html_body'] = $email['message'];
    } else {
      $payload['text_body'] = $email['message'];
    }
    $files = $this->attachments_base64( $email );
    if ( $files ) {
      $payload['attachments'] = array_map( function ( $f ) {
        return [ 'filename' => $f['filename'], 'fileblob' => $f['content'], 'mimetype' => $f['type'] ];
      }, $files );
    }

    foreach ( $this->extra_headers( $email ) as $name => $value ) {
      $payload['custom_headers'][] = [ 'header' => $name, 'value' => $value ];
    }

    $result = $this->http_post( 'https://api.smtp2go.com/v3/email/send', [
      'timeout' => 30,
      'headers' => [
        'X-Smtp2go-Api-Key' => $api_key,
        'Content-Type'      => 'application/json',
        'Accept'            => 'application/json',
      ],
      'body'    => wp_json_encode( $payload ),
    ] );

    if ( is_wp_error( $result ) ) {
      return $result;
    }
    // SMTP2GO can answer 200 and still refuse every recipient, reported in the body.
    $data = is_array( $result['data'] ?? null ) ? $result['data'] : [];
    if ( isset( $data['succeeded'] ) && (int) $data['succeeded'] === 0 ) {
      $reasons = implode( ' ', array_map( 'strval', (array) ( $data['failures'] ?? [] ) ) );
      return new WP_Error( 'mwmail_smtp2go_refused', trim( __( 'SMTP2GO accepted the request but sent to no recipient.', 'meow-mailer' ) . ' ' . $reasons ) );
    }
    return true;
  }
}
