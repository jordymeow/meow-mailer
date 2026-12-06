<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Meow_MWMAIL_Mailers_Postmark extends Meow_MWMAIL_Mailers_Base {

  public function send( $email ) {
    $token = $this->opt( 'server_token' );
    if ( empty( $token ) ) {
      return new WP_Error( 'mwmail_postmark_config', __( 'Postmark server token is required.', 'meow-mailer' ) );
    }

    $payload = [
      'From'          => Meow_MWMAIL_Modules_Mailer::format_address( $email['from_email'], $email['from_name'] ),
      'To'            => implode( ',', $email['to'] ),
      'Subject'       => $email['subject'],
      'MessageStream' => $this->opt( 'message_stream', 'outbound' ) ?: 'outbound',
    ];
    if ( $email['cc'] ) {
      $payload['Cc'] = implode( ',', $email['cc'] );
    }
    if ( $email['bcc'] ) {
      $payload['Bcc'] = implode( ',', $email['bcc'] );
    }
    if ( $email['reply_to'] ) {
      $payload['ReplyTo'] = implode( ',', $email['reply_to'] );
    }
    if ( $this->is_html( $email ) ) {
      $payload['HtmlBody'] = $email['message'];
    } else {
      $payload['TextBody'] = $email['message'];
    }
    $files = $this->attachments_base64( $email );
    if ( $files ) {
      $payload['Attachments'] = array_map( function ( $f ) {
        $item = [ 'Name' => $f['filename'], 'Content' => $f['content'], 'ContentType' => $f['type'] ];
        if ( $f['inline'] ) {
          $item['ContentID'] = 'cid:' . $f['cid'];
        }
        return $item;
      }, $files );
    }

    $headers = $this->extra_headers( $email );
    if ( $headers ) {
      $payload['Headers'] = array_map( function ( $name, $value ) {
        return [ 'Name' => $name, 'Value' => $value ];
      }, array_keys( $headers ), $headers );
    }

    $result = $this->http_post( 'https://api.postmarkapp.com/email', [
      'timeout' => 30,
      'headers' => [
        'X-Postmark-Server-Token' => $token,
        'Content-Type'            => 'application/json',
        'Accept'                  => 'application/json',
      ],
      'body'    => wp_json_encode( $payload ),
    ] );

    return is_wp_error( $result ) ? $result : true;
  }
}
