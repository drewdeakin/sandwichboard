<?php

  /**
  * Security helpers: the visitor's IP, CSRF protection, rate limiting and safe cookies.
  *
  * Required from public/index.php after the config, database, template and router exist.
  *
  * config.json (all optional):
  *   "security": {
  *     "csrf": true,                         // enforce CSRF on every POST (a module can also switch this on)
  *     "proxy_header": "HTTP_X_FORWARDED_FOR", // only if the site sits behind a proxy/CDN: which header holds the visitor's IP
  *     "trusted_proxies": [ "10.0.0.1" ]     // optional: only believe that header when the request comes from one of these
  *   }
  *
  * Without proxy_header the IP is REMOTE_ADDR, which can't be faked by the visitor. If the site IS behind a proxy and
  * proxy_header isn't set, every visitor shares the proxy's address and rate limits would hit everyone together.
  */

  // ===========================================================================
  // Visitor IP
  // ===========================================================================

  function client_ip( ) {

    global $config;

    $remote = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
    $header = '';
    $trusted = [ ];

    try {

      $header = (string) $config->get( 'security.proxy_header' );
      $trusted = (array) ( $config->get( 'security.trusted_proxies' ) ?? [ ] );

    } catch( \Throwable $e ) { }

    if( $header !== '' && ( !$trusted || in_array( $remote, $trusted, true ) ) && !empty( $_SERVER[$header] ) ):

      // A list ("client, proxy1, proxy2"): the right-most address that isn't one of our proxies is the real client
      $parts = array_reverse( array_map( 'trim', explode( ',', (string) $_SERVER[$header] ) ) );

      foreach( $parts as $candidate ):

        if( filter_var( $candidate, FILTER_VALIDATE_IP ) && !in_array( $candidate, $trusted, true ) ): return $candidate; endif;

      endforeach;

    endif;

    return $remote !== '' ? $remote : '0.0.0.0';

  }

  // ===========================================================================
  // Cookies
  // ===========================================================================

  function secure_request( ) {

    return !empty( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== 'off';

  }

  // Login cookies: not readable by scripts, not sent on cross-site requests, HTTPS-only when the site is on HTTPS
  function auth_cookie( string $name, string $value, int $expires, bool $clear = false ) {

    return setcookie( $name, $clear ? '' : $value, [ 'expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => secure_request( ) ] );

  }

  // ===========================================================================
  // CSRF
  // ===========================================================================

  function csrf_token( ) {

    if( empty( $_SESSION['csrf'] ) ):

      $_SESSION['csrf'] = bin2hex( random_bytes( 16 ) );

    endif;

    return $_SESSION['csrf'];

  }

  function csrf_field( ) {

    return '<input type="hidden" name="csrf" value="' . htmlspecialchars( csrf_token( ), ENT_QUOTES ) . '">';

  }

  // The token from the form field or, for scripts, the X-CSRF-Token header
  function csrf_valid( ) {

    $sent = (string) ( $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '' );

    return !empty( $_SESSION['csrf'] ) && $sent !== '' && hash_equals( $_SESSION['csrf'], $sent );

  }

  // Switch enforcement on (a module calls csrf_enforce( true ) when its templates all carry the token)
  function csrf_enforce( ?bool $on = null ) {

    global $config;

    static $enforce = null;

    if( $on !== null ): $enforce = $on; endif;

    if( $enforce === null ):

      try { $enforce = (bool) $config->get( 'security.csrf' ); } catch( \Throwable $e ) { $enforce = false; }

    endif;

    return $enforce;

  }

  function csrf_reject( ) {

    http_response_code( 403 );

    // An upload bigger than post_max_size arrives with no fields at all
    $too_big = empty( $_POST ) && empty( $_FILES ) && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0;
    $message = $too_big ? 'That upload is too big for the server to accept.' : 'Your session expired, so nothing was saved. Go back, refresh the page and try again.';

    $wants_json = stripos( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ), 'application/json' ) !== false || isset( $_SERVER['HTTP_X_CSRF_TOKEN'] ) || strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/api/' ) === 0;

    if( $wants_json ):

      header( 'Content-Type: application/json' );

      echo json_encode( [ 'success' => false, 'errors' => [ 'form' => [ $message ] ], 'error' => $message ] );

    else:

      header( 'Content-Type: text/html; charset=utf-8' );

      echo '<!doctype html><meta charset="utf-8"><title>Please try again</title><p>' . htmlspecialchars( $message ) . '</p><p><a href="javascript:history.back()">Go back</a></p>';

    endif;

  }

  // ===========================================================================
  // Rate limiting
  // ===========================================================================
  // Attempts are rows in rate_hit (sql/security-hardening.sql). If the table isn't there the limits quietly switch
  // off rather than locking anyone out.

  function rate_key( string $value ) {

    return hash( 'sha256', strtolower( trim( $value ) ) );

  }

  // True when this bucket + key has used up its attempts within the window
  function rate_limited( string $bucket, string $key, int $max, int $window ) {

    global $database;

    try {

      return (int) $database->count( 'rate_hit', [ 'rate_bucket' => $bucket, 'rate_key' => $key, 'rate_created[>]' => time( ) - $window ] ) >= $max;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  function rate_record( string $bucket, string $key ) {

    global $database;

    try {

      $database->insert( 'rate_hit', [ 'rate_bucket' => $bucket, 'rate_key' => $key, 'rate_created' => time( ) ] );

      // Tidy old rows now and then
      if( random_int( 1, 100 ) === 1 ): $database->delete( 'rate_hit', [ 'rate_created[<]' => time( ) - 86400 ] ); endif;

    } catch( \Throwable $e ) { }

  }

  // Counts an attempt and says whether it may go ahead
  function rate_allow( string $bucket, string $key, int $max, int $window ) {

    if( rate_limited( $bucket, $key, $max, $window ) ): return false; endif;

    rate_record( $bucket, $key );

    return true;

  }

  function rate_limit_reject( ) {

    http_response_code( 429 );

    header( 'Retry-After: 900' );

  }

  // ===========================================================================
  // Wire up
  // ===========================================================================

  if( isset( $router ) && is_object( $router ) ):

    $router->before( 'POST', '/.*', function( ) {

      if( csrf_enforce( ) && !csrf_valid( ) ):

        csrf_reject( );

        exit;

      endif;

    });

  endif;

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'csrf_field', 'csrf_field', [ 'is_safe' => [ 'html' ] ] ) );
    $template->addFunction( new \Twig\TwigFunction( 'csrf_token', 'csrf_token' ) );

  endif;
