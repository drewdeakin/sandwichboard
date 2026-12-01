<?php

  /**
  * Email notifications, sent through Postmark (mail_send in lib/site.php).
  *
  * - Staff: when something is waiting for approval one short email says what is waiting and links to the right admin
  *   page. Needs "notifications": { "admin_email": "you@..." } in config.json; without it nothing is sent. At most
  *   30 an hour, so a flood can't flood the inbox. Each module says what it has waiting with notify_waiting_source( ).
  * - Members: when something of theirs is approved. On by default; each member can turn it off under Account
  *   (user.user_notify_email, the 'notifications' feature). Set "notifications": { "members": false } to switch
  *   member emails off for everyone.
  *
  * Sending never stops or changes what the visitor was doing: every failure is swallowed.
  *
  * Loaded by public/index.php before any module, and required (once) by the modules that use it.
  */

  require_once __DIR__ . '/site.php';

  function notify_admin_address( ) {

    $address = trim( (string) reg_setting( 'notifications.admin_email', '' ) );

    return filter_var( $address, FILTER_VALIDATE_EMAIL ) ? $address : '';

  }


  function notify_members_on( ) {

    $value = reg_setting( 'notifications.members', true );

    return !( $value === false || $value === 0 || $value === '0' || $value === 'false' );

  }


  function notify_link( string $path ) {

    return rtrim( site_base_url( ), '/' ) . $path;

  }

  // A module says what it has waiting for approval: a label ("forum posts"), the table, its status column and the admin
  // page to link to. notify_waiting_counts( ) counts 'pending' rows in each.

  function notify_waiting_source( string $label, string $table, string $column, string $path ) {

    $GLOBALS['notify_waiting'][$label] = [ $table, $column, $path ];

  }


  function notify_waiting_counts( ) {

    global $database;

    $counts = [ ];

    foreach( $GLOBALS['notify_waiting'] ?? [ ] as $label => [ $table, $column, $path ] ):

      try {

        $n = (int) $database->count( $table, [ $column => 'pending' ] );

        if( $n > 0 ): $counts[$label] = [ $n, $path ]; endif;

      } catch( \Throwable $e ) { }

    endforeach;

    return $counts;

  }

  // $what is a few words for the subject, e.g. "New review"

  function notify_admin_waiting( string $what ) {

    try {

      $to = notify_admin_address( );

      if( $to === '' ) return false;

      if( function_exists( 'rate_allow' ) && !rate_allow( 'notify_admin', 'all', 30, 3600 ) ) return false;

      $counts = notify_waiting_counts( );
      $summary = [ ];
      $lines = [ ];

      foreach( $counts as $label => [ $n, $path ] ):

        $summary[] = $n . ' ' . ( $n === 1 ? rtrim( $label, 's' ) : $label );
        $lines[] = ucfirst( $label ) . ': ' . $n . ' waiting - ' . notify_link( $path );

      endforeach;

      $site = site_display_name( );
      $subject = $what . ' to approve' . ( $summary ? ' (' . implode( ', ', $summary ) . ' waiting)' : '' );
      $text = $what . " is waiting for approval on $site.\n\n" . implode( "\n", $lines ) . "\n";

      mail_send( $to, $subject, $text );

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // Does this member want emails? [ email, wants ] or null if they can't be emailed.

  function notify_member_target( int $user_id ) {

    global $database;

    if( !notify_members_on( ) ) return null;

    $row = null;

    try {

      $row = $database->get( 'user', [ 'user_email', 'user_deleted', 'user_notify_email' ], [ 'user_id' => $user_id ] );

    } catch( \Throwable $e ) {

      // The column isn't there yet: everyone is on the default
      try { $row = $database->get( 'user', [ 'user_email', 'user_deleted' ], [ 'user_id' => $user_id ] ); } catch( \Throwable $e2 ) { return null; }

    }

    if( !$row || !empty( $row['user_deleted'] ) || !filter_var( $row['user_email'] ?? '', FILTER_VALIDATE_EMAIL ) ) return null;

    if( array_key_exists( 'user_notify_email', $row ) && $row['user_notify_email'] !== null && (int) $row['user_notify_email'] === 0 ) return null;

    return $row['user_email'];

  }


  function notify_member( int $user_id, string $subject, string $headline, ?string $path ) {

    try {

      $to = notify_member_target( $user_id );

      if( !$to ) return false;

      $site = site_display_name( );
      $text = $headline . "\n\n" . ( $path ? notify_link( $path ) . "\n\n" : '' ) . "You're getting this because it's your contribution to $site. You can turn these emails off under Account: " . notify_link( '/account/#notifications' ) . "\n";

      mail_send( $to, $subject, $text );

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // true / false for the signed-in member, or null if there's nothing to show (not signed in, or the column isn't there yet)

  function notify_preference( ) {

    global $database;

    $account = review_account( );

    if( !$account ) return null;

    try {

      $value = $database->get( 'user', 'user_notify_email', [ 'user_id' => $account['id'] ] );

      return $value === null || $value === false ? null : (int) $value !== 0;

    } catch( \Throwable $e ) {

      return null;

    }

  }


  // The setting on the account page ------------------------------------------------

  $router->post( '/account/notifications', function( ) {

    global $database;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    if( review_csrf_ok( ) ):

      try {

        $database->update( 'user', [ 'user_notify_email' => empty( $_POST['notify_email'] ) ? 0 : 1 ], [ 'user_id' => $account['id'] ] );

      } catch( \Throwable $e ) { }

    endif;

    header( 'Location: /account/#notifications' );

  });

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'notify_preference', function( ) { return notify_preference( ); } ) );

  endif;

  site_feature( 'notifications' );

?>
