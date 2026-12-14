<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meow_MWMAIL_Mailers_Emailit extends Meow_MWMAIL_Mailers_Base {

  public function send( $email ) {
    $api_key = trim( (string) $this->opt( 'api_key' ) );
    if ( $api_key === '' ) {
      return new WP_Error( 'mwmail_emailit_config', __( 'Emailit API key is required.', 'meow-mailer' ) );
    }

    $payload = [
      'from'    => Meow_MWMAIL_Address::format( $email['from_email'], $email['from_name'] ),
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
      $payload['reply_to'] = array_values( $email['reply_to'] );
    }
    if ( $this->is_html( $email ) ) {
      $payload['html'] = $email['message'];
    } else {
      $payload['text'] = $email['message'];
    }
    if ( ! empty( $email['custom_headers'] ) ) {
      $payload['headers'] = (object) $email['custom_headers'];
    }
    // Inline images are ordinary attachments carrying a content_id, referenced as cid: in the HTML.
    $files = $this->attachments_base64( $email );
    if ( $files ) {
      $payload['attachments'] = array_map( function ( $f ) {
        $item = [ 'filename' => $f['filename'], 'content' => $f['content'], 'content_type' => $f['type'] ];
        if ( $f['inline'] ) {
          $item['content_id'] = $f['cid'];
        }
        return $item;
      }, $files );
    }

    $result = $this->http_post( 'https://api.emailit.com/v2/emails', [
      'timeout' => 30,
      'headers' => [
        'Authorization' => 'Bearer ' . $api_key,
        'Content-Type'  => 'application/json',
        'Accept'        => 'application/json',
      ],
      'body'    => wp_json_encode( $payload ),
    ] );

    if ( is_wp_error( $result ) ) {
      return $result;
    }
    // One email, and one ID, per recipient: the events name each of them.
    $ids = ! empty( $result['ids'] ) && is_array( $result['ids'] ) ? array_values( $result['ids'] ) : [ $result['id'] ?? '' ];
    $this->message_id = implode( ' ', array_filter( array_map( [ self::class, 'clean_id' ], $ids ) ) );
    return true;
  }
}
