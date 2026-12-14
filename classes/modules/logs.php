<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Email log storage. All queries target the plugin's own custom table
 * ({$wpdb->prefix}mwmail_logs); table names come from $wpdb->prefix and every
 * value is passed through $wpdb->prepare(), esc_sql() or intval(). The
 * phpcs:ignore comments silence the static analyser's unavoidable false
 * positives for custom-table reads/writes that cannot be cached.
 */
class Meow_MWMAIL_Modules_Logs {

  private $core = null;
  private $wpdb = null;
  private $table = 'mwmail_logs';
  private $table_name = null;
  private $db_check = false;
  private $create_attempted = false;
  private $columns = null; // the table's real columns, null = not looked at yet

  const MWMAIL_DB_LOGS_VERSION = '1.2';

  public function __construct( $core = null ) {
    global $wpdb;
    $this->wpdb       = $wpdb;
    $this->table_name = $wpdb->prefix . $this->table;
    $this->core       = $core;
  }

  #region Read

  /**
   * The WHERE clause every read shares. The table, the totals, the chart and the
   * error ranking all describe the same set of emails, so they all have to be
   * filtered by the same code: one query growing its own conditions is how a
   * dashboard ends up showing two different numbers for the same thing.
   *
   * @param array $filters  status, provider, search, days, date_from, date_to
   */
  private function filter_clause( $filters ) {
    $where = [ '1=1' ];
    if ( ! empty( $filters['status'] ) ) {
      $where[] = $this->wpdb->prepare( 'status = %s', $filters['status'] );
    }
    if ( ! empty( $filters['provider'] ) ) {
      $where[] = $this->wpdb->prepare( 'provider = %s', $filters['provider'] );
    }
    if ( ! empty( $filters['search'] ) ) {
      $like    = '%' . $this->wpdb->esc_like( $filters['search'] ) . '%';
      $where[] = $this->wpdb->prepare( '( subject LIKE %s OR email_to LIKE %s )', $like, $like );
    }
    if ( ! empty( $filters['days'] ) ) {
      $where[] = $this->wpdb->prepare( 'created >= %s', self::days_cutoff( $filters['days'] ) );
    }
    if ( ! empty( $filters['date_from'] ) ) {
      $where[] = $this->wpdb->prepare( 'created >= %s', $filters['date_from'] );
    }
    if ( ! empty( $filters['date_to'] ) ) {
      $where[] = $this->wpdb->prepare( 'created <= %s', $filters['date_to'] );
    }
    return implode( ' AND ', $where );
  }

  /**
   * Midnight at the start of the oldest day in a "last N days" range, counting today
   * as one of them. Whole days rather than a rolling N×24h on purpose: the chart is
   * drawn in day buckets, so a rolling cutoff would put a part-day of email in the
   * totals that the oldest bar does not show.
   *
   * Rows are stored in site-local time, so the cutoff is formatted from a local
   * timestamp. gmdate() (not date()) is what keeps that from being shifted twice.
   */
  private static function days_cutoff( $days ) {
    $days = max( 1, min( 365, intval( $days ) ) );
    return gmdate( 'Y-m-d 00:00:00', current_time( 'timestamp' ) - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
  }

  /**
   * @param array $filters  status, provider, search, days, date_from, date_to
   */
  public function select( $offset = 0, $limit = 20, $filters = [], $sort = null ) {
    if ( ! $this->check_db() ) {
      throw new Exception( esc_html__( 'Could not access the database.', 'meow-mailer' ) );
    }

    $offset = max( 0, intval( $offset ) );
    $limit  = intval( $limit );
    $sort   = ! empty( $sort ) ? $sort : [ 'accessor' => 'created', 'by' => 'desc' ];

    $where_sql = $this->filter_clause( $filters );

    // Whitelist the sort column/direction to avoid injection through the accessor.
    $allowed_sort = array_keys( MWMAIL_LOG_COLUMNS );
    $sort_col     = in_array( $sort['accessor'] ?? '', $allowed_sort, true ) ? $sort['accessor'] : 'created';
    $sort_dir     = strtolower( $sort['by'] ?? 'desc' ) === 'asc' ? 'ASC' : 'DESC';

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $total = (int) $this->wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_name} WHERE {$where_sql}" );

    // The list view never needs the heavy body column. Headers are read only to pull
    // the Cc / Bcc / Reply-To out of them, and dropped again before they are returned.
    $limit_sql = $limit > 0 ? $this->wpdb->prepare( ' LIMIT %d, %d', $offset, $limit ) : '';
    $list_cols = implode( ', ', $this->real_columns( [ 'body', 'files', 'attachments', 'message_id' ] ) );
    $query     = "SELECT {$list_cols} FROM {$this->table_name} WHERE {$where_sql} ORDER BY {$sort_col} {$sort_dir}{$limit_sql}";

    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $rows = $this->wpdb->get_results( $query, ARRAY_A );
    foreach ( $rows as &$row ) {
      $row = self::with_recipients( $row );
      unset( $row['headers'] );
    }
    unset( $row );

    return [ 'total' => $total, 'data' => $rows ];
  }

  /**
   * Add the cc / bcc / reply_to of a row, read back from its stored headers. Only
   * the "To" gets a column of its own, so without this the extra recipients look
   * like they were never part of the email.
   */
  public static function with_recipients( $row ) {
    $extra = Meow_MWMAIL_Modules_Mailer::extra_recipients( json_decode( $row['headers'] ?? '', true ) );
    $row['cc']       = implode( ', ', $extra['cc'] );
    $row['bcc']      = implode( ', ', $extra['bcc'] );
    $row['reply_to'] = implode( ', ', $extra['reply_to'] );
    return $row;
  }

  /**
   * Whether the table actually has the files column. Adding it needs ALTER, and a
   * database user without that right is a real setup: the migration then quietly
   * does nothing. Everything about stored attachments has to degrade to "off" in
   * that case rather than take the log down with it, since reading and resending
   * email matters far more than carrying the files.
   */
  private function has_files_column() {
    return $this->has_column( 'files' );
  }

  /**
   * The same goes for every column added after the first release (files, then the
   * delivery events ones): a missing one must turn its feature off, never break an
   * insert or a select that names it.
   */
  public function has_column( $name ) {
    if ( $this->columns === null ) {
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
      $this->columns = (array) $this->wpdb->get_col( "SHOW COLUMNS FROM {$this->table_name}" );
    }
    return in_array( $name, $this->columns, true );
  }

  /** The schema's columns that the table really has, for building queries. */
  private function real_columns( $exclude = [] ) {
    return array_values( array_filter( array_keys( MWMAIL_LOG_COLUMNS ), function ( $c ) use ( $exclude ) {
      return ! in_array( $c, $exclude, true ) && $this->has_column( $c );
    } ) );
  }

  /**
   * The row a provider's delivery event is about. Emailit gives one ID per recipient,
   * stored space separated, hence the LIKEs; the recent-only window keeps those from
   * scanning the whole table.
   */
  public function find_by_message_id( $id ) {
    if ( $id === '' || ! $this->check_db() || ! $this->has_column( 'message_id' ) ) {
      return null;
    }
    $like   = $this->wpdb->esc_like( $id );
    $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 30 * DAY_IN_SECONDS );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $this->wpdb->get_row( $this->wpdb->prepare(
      "SELECT id, delivery, delivery_note FROM {$this->table_name} WHERE message_id = %s OR ( created >= %s AND ( message_id LIKE %s OR message_id LIKE %s OR message_id LIKE %s ) ) ORDER BY id DESC LIMIT 1",
      $id, $cutoff, $like . ' %', '% ' . $like, '% ' . $like . ' %'
    ), ARRAY_A );
    return $row ?: null;
  }

  /** Public so the mailer can skip building a payload nothing can store. */
  public function can_store_files() {
    return $this->check_db() && $this->has_files_column();
  }

  /**
   * One row, without the stored files: those can be megabytes and nothing on screen
   * needs the bytes, only whether they are still there. Column names come from our
   * own schema constant, never from input.
   */
  public function select_one( $id ) {
    if ( ! $this->check_db() ) {
      throw new Exception( esc_html__( 'Could not access the database.', 'meow-mailer' ) );
    }
    $columns  = implode( ', ', $this->real_columns( [ 'files' ] ) );
    $has_expr = $this->has_files_column() ? '( files IS NOT NULL AND LENGTH( files ) > 0 )' : '0';
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $row = $this->wpdb->get_row( $this->wpdb->prepare(
      "SELECT {$columns}, {$has_expr} AS has_files FROM {$this->table_name} WHERE id = %d",
      intval( $id )
    ), ARRAY_A );
    if ( $row ) {
      $row['has_files'] = ! empty( $row['has_files'] );
    }
    return $row;
  }

  /**
   * The stored files of a row, shaped the way the mailers read attachments, so a
   * resend hands them to the provider exactly like the first send did.
   *
   * @return array  [ [ 'name'=>, 'content'=>bytes, 'path'=>null, 'type'=>, 'inline'=>, 'cid'=> ], ... ]
   */
  public function files( $id ) {
    if ( ! $this->can_store_files() ) {
      return [];
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $json = $this->wpdb->get_var( $this->wpdb->prepare( "SELECT files FROM {$this->table_name} WHERE id = %d", intval( $id ) ) );
    $stored = json_decode( (string) $json, true );
    if ( ! is_array( $stored ) ) {
      return [];
    }

    $files = [];
    foreach ( $stored as $file ) {
      $content = base64_decode( (string) ( $file['content'] ?? '' ), true );
      if ( $content === false || $content === '' ) {
        continue;
      }
      $files[] = [
        'name'    => (string) ( $file['name'] ?? 'attachment' ),
        'content' => $content,
        'path'    => null,
        'type'    => (string) ( $file['type'] ?? '' ),
        'inline'  => ! empty( $file['inline'] ),
        'cid'     => (string) ( $file['cid'] ?? '' ),
      ];
    }
    return $files;
  }

  /**
   * How long stored attachments live. Shorter than the log on purpose: a row of text
   * is cheap to keep for years, a pile of invoice PDFs is not, and the reason to
   * resend an email is nearly always the same day it failed.
   */
  public static function stored_days() {
    return max( 1, (int) apply_filters( 'mwmail_stored_attachment_days', 30 ) );
  }

  /**
   * The most one email may add to the database. Over this, nothing is stored for
   * that email rather than part of it: a resend that quietly drops two files out of
   * three is worse than one that says it carries none.
   */
  public static function stored_limit() {
    return max( 0, (int) apply_filters( 'mwmail_stored_attachment_limit', 2 * MB_IN_BYTES ) );
  }

  /**
   * Counts per status. No filters means the whole table, which is what the status
   * bar shows; pass the dashboard's filters to describe the same set as the table.
   *
   * @return array  status => count
   */
  public function count_by_status( $filters = [] ) {
    if ( ! $this->check_db() ) {
      return [];
    }
    $where_sql = $this->filter_clause( $filters );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows  = $this->wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$this->table_name} WHERE {$where_sql} GROUP BY status", ARRAY_A );
    $stats = [];
    foreach ( (array) $rows as $row ) {
      $stats[ $row['status'] ] = (int) $row['total'];
    }
    return $stats;
  }

  /**
   * Mark as failed the Background Send emails still pending long after their request.
   * They are sent on shutdown, so a request killed before that (a host timeout, a
   * memory limit, a dropped connection) leaves them pending forever, and nothing
   * counted them. Never retried: whether the provider got the email before the
   * process died cannot be known, and a retry could deliver it twice.
   *
   * Throttled, since it runs from the admin failure notice as well as the daily cron.
   */
  public function fail_stale_pending( $minutes = 30 ) {
    if ( get_transient( 'mwmail_pending_sweep' ) || ! $this->check_db() ) {
      return 0;
    }
    set_transient( 'mwmail_pending_sweep', 1, 10 * MINUTE_IN_SECONDS );
    $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $minutes * MINUTE_IN_SECONDS ) );
    $error  = __( 'The request ended before this email was sent (the server stopped it). It may or may not have gone out: check with your provider before resending.', 'meow-mailer' );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return (int) $this->wpdb->query( $this->wpdb->prepare(
      "UPDATE {$this->table_name} SET status = 'failed', error = %s WHERE status = 'pending' AND created < %s",
      $error,
      $cutoff
    ) );
  }

  /**
   * @param int $after_id  only count failures newer than this log id (0 = all of them).
   */
  public function count_recent_failed( $hours = 24, $after_id = 0 ) {
    if ( ! $this->check_db() ) {
      return 0;
    }
    // Rows are stored in site-local time, so compute the cutoff in local time too.
    $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $hours * HOUR_IN_SECONDS ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return (int) $this->wpdb->get_var( $this->wpdb->prepare( "SELECT COUNT(*) FROM {$this->table_name} WHERE status = 'failed' AND created >= %s AND id > %d", $cutoff, max( 0, intval( $after_id ) ) ) );
  }

  /**
   * The most frequent error messages among the emails the filters describe. A panel
   * that says "12 failed" without saying why is one more click before anything is
   * learned.
   *
   * The status condition is forced: only a failure carries an error, so ranking them
   * under a "sent" filter would always be empty, and under no filter at all it would
   * be the same list either way.
   *
   * @return array  list of [ 'error' => string, 'total' => int ]
   */
  public function top_errors( $filters = [], $limit = 3 ) {
    if ( ! $this->check_db() ) {
      return [];
    }
    $where_sql = $this->filter_clause( array_merge( $filters, [ 'status' => 'failed' ] ) );
    // The clause is already prepared, so the LIMIT is prepared on its own and pasted
    // in. Feeding a built clause back through prepare() would have it read the % in a
    // search term's LIKE pattern as a placeholder and mangle the query.
    $limit_sql = $this->wpdb->prepare( ' LIMIT %d', max( 1, intval( $limit ) ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $this->wpdb->get_results(
      "SELECT error, COUNT(*) AS total FROM {$this->table_name} WHERE {$where_sql} AND error <> '' GROUP BY error ORDER BY total DESC{$limit_sql}",
      ARRAY_A
    );
    return array_map( function ( $row ) {
      return [ 'error' => (string) $row['error'], 'total' => (int) $row['total'] ];
    }, (array) $rows );
  }

  /**
   * One row per day for the last $days, each with its per-status counts. Days with
   * no email are filled in as zeroes: a chart that silently skips quiet days makes
   * a gap look like activity.
   *
   * @return array  list of [ 'day' => 'Y-m-d', 'sent' => int, 'failed' => int, 'offline' => int, 'pending' => int ]
   */
  public function daily_series( $days = 30, $filters = [] ) {
    $days  = max( 1, min( 365, intval( $days ) ) );
    $empty = [ 'sent' => 0, 'failed' => 0, 'offline' => 0, 'pending' => 0 ];

    // Build the calendar first, so the series is complete whatever the table holds.
    $series = [];
    $today  = current_time( 'timestamp' );
    for ( $i = $days - 1; $i >= 0; $i-- ) {
      $day = gmdate( 'Y-m-d', $today - ( $i * DAY_IN_SECONDS ) );
      $series[ $day ] = array_merge( [ 'day' => $day ], $empty );
    }

    if ( ! $this->check_db() ) {
      return array_values( $series );
    }

    $where_sql = $this->filter_clause( array_merge( $filters, [ 'days' => $days ] ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $this->wpdb->get_results(
      "SELECT DATE(created) AS day, status, COUNT(*) AS total FROM {$this->table_name} WHERE {$where_sql} GROUP BY day, status",
      ARRAY_A
    );

    foreach ( (array) $rows as $row ) {
      $day    = (string) $row['day'];
      $status = (string) $row['status'];
      if ( isset( $series[ $day ], $empty[ $status ] ) ) {
        $series[ $day ][ $status ] = (int) $row['total'];
      }
    }
    return array_values( $series );
  }

  /** The providers that carried the emails the filters describe, with their volume. */
  public function count_by_provider( $filters = [] ) {
    if ( ! $this->check_db() ) {
      return [];
    }
    $where_sql = $this->filter_clause( $filters );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $rows = $this->wpdb->get_results(
      "SELECT provider, COUNT(*) AS total FROM {$this->table_name} WHERE {$where_sql} AND provider <> '' GROUP BY provider ORDER BY total DESC",
      ARRAY_A
    );
    return array_map( function ( $row ) {
      return [ 'provider' => (string) $row['provider'], 'total' => (int) $row['total'] ];
    }, (array) $rows );
  }

  /** Highest failed log id, so the admin notice can remember what was already seen. */
  public function last_failed_id() {
    if ( ! $this->check_db() ) {
      return 0;
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return (int) $this->wpdb->get_var( "SELECT MAX(id) FROM {$this->table_name} WHERE status = 'failed'" );
  }

  #endregion

  #region Write

  public function insert( $data ) {
    if ( ! $this->check_db() ) {
      return false;
    }
    $row = [];
    foreach ( array_keys( MWMAIL_LOG_COLUMNS ) as $column ) {
      if ( $column === 'id' ) {
        continue;
      }
      if ( isset( $data[ $column ] ) && $this->has_column( $column ) ) {
        $row[ $column ] = $data[ $column ];
      }
    }
    if ( empty( $row['created'] ) ) {
      $row['created'] = current_time( 'mysql' );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $this->wpdb->insert( $this->table_name, $row );
    return $this->wpdb->insert_id;
  }

  public function update( $id, $data ) {
    if ( ! $this->check_db() ) {
      return false;
    }
    $row = [];
    foreach ( array_keys( MWMAIL_LOG_COLUMNS ) as $column ) {
      if ( $column !== 'id' && isset( $data[ $column ] ) && $this->has_column( $column ) ) {
        $row[ $column ] = $data[ $column ];
      }
    }
    if ( empty( $row ) ) {
      return false;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return $this->wpdb->update( $this->table_name, $row, [ 'id' => intval( $id ) ] );
  }

  public function delete( $ids ) {
    if ( ! $this->check_db() ) {
      return false;
    }
    $ids = array_filter( array_map( 'intval', (array) $ids ) );
    if ( empty( $ids ) ) {
      return 0;
    }
    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    return $this->wpdb->query( $this->wpdb->prepare( "DELETE FROM {$this->table_name} WHERE id IN ({$placeholders})", $ids ) );
  }

  public function clear() {
    if ( ! $this->check_db() ) {
      return false;
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    return $this->wpdb->query( "TRUNCATE TABLE {$this->table_name}" );
  }

  /** Drop the stored files of older rows, leaving the rows themselves alone. */
  public function prune_files( $days ) {
    if ( ! $this->can_store_files() ) {
      return false;
    }
    $days = intval( $days );
    if ( $days <= 0 ) {
      return 0;
    }
    $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return $this->wpdb->query( $this->wpdb->prepare(
      "UPDATE {$this->table_name} SET files = NULL WHERE files IS NOT NULL AND created < %s",
      $cutoff
    ) );
  }

  public function prune( $days ) {
    if ( ! $this->check_db() ) {
      return false;
    }
    $days = intval( $days );
    if ( $days <= 0 ) {
      return 0;
    }
    $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    return $this->wpdb->query( $this->wpdb->prepare( "DELETE FROM {$this->table_name} WHERE created < %s", $cutoff ) );
  }

  #endregion

  #region Database

  public function check_db() {
    if ( $this->db_check ) {
      return true;
    }
    if ( $this->does_table_exist( $this->table_name ) ) {
      $this->check_columns();
      $this->db_check = true;
    }
    elseif ( ! $this->create_attempted ) {
      // Once per request at most. When creation cannot succeed, every send and every
      // log query would otherwise run dbDelta again, which is expensive and fixes
      // nothing. That is what made the case-sensitivity bug above so costly.
      $this->create_attempted = true;
      $this->create_db();
      $this->db_check = $this->does_table_exist( $this->table_name );
    }
    return $this->db_check;
  }

  private function create_db() {
    try {
      $charset_collate = $this->wpdb->get_charset_collate();
      $definitions     = array_map(
        function ( $name, $definition ) {
          return "$name $definition";
        },
        array_keys( MWMAIL_LOG_COLUMNS ),
        MWMAIL_LOG_COLUMNS
      );
      $definitions = implode( ",\n", $definitions )
        . ', PRIMARY KEY (id), KEY created (created), KEY status (status), KEY message_id (message_id(64))';

      $sql = "CREATE TABLE {$this->table_name} ( {$definitions} ) {$charset_collate};";
      require_once ABSPATH . 'wp-admin/includes/upgrade.php';
      dbDelta( $sql );
      add_option( 'mwmail_db_logs_version', self::MWMAIL_DB_LOGS_VERSION );
    } catch ( Exception $e ) {
      if ( $this->core ) {
        $this->core->log( 'Error creating table: ' . $e->getMessage() );
      }
    }
  }

  private function check_columns() {
    $db_version = get_option( 'mwmail_db_logs_version' );
    if ( $db_version === self::MWMAIL_DB_LOGS_VERSION ) {
      return;
    }

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    $existing       = $this->wpdb->get_results( "DESCRIBE {$this->table_name}", ARRAY_A );
    $existing_names = array_column( $existing, 'Field' );

    $alter = [];
    foreach ( MWMAIL_LOG_COLUMNS as $name => $definition ) {
      if ( ! in_array( $name, $existing_names, true ) ) {
        $alter[] = "ADD COLUMN $name $definition";
      }
    }
    // Webhook events look rows up by it, one query per event.
    if ( ! in_array( 'message_id', $existing_names, true ) ) {
      $alter[] = 'ADD KEY message_id (message_id(64))';
    }
    if ( ! empty( $alter ) ) {
      // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
      $this->wpdb->query( "ALTER TABLE {$this->table_name} " . implode( ', ', $alter ) );
      $this->columns = null;
    }
    update_option( 'mwmail_db_logs_version', self::MWMAIL_DB_LOGS_VERSION );
  }

  /**
   * The name goes in exactly as WordPress built it, never lowercased. SHOW TABLES
   * LIKE compares case-sensitively wherever the server does, which on Linux is the
   * default (lower_case_table_names=0), so a site whose prefix carries a capital
   * (say "Dm0710_") would be told its own table did not exist, and would then try to
   * create it on every single request.
   *
   * The underscores are escaped too: LIKE reads them as single-character wildcards,
   * so without that an unrelated table could answer for ours.
   */
  private function does_table_exist( $table_name ) {
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $found = $this->wpdb->get_var( $this->wpdb->prepare(
      'SHOW TABLES LIKE %s',
      $this->wpdb->esc_like( $table_name )
    ) );
    return ! empty( $found );
  }

  #endregion
}
