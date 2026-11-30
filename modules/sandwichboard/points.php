<?php

  /**
  * Part 9a: the points ledger.
  *
  * Loaded from the end of modules/sandwichboard.php.
  *
  * Points come from a ledger: one row per contribution, so awarding is repeatable without double counting and a
  * removed contribution takes its points back (the row is marked reversed, never deleted). Each row records the
  * calendar month it was earned in, ready for the monthly draw in part 9b (which also adds levels and badges).
  *
  * config.json (optional): "points": { "review": 20, "tip": 10, "photo": 10, "invite": 25 }
  */

  // ===========================================================================
  // Settings
  // ===========================================================================

  function points_settings( ) {

    return [
      'review' => (int) reg_setting( 'points.review', 20 ),
      'tip' => (int) reg_setting( 'points.tip', 10 ),
      'photo' => (int) reg_setting( 'points.photo', 10 ),
      'invite' => (int) reg_setting( 'points.invite', 25 ),
    ];

  }

  function points_event_labels( ) {

    return [ 'review' => 'Review published', 'tip' => 'Tip published', 'photo' => 'Photo published', 'invite' => 'Invited member joined', 'adjust' => 'Adjustment' ];

  }

  function points_month( ?int $time = null ) {

    return date( 'Y-m', $time ?? time( ) );

  }

  function points_month_valid( string $month ) {

    return (bool) preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $month );

  }

  function points_month_label( string $month ) {

    return date( 'F Y', strtotime( $month . '-01' ) );

  }

  // ===========================================================================
  // The ledger
  // ===========================================================================

  function points_total( int $user_id ) {

    global $database;

    try {

      return (int) $database->sum( 'points_ledger', 'ledger_points', [ 'user_id' => $user_id, 'ledger_reversed' => null ] );

    } catch( \Throwable $e ) {

      return 0;

    }

  }

  function points_month_total( int $user_id, string $month ) {

    global $database;

    try {

      return (int) $database->sum( 'points_ledger', 'ledger_points', [ 'user_id' => $user_id, 'ledger_month' => $month, 'ledger_reversed' => null ] );

    } catch( \Throwable $e ) {

      return 0;

    }

  }

  /**
  * Gives a member points for one thing, once. The same ($ref_type, $ref_id) again does nothing; if it had been
  * taken back it is restored, and if the event changed (a tip edited into a review) it is re-scored.
  * $points defaults to the amount for the event. Never throws: if the tables aren't there yet it returns false.
  */
  function points_record( int $user_id, string $event, ?string $ref_type, ?int $ref_id, ?int $points = null, ?string $note = null ) {

    global $database;

    try {

      $points = $points ?? ( points_settings( )[$event] ?? 0 );

      $existing = ( $ref_type !== null && $ref_id !== null ) ? $database->get( 'points_ledger', '*', [ 'ledger_ref_type' => $ref_type, 'ledger_ref_id' => $ref_id ] ) : null;

      if( $existing ):

        if( (int) $existing['user_id'] !== $user_id ): return false; endif;

        if( $existing['ledger_reversed'] !== null || $existing['ledger_event'] !== $event || (int) $existing['ledger_points'] !== $points ):

          $database->update( 'points_ledger', [ 'ledger_event' => $event, 'ledger_points' => $points, 'ledger_reversed' => null ], [ 'ledger_id' => $existing['ledger_id'] ] );

        endif;

      else:

        $database->insert( 'points_ledger', [
          'user_id' => $user_id,
          'ledger_event' => $event,
          'ledger_ref_type' => $ref_type,
          'ledger_ref_id' => $ref_id,
          'ledger_points' => $points,
          'ledger_month' => points_month( ),
          'ledger_note' => $note,
          'ledger_created' => time( ),
        ] );

      endif;

      if( function_exists( 'badges_check' ) ): badges_check( $user_id ); endif;

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // Takes the points for one thing back (kept in the ledger, marked reversed).
  function points_reverse( string $ref_type, int $ref_id ) {

    global $database;

    try {

      $database->update( 'points_ledger', [ 'ledger_reversed' => time( ) ], [ 'ledger_ref_type' => $ref_type, 'ledger_ref_id' => $ref_id, 'ledger_reversed' => null ] );

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  /**
  * Makes a review or tip's points match its current state: published with an account gets points, anything
  * else (pending, hidden, deleted) has them taken back. Called wherever a review's status can change.
  */
  function points_sync_review( int $review_id ) {

    global $database;

    try {

      $review = $database->get( 'place_review', [ 'review_id', 'user_id', 'review_type', 'review_status' ], [ 'review_id' => $review_id ] );

    } catch( \Throwable $e ) {

      return false;

    }

    if( $review && $review['review_status'] === 'published' && !empty( $review['user_id'] ) ):

      return points_record( (int) $review['user_id'], $review['review_type'] === 'tip' ? 'tip' : 'review', 'contribution', $review_id );

    endif;

    return points_reverse( 'contribution', $review_id );

  }

  // Same for a photo: published with a member behind it earns points, anything else (or gone) takes them back
  function points_sync_image( int $image_id ) {

    global $database;

    try {

      $image = $database->get( 'place_image', [ 'image_id', 'image_user_id', 'image_status' ], [ 'image_id' => $image_id ] );

    } catch( \Throwable $e ) {

      return false;

    }

    if( $image && $image['image_status'] === 'published' && !empty( $image['image_user_id'] ) ):

      return points_record( (int) $image['image_user_id'], 'photo', 'photo', $image_id );

    endif;

    return points_reverse( 'photo', $image_id );

  }

  // The inviter gets their points when the person they invited joins.
  function points_award_invite( array $invite ) {

    if( empty( $invite['invite_user_id'] ) || empty( $invite['invite_id'] ) ) return false;

    return points_record( (int) $invite['invite_user_id'], 'invite', 'invite', (int) $invite['invite_id'] );

  }

  // ===========================================================================
  // The account page section
  // ===========================================================================

  function points_panel( ) {

    try {

      return points_panel_build( );

    } catch( \Throwable $e ) {

      return null;

    }

  }

  function points_panel_build( ) {

    global $database;

    $account = review_account( );

    if( !$account ): return null; endif;

    // Proves the tables exist; throws (and hides the section) if not
    $database->count( 'points_ledger', [ 'user_id' => $account['id'] ] );

    $total = points_total( $account['id'] );
    $month = points_month( );
    $settings = points_settings( );

    $recent = [];

    foreach( $database->select( 'points_ledger', [ 'ledger_event', 'ledger_points', 'ledger_created', 'ledger_reversed', 'ledger_note' ], [ 'user_id' => $account['id'], 'ORDER' => [ 'ledger_created' => 'DESC', 'ledger_id' => 'DESC' ], 'LIMIT' => 10 ] ) ?: [] as $r ):

      $recent[] = [
        'what' => points_event_labels( )[ $r['ledger_event'] ] ?? $r['ledger_event'],
        'note' => $r['ledger_note'],
        'points' => (int) $r['ledger_points'],
        'when' => (int) $r['ledger_created'],
        'reversed' => $r['ledger_reversed'] !== null,
      ];

    endforeach;

    $extra = [ ];

    // Levels, badges and the draw (part 9b); the section still works if their tables aren't there yet
    if( function_exists( 'rewards_panel' ) ):

      try { $extra = rewards_panel( $account['id'] ); } catch( \Throwable $e ) { $extra = [ ]; }

    endif;

    return $extra + [
      'total' => $total,
      'month_label' => points_month_label( $month ),
      'month_points' => points_month_total( $account['id'], $month ),
      'earn' => [
        [ 'what' => 'Review', 'points' => $settings['review'] ],
        [ 'what' => 'Tip', 'points' => $settings['tip'] ],
        [ 'what' => 'Photo', 'points' => $settings['photo'] ],
        [ 'what' => 'Invited member joins', 'points' => $settings['invite'] ],
      ],
      'recent' => $recent,
    ];

  }

  // ===========================================================================
  // Admin: points
  // ===========================================================================

  $manage['points'] = [
    'label' => 'Points',
    'href' => '/admin/points/',
    'icon' => '',
    'count' => function( ) { global $database; try { return (int) $database->count( 'points_ledger', [ 'ledger_reversed' => null ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'awards',
  ];

  $router->before( 'GET|POST', '/admin/points.*', $place_guard );

  schema_guard( '/admin/points.*', 'points', true );

  function points_back( string $path, string $type, string $message ) {

    flash_set( $type, $message );

    header( 'Location: ' . $path );

  }

  $router->mount( '/admin/points', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [ ];
      unset( $_SESSION['flash'] );

      $q = trim( (string) ( $_GET['q'] ?? '' ) );
      $member = null;
      $ledger = [ ];
      $top = [ ];
      $missing_table = false;

      try {

        if( $q !== '' ):

          $user = $database->get( 'user', [ 'user_id', 'user_username', 'user_email', 'user_deleted' ], [ 'user_username' => $q ] );

          if( $user ):

            $total = points_total( (int) $user['user_id'] );

            $member = [ 'id' => (int) $user['user_id'], 'username' => $user['user_username'], 'email' => $user['user_email'], 'deleted' => !empty( $user['user_deleted'] ), 'total' => $total, 'month' => points_month_total( (int) $user['user_id'], points_month( ) ) ];

            $ledger = $database->select( 'points_ledger', '*', [ 'user_id' => $user['user_id'], 'ORDER' => [ 'ledger_created' => 'DESC', 'ledger_id' => 'DESC' ], 'LIMIT' => 50 ] ) ?: [ ];

          endif;

        endif;

        $top = $database->query( 'SELECT u.user_username AS username, SUM(l.ledger_points) AS total FROM points_ledger l JOIN `user` u ON u.user_id = l.user_id WHERE l.ledger_reversed IS NULL AND u.user_deleted IS NULL AND u.user_username IS NOT NULL GROUP BY l.user_id, u.user_username HAVING SUM(l.ledger_points) > 0 ORDER BY total DESC LIMIT 20' )->fetchAll( \PDO::FETCH_ASSOC );

      } catch( \Throwable $e ) {

        $missing_table = true;

      }

      echo $template->render( 'admin/points/homepage.twig', [ 'q' => $q, 'member' => $member, 'ledger' => $ledger, 'labels' => points_event_labels( ), 'top' => $top, 'toast' => $toast, 'missing_table' => $missing_table, 'csrf' => review_csrf( ), 'settings' => points_settings( ) ] );

    });

    // A manual correction, with a reason that members can see in their history
    $router->post( '/adjust', function( ) {

      global $database;

      if( !review_csrf_ok( ) ): points_back( '/admin/points/', 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $name = trim( (string) ( $_POST['username'] ?? '' ) );
      $points = (int) ( $_POST['points'] ?? 0 );
      $note = trim( (string) ( $_POST['note'] ?? '' ) );
      $back = '/admin/points/?q=' . urlencode( $name );

      if( $points === 0 || abs( $points ) > 1000 ): points_back( $back, 'error', 'Enter a number of points between -1000 and 1000 (not 0).' ); return; endif;

      if( $note === '' || mb_strlen( $note ) > 200 ): points_back( $back, 'error', 'Give a short reason (up to 200 characters).' ); return; endif;

      $user = $database->get( 'user', [ 'user_id' ], [ 'user_username' => $name, 'user_deleted' => null ] );

      if( !$user ): points_back( $back, 'error', 'No member is called ' . $name . '.' ); return; endif;

      if( points_record( (int) $user['user_id'], 'adjust', null, null, $points, $note ) ):

        points_back( $back, 'success', 'Done: ' . ( $points > 0 ? '+' : '' ) . $points . ' points for ' . $name . '.' );

      else:

        points_back( $back, 'error', 'It couldn\'t be saved. Please try again.' );

      endif;

    });

    // Awards points for everything that was published before this feature existed. Safe to run again.
    $router->post( '/backfill', function( ) {

      global $database;

      if( !review_csrf_ok( ) ): points_back( '/admin/points/', 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $count = 0;
      $users = [ ];

      try {

        foreach( $database->select( 'place_review', [ 'review_id', 'user_id' ], [ 'review_status' => 'published', 'user_id[!]' => null ] ) ?: [ ] as $r ):

          if( points_sync_review( (int) $r['review_id'] ) ): $count++; $users[ (int) $r['user_id'] ] = true; endif;

        endforeach;

        foreach( $database->select( 'place_image', [ 'image_id', 'image_user_id' ], [ 'image_status' => 'published', 'image_user_id[!]' => null ] ) ?: [ ] as $img ):

          if( points_sync_image( (int) $img['image_id'] ) ): $count++; $users[ (int) $img['image_user_id'] ] = true; endif;

        endforeach;

        foreach( $database->select( 'invite', [ 'invite_id', 'invite_user_id' ], [ 'invite_status' => 'used', 'invite_user_id[!]' => null ] ) ?: [ ] as $i ):

          if( points_award_invite( $i ) ): $count++; $users[ (int) $i['invite_user_id'] ] = true; endif;

        endforeach;

        points_back( '/admin/points/', 'success', 'Checked ' . $count . ' contribution' . ( $count === 1 ? '' : 's' ) . ' for ' . count( $users ) . ' member' . ( count( $users ) === 1 ? '' : 's' ) . '.' );

      } catch( \Throwable $e ) {

        points_back( '/admin/points/', 'error', 'It couldn\'t run. Please try again.' );

      }

    });

  });

  // ===========================================================================
  // Twig
  // ===========================================================================

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'points_panel', function( ) { return points_panel( ); } ) );

  endif;

  require __DIR__ . '/rewards.php';
