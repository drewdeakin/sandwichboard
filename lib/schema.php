<?php

  /**
  * Checks that the database has what a feature needs before the feature runs.
  *
  * Each feature lists the tables (and columns) it depends on and the SQL file that creates them. A page for a
  * feature whose database isn't ready shows a plain "not available yet" instead of failing, and Manage > Setup
  * lists exactly what is missing and which SQL file to run. A module adds its feature with schema_register( ).
  *
  * Loaded by public/index.php before any module, and required (once) by the modules that use it.
  */

  require_once __DIR__ . '/site.php';

  /**
  * The features known to this site. Each module registers its own with schema_register( ); the ones every site
  * has (email preferences, rate limiting) are registered at the bottom of this file.
  *
  * 'needs' maps a table to the columns it must have (an empty list means the table only has to exist).
  */
  function schema_register( string $key, array $feature ) {

    $GLOBALS['schema_registry'][$key] = $feature;

  }

  function schema_features( ) {

    return $GLOBALS['schema_registry'] ?? [ ];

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

      echo $template->render( 'unavailable.twig', [ 'admin' => $admin, 'message' => schema_message( ) ] );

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

  $router->before( 'GET|POST', '/admin/setup.*', 'admin_guard' );

  $router->get( '/admin/setup', function( ) {

    global $template;

    $rows = [ ];

    foreach( schema_features( ) as $key => $feature ):

      $missing = schema_missing( $key );

      $rows[] = [ 'label' => $feature['label'], 'sql' => $feature['sql'], 'ready' => !$missing, 'missing' => $missing ];

    endforeach;

    require_once __DIR__ . '/maintenance.php';

    echo $template->render( 'admin/setup/homepage.twig', [ 'features' => $rows, 'maintenance' => maintenance_active( ) ] );

  });

  // Opens the site again after an update (see docs/UPDATING.md). CSRF is checked like every POST.
  $router->post( '/admin/setup/open', function( ) {

    require_once __DIR__ . '/maintenance.php';

    if( maintenance_set( false ) ): flash_set( 'success', 'The site is open to visitors.' ); else: flash_set( 'error', 'The site couldn\'t be reopened. Is the cache folder writable?' ); endif;

    header( 'Location: /admin/setup' );

  });

  // Features every site has -------------------------------------------------------

  schema_register( 'notifications', [ 'label' => 'Email preferences', 'sql' => 'sql/migrations/0002-all-gaps.sql', 'needs' => [ 'user' => [ 'user_notify_email' ] ] ] );
  schema_register( 'rate_limits', [ 'label' => 'Rate limiting', 'sql' => 'sql/migrations/0001-all-security-hardening.sql', 'needs' => [ 'rate_hit' => [ ] ] ] );

?>
