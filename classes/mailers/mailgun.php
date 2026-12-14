<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meow_MWMAIL_Mailers_Mailgun extends Meow_MWMAIL_Mailers_Base {

  public function send( $email ) {
    $api_key = $this->opt( 'api_key' );
    $domain  = $this->opt( 'domain' );
    if ( empty( $api_key ) || empty( $domain ) ) {
      return new WP_Error( 'mwmail_mailgun_config', __( 'Mailgun API key and domain are required.', 'meow-mailer' ) );
    }

    $base = $this->opt( 'region' ) === 'eu' ? 'https://api.eu.mailgun.net' : 'https://api.mailgun.net';
    $url  = $base . '/v3/' . rawurlencode( $domain ) . '/messages';

    $fields   = [];
    $fields[] = [ 'from', $this->from( $email ) ];
    foreach ( $email['to'] as $addr ) {
      $fields[] = [ 'to', $addr ];
    }
    foreach ( $email['cc'] as $addr ) {
      $fields[] = [ 'cc', $addr ];
    }
    foreach ( $email['bcc'] as $addr ) {
      $fields[] = [ 'bcc', $addr ];
    }
    foreach ( $email['reply_to'] as $addr ) {
      $fields[] = [ 'h:Reply-To', $addr ];
    }
    $fields[] = [ 'subject', $email['subject'] ];
    $fields[] = [ $this->is_html( $email ) ? 'html' : 'text', $email['message'] ];

    foreach ( $this->extra_headers( $email ) as $name => $value ) {
      $fields[] = [ 'h:' . $name, $value ];
    }

    $multipart = $this->build_multipart( $fields, $email );

    $result = $this->http_post( $url, [
      'timeout' => 30,
      'headers' => [
        'Authorization' => 'Basic ' . base64_encode( 'api:' . $api_key ),
        'Content-Type'  => $multipart['content_type'],
      ],
      'body'    => $multipart['body'],
    ] );

    if ( is_wp_error( $result ) ) {
      return $result;
    }
    $this->message_id = self::clean_id( $result['id'] ?? '' );
    return true;
  }

  private function from( $email ) {
    return Meow_MWMAIL_Address::format( $email['from_email'], $email['from_name'] );
  }
}
