<?php

  /**
  * Email notifications, sent through Postmark (mail_send in invites.php).
  *
  * - Staff: when something is waiting for approval (a review or tip, a photo, a forum post) one short email says
  *   what is waiting and links to the right admin page. Needs "notifications": { "admin_email": "you@..." } in
  *   config.json; without it nothing is sent. At most 30 an hour, so a flood can't flood the inbox.
  * - Members: when a review, tip, photo or forum post of theirs is approved. On by default; each member can turn it
  *   off under Account (user.user_notify_email, the 'notifications' feature in schema.php). Set "notifications": { "members": false } to switch
  *   member emails off for everyone.
  *
  * Sending never stops or changes what the visitor was doing: every failure is swallowed.
  */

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

  // ===========================================================================
  // To staff
  // ===========================================================================

  function notify_waiting_counts( ) {

    global $database;

    $counts = [ ];

    foreach( [ 'reviews' => [ 'place_review', 'review_status', '/admin/reviews/' ], 'photos' => [ 'place_image', 'image_status', '/admin/photos/' ], 'forum posts' => [ 'forum_post', 'post_status', '/admin/forum/' ] ] as $label => [ $table, $column, $path ] ):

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

  // ===========================================================================
  // To members
  // ===========================================================================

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

  // Called after a review or tip's status may have changed; sends only when it has just become published
  function notify_review_published( int $review_id, ?string $old_status ) {

    global $database;

    try {

      $review = $database->get( 'place_review', [ 'review_id', 'user_id', 'place_id', 'review_type', 'review_status' ], [ 'review_id' => $review_id ] );

      if( !$review || $review['review_status'] !== 'published' || $old_status === 'published' || empty( $review['user_id'] ) ) return false;

      $place = $database->get( 'place', [ 'place_name' ], [ 'place_id' => $review['place_id'] ] );
      $kind = $review['review_type'] === 'tip' ? 'tip' : 'review';
      $name = $place['place_name'] ?? 'the place';
      $path = function_exists( 'review_place_path' ) ? review_place_path( (int) $review['place_id'] ) : null;

      return notify_member( (int) $review['user_id'], 'Your ' . $kind . ' of ' . $name . ' is live', 'Your ' . $kind . ' of ' . $name . ' has been approved and is now on the site. Thanks for sharing it!', $path );

    } catch( \Throwable $e ) {

      return false;

    }

  }

  function notify_photo_published( int $image_id, ?string $old_status ) {

    global $database;

    try {

      $image = $database->get( 'place_image', [ 'image_id', 'image_user_id', 'place_id', 'image_status' ], [ 'image_id' => $image_id ] );

      if( !$image || $image['image_status'] !== 'published' || $old_status === 'published' || empty( $image['image_user_id'] ) ) return false;

      $place = $database->get( 'place', [ 'place_name' ], [ 'place_id' => $image['place_id'] ] );
      $name = $place['place_name'] ?? 'the place';
      $path = function_exists( 'review_place_path' ) ? review_place_path( (int) $image['place_id'] ) : null;

      return notify_member( (int) $image['image_user_id'], 'Your photo of ' . $name . ' is live', 'Your photo of ' . $name . ' has been approved and is now on the place\'s page. Thanks for sharing it!', $path );

    } catch( \Throwable $e ) {

      return false;

    }

  }

  function notify_forum_published( int $post_id, ?string $old_status ) {

    global $database;

    try {

      $post = $database->get( 'forum_post', [ 'post_id', 'user_id', 'thread_id', 'post_first', 'post_status' ], [ 'post_id' => $post_id ] );

      if( !$post || $post['post_status'] !== 'published' || $old_status === 'published' ) return false;

      $thread = $database->get( 'forum_thread', [ 'thread_title' ], [ 'thread_id' => $post['thread_id'] ] );

      return notify_member( (int) $post['user_id'], 'Your ' . ( $post['post_first'] ? 'thread' : 'reply' ) . ' is live', 'Your ' . ( $post['post_first'] ? 'thread' : 'reply in' ) . ' "' . ( $thread['thread_title'] ?? 'the forum' ) . '" has been approved and is now on the forum.', '/forum/thread/' . (int) $post['thread_id'] . '/#post-' . $post_id );

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // ===========================================================================
  // The setting on the account page
  // ===========================================================================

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
