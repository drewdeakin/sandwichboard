<?php

  /**
  * Helpers every site shares: settings, site name and address, email, the signed-in account, the admin guard and
  * the list of features a site has switched on.
  *
  * Loaded by public/index.php before any module, and required again (once) by the modules that use it, so a module
  * file never depends on load order. Nothing here is specific to one site.
  */

  // ===========================================================================
  // Settings, site name and address
  // ===========================================================================

  function reg_setting( string $key, $default = null ) {

    global $config;

    try {

      $value = ( isset( $config ) && is_object( $config ) ) ? $config->get( $key ) : null;

    } catch( \Throwable $e ) {

      $value = null;

    }

    return $value ?? $default;

  }

  // Used by index.php's change-password route as well as registration
  function password_min_length( ) {

    return max( 6, (int) reg_setting( 'registration.password_min', 8 ) );

  }

  function site_base_url( ) {

    $url = reg_setting( 'site.url' );

    if( is_string( $url ) && preg_match( '#^https?://[a-z0-9.-]+(:\d+)?$#i', rtrim( $url, '/' ) ) ):

      return rtrim( $url, '/' );

    endif;

    $host = (string) ( $_SERVER['HTTP_HOST'] ?? '' );

    if( !preg_match( '/^[a-z0-9.-]+(:\d+)?$/i', $host ) ): return ''; endif;

    return ( ( $_SERVER['HTTPS'] ?? '' ) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://' ) . $host;

  }

  function site_display_name( ) {

    return (string) reg_setting( 'site.name', 'Sandwichboard' );

  }

  /**
  * Sends one email through Postmark. Returns [ bool $ok, string $error ].
  * Tests can set $GLOBALS['mail_transport'] to a callable( $to, $subject, $text, $html ) instead.
  */
  function mail_send( string $to, string $subject, string $text, string $html = '' ) {

    if( isset( $GLOBALS['mail_transport'] ) && is_callable( $GLOBALS['mail_transport'] ) ):

      return call_user_func( $GLOBALS['mail_transport'], $to, $subject, $text, $html );

    endif;

    $token = (string) reg_setting( 'postmark.token', '' );
    $from = (string) reg_setting( 'postmark.from', '' );

    if( $token === '' || $from === '' ): return [ false, 'Email isn\'t set up yet.' ]; endif;

    if( !function_exists( 'curl_init' ) ): return [ false, 'curl isn\'t available.' ]; endif;

    $body = [ 'From' => $from, 'To' => $to, 'Subject' => $subject, 'TextBody' => $text, 'MessageStream' => (string) reg_setting( 'postmark.stream', 'outbound' ) ];

    if( $html !== '' ): $body['HtmlBody'] = $html; endif;

    $ch = curl_init( 'https://api.postmarkapp.com/email' );

    curl_setopt_array( $ch, [
      CURLOPT_POST => true,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 8,
      CURLOPT_CONNECTTIMEOUT => 4,
      CURLOPT_HTTPHEADER => [ 'Accept: application/json', 'Content-Type: application/json', 'X-Postmark-Server-Token: ' . $token ],
      CURLOPT_POSTFIELDS => json_encode( $body ),
    ] );

    $response = curl_exec( $ch );
    $status = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    $err = curl_error( $ch );

    curl_close( $ch );

    if( $response === false ): return [ false, $err ?: 'Couldn\'t reach the email service.' ]; endif;

    $data = json_decode( (string) $response, true );

    if( $status === 200 && is_array( $data ) && (int) ( $data['ErrorCode'] ?? 1 ) === 0 ): return [ true, '' ]; endif;

    return [ false, is_array( $data ) && !empty( $data['Message'] ) ? (string) $data['Message'] : 'The email service refused it.' ];

  }

  function admin_pager( int $total, int $page, int $per, string $path, array $params ) {

    $pages = max( 1, (int) ceil( $total / $per ) );
    $page = max( 1, min( $pages, $page ) );
    $url = function( int $n ) use ( $path, $params ) { return $path . '?' . http_build_query( array_filter( $params + [ 'page' => $n ], fn( $v ) => $v !== '' && $v !== null && $v !== 1 || false ) ); };

    return [ 'page' => $page, 'total_pages' => $pages, 'total' => $total, 'offset' => ( $page - 1 ) * $per, 'prev' => $page > 1 ? $url( $page - 1 ) : null, 'next' => $page < $pages ? $url( $page + 1 ) : null ];

  }


  // The signed-in account, or null. Deleted accounts count as signed out.
  // username is null until they choose one (or if the username column isn't there yet).
  function review_account( ) {

    global $database;

    if( !user( ) ) return null;

    $id = current_user_id( );

    if( !$id ) return null;

    try {

      $row = $database->get( 'user', [ 'user_id', 'user_created', 'user_deleted', 'user_username', 'user_username_changed' ], [ 'user_id' => $id ] );

    } catch( \Throwable $e ) {

      try {

        $row = $database->get( 'user', [ 'user_id', 'user_created', 'user_deleted' ], [ 'user_id' => $id ] );

      } catch( \Throwable $e2 ) {

        return null;

      }

    }

    if( !$row || !empty( $row['user_deleted'] ) ) return null;

    return [ 'id' => (int) $row['user_id'], 'created' => (int) $row['user_created'], 'username' => ( $row['user_username'] ?? null ) ?: null, 'username_changed' => (int) ( $row['user_username_changed'] ?? 0 ) ];

  }

  function review_csrf( ) {

    if( empty( $_SESSION['csrf'] ) ):

      $_SESSION['csrf'] = bin2hex( random_bytes( 16 ) );

    endif;

    return $_SESSION['csrf'];

  }

  function review_csrf_ok( ) {

    return !empty( $_SESSION['csrf'] ) && hash_equals( $_SESSION['csrf'], (string) ( $_POST['csrf'] ?? '' ) );

  }


  // ===========================================================================
  // Admin access and site features
  // ===========================================================================

  // Before-handler for admin pages: staff only, anyone else gets a 404. Use as $router->before( 'GET|POST', '/admin/x.*', 'admin_guard' ).
  function admin_guard( ) {

    global $router;

    if( !( user( ) && user_role( ) <= 2 ) ):

      $router->trigger404( );

      exit;

    endif;

  }

  /**
  * A module calls site_feature( 'usernames' ) to say this site has that feature. The list is the `features` Twig
  * global, so shared templates (the account page, registration) only show what the site actually has.
  */
  function site_feature( string $name, bool $on = true ) {

    global $template;

    $GLOBALS['site_features'][$name] = $on;

    if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addGlobal' ) ):

      try {

        $template->addGlobal( 'features', $GLOBALS['site_features'] );

      } catch( \Throwable $e ) {

        // Twig only takes globals before the first page is drawn; modules all load before that

      }

    endif;

    return $GLOBALS['site_features'];

  }

  function site_has_feature( string $name ) {

    return !empty( $GLOBALS['site_features'][$name] );

  }

  // ===========================================================================
  // The page header: brand, navigation and search box
  // ===========================================================================

  // The name shown top left: "site.domain" if set, else the site's address without https://, else its name
  function site_brand( ) {

    $domain = trim( (string) reg_setting( 'site.domain', '' ) );

    if( $domain !== '' ) return $domain;

    $host = (string) parse_url( site_base_url( ), PHP_URL_HOST );

    return $host !== '' ? $host : site_display_name( );

  }

  // A module adds a link to the header: site_nav_add( 'Events', '/events/' ). Home is always first.
  function site_nav_add( string $label, string $href ) {

    $GLOBALS['site_nav'][] = [ 'label' => $label, 'href' => $href ];

  }

  function site_nav( ) {

    return array_merge( [ [ 'label' => 'Home', 'href' => '/' ] ], $GLOBALS['site_nav'] ?? [ ] );

  }

  // A module says where the header's search box goes and what it asks for. No search set means no box.
  function site_search_set( string $action, string $placeholder, string $field = 'q' ) {

    $GLOBALS['site_search'] = [ 'action' => $action, 'placeholder' => $placeholder, 'field' => $field ];

  }

  function site_search( ) {

    return $GLOBALS['site_search'] ?? null;

  }

  /**
  * The shared account and registration templates call a few functions that only some sites have (usernames,
  * invites, points). Twig refuses to draw a template that calls a function it doesn't know, even inside an
  * {% if %} that is never true, so each of these is always registered here and does nothing until a module gives
  * it a real job with site_twig( ).
  */
  function site_twig( string $name, callable $fn ) {

    $GLOBALS['site_twig'][$name] = $fn;

  }

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'account_csrf', function( ) { return review_csrf( ); } ) );
    $template->addFunction( new \Twig\TwigFunction( 'site_brand', function( ) { return site_brand( ); } ) );
    $template->addFunction( new \Twig\TwigFunction( 'site_nav', function( ) { return site_nav( ); } ) );
    $template->addFunction( new \Twig\TwigFunction( 'site_search', function( ) { return site_search( ); } ) );

    foreach( [ 'current_username' => null, 'username_wait_days' => 0, 'username_rules' => [ ], 'invite_panel' => null, 'points_panel' => null ] as $site_twig_name => $site_twig_default ):

      $template->addFunction( new \Twig\TwigFunction( $site_twig_name, function( ...$args ) use ( $site_twig_name, $site_twig_default ) {

        $fn = $GLOBALS['site_twig'][$site_twig_name] ?? null;

        return $fn ? $fn( ...$args ) : $site_twig_default;

      } ) );

    endforeach;

  endif;

?>
