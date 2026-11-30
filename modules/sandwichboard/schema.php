<?php

  /**
  * Checks that the database has what a feature needs before the feature runs.
  *
  * Each feature lists the tables (and columns) it depends on and the SQL file that creates them. A page for a
  * feature whose database isn't ready shows a plain "not available yet" instead of failing, and Manage > Setup
  * lists exactly what is missing and which SQL file to run. Add a new feature by adding it to schema_features( ).
  *
  * Loaded first from modules/sandwichboard.php so the other module files can use it.
  */

  function schema_features( ) {

    return [
      'invites' => [ 'label' => 'Invites and waitlist', 'sql' => 'sql/part-8c2.sql', 'needs' => [ 'waitlist' => [ ], 'invite' => [ ], 'user' => [ 'user_invited_by', 'user_invite_id', 'user_invite_extra' ] ] ],
      'points' => [ 'label' => 'Points', 'sql' => 'sql/part-9a.sql', 'needs' => [ 'points_ledger' => [ ] ] ],
      'rewards' => [ 'label' => 'Badges and monthly draw', 'sql' => 'sql/part-9b.sql', 'needs' => [ 'points_ledger' => [ ], 'user_badge' => [ ], 'draw' => [ ] ] ],
      'photos' => [ 'label' => 'Member photos', 'sql' => 'sql/part-8d.sql', 'needs' => [ 'place_image' => [ 'image_user_id' ] ] ],
      'forum' => [ 'label' => 'Forum', 'sql' => 'sql/forum.sql', 'needs' => [ 'forum_board' => [ ], 'forum_thread' => [ ], 'forum_post' => [ ], 'forum_report' => [ ] ] ],
      'notifications' => [ 'label' => 'Email preferences', 'sql' => 'sql/gaps.sql', 'needs' => [ 'user' => [ 'user_notify_email' ] ] ],
      'rate_limits' => [ 'label' => 'Rate limiting', 'sql' => 'sql/security-hardening.sql', 'needs' => [ 'rate_hit' => [ ] ] ],
    ];

  }

  // Can this table (or column of it) be read? Names come from schema_features( ), never from a visitor.
  function schema_has( string $table, ?string $column = null ) {

    global $database;

    try {

      $statement = $database->query( 'SELECT ' . ( $column !== null ? '`' . $column . '`' : '*' ) . ' FROM `' . $table . '` LIMIT 0' );

      if( $statement === false || $statement === null ) return false;

      if( is_object( $statement ) && method_exists( $statement, 'closeCursor' ) ): $statement->closeCursor( ); endif;

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // What a feature still needs: a list like [ 'forum_post', 'user.user_notify_email' ]. Empty means it's ready.
  function schema_missing( string $feature ) {

    $features = schema_features( );

    if( !isset( $features[$feature] ) ) return [ ];

    $missing = [ ];

    foreach( $features[$feature]['needs'] as $table => $columns ):

      if( !schema_has( $table ) ):

        $missing[] = $table;

        continue;

      endif;

      foreach( $columns as $column ):

        if( !schema_has( $table, $column ) ): $missing[] = $table . '.' . $column; endif;

      endforeach;

    endforeach;

    return $missing;

  }

  // Is this feature's database ready? Once it is, that's remembered for the visitor's session, so the check
  // costs nothing on later pages. A "not ready" answer is never remembered, so it clears itself as soon as the
  // SQL has been run.
  function schema_ready( string $feature ) {

    static $this_request = [ ];

    if( isset( $this_request[$feature] ) ) return $this_request[$feature];

    if( !empty( $_SESSION['schema_ready'][$feature] ) && $_SESSION['schema_ready'][$feature] > time( ) - 600 ):

      return $this_request[$feature] = true;

    endif;

    $ready = !schema_missing( $feature );

    if( $ready ):

      $_SESSION['schema_ready'][$feature] = time( );

    else:

      unset( $_SESSION['schema_ready'][$feature] );

    endif;

    return $this_request[$feature] = $ready;

  }

  // The same words everywhere, for anything shown to a visitor or an admin
  function schema_message( ) {

    return 'This part of the site isn\'t available yet.';

  }

  /**
  * Before-handler: if the feature isn't ready, show a plain page instead of the feature and stop.
  * $admin: true for admin pages (points the admin at Setup), false for pages visitors see.
  */
  function schema_guard( string $pattern, string $feature, bool $admin ) {

    global $router;

    $router->before( 'GET|POST', $pattern, function( ) use ( $feature, $admin ) {

      if( schema_ready( $feature ) ) return;

      global $template;

      http_response_code( $admin ? 200 : 503 );

      echo $template->render( 'sandwichboard/unavailable.twig', [ 'admin' => $admin, 'message' => schema_message( ) ] );

      exit;

    });

  }

  // ===========================================================================
  // Manage > Setup
  // ===========================================================================

  $manage['setup'] = [
    'label' => 'Setup',
    'href' => '/admin/setup/',
    'icon' => '',
    'count' => function( ) {

      $n = 0;

      foreach( array_keys( schema_features( ) ) as $feature ): if( schema_missing( $feature ) ): $n++; endif; endforeach;

      return $n;

    },
    'stat' => 'need attention',
  ];

  $router->before( 'GET|POST', '/admin/setup.*', $place_guard );

  $router->get( '/admin/setup', function( ) {

    global $template;

    $rows = [ ];

    foreach( schema_features( ) as $key => $feature ):

      $missing = schema_missing( $key );

      $rows[] = [ 'label' => $feature['label'], 'sql' => $feature['sql'], 'ready' => !$missing, 'missing' => $missing ];

    endforeach;

    echo $template->render( 'admin/setup/homepage.twig', [ 'features' => $rows ] );

  });
