<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Email addresses as headers carry them: splitting a list, reading one, writing one.
 *
 * In a file of its own on purpose. The mail module loads on every request, so after
 * an update a host's OPcache can keep serving its old copy while the mailers, which
 * only load when an email is sent, come fresh from disk. When these helpers lived in
 * the module, new mailers called methods the stale module did not have, and every
 * email failed until PHP restarted (0.3.8, wp.org forum, 2026-12-09). Loaded with the
 * mailers, they are always the same age as their callers.
 */
class Meow_MWMAIL_Address {

  /**
   * Split an address list on the commas that separate addresses. A comma inside
   * quotes or <> belongs to a name, and so does one in an unquoted name such as
   * `Smith, John <john@site.com>`, which forms build from what visitors type: a piece
   * without an @ is a name fragment, so it joins the next one. Core's plain
   * explode( ',' ) turns those into broken names and bogus recipients.
   *
   * @return array  Each address normalized by format().
   */
  public static function split( $list, $quotes = true ) {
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
      // A quoted name starts a word. One in the middle of it is an inch or a typo, and
      // two of those on a line (Pat 5" <…>, Sam 6" <…>) would quote what is between them.
      if ( $char === '"' && $quotes && ( $quoted || $angle || preg_match( '/(^|\s)$/D', $buffer ) ) ) {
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
      return self::split( $list, false );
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
      list( $address, $name ) = self::parse( $part );
      if ( $address !== '' ) {
        $out[] = self::format( $address, $name );
      }
    }
    return $out;
  }

  /**
   * An address and its display name, from "Name <email>", "\"Name\" <email>" or a bare email.
   * Anything left after the > (often a semicolon) is dropped, unless it holds another address.
   *
   * @return array  [ email, name ]
   */
  public static function parse( $address ) {
    $address = trim( (string) $address );
    $name    = '';
    if ( preg_match( '/^(.*)<([^<>]+)>[^<>@]*$/s', $address, $m ) ) {
      $name    = trim( $m[1] );
      $address = trim( $m[2] );
      if ( strlen( $name ) >= 2 && $name[0] === '"' && substr( $name, -1 ) === '"' ) {
        // RFC 5322 section 3.2.1: a quoted pair escapes any visible ASCII character, space or tab.
        $name = preg_replace( '/\\\\([\x20-\x7e\t])/', '$1', substr( $name, 1, -1 ) );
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
  public static function format( $address, $name = '' ) {
    $name = trim( (string) $name );
    if ( $name === '' ) {
      return (string) $address;
    }
    if ( preg_match( '/[()<>\[\]:;@\\\\,"]/', $name ) ) {
      $name = '"' . addcslashes( $name, '"\\' ) . '"';
    }
    return $name . ' <' . $address . '>';
  }
}
