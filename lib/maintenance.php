<?php

  // Maintenance mode. A small flag file in cache/ turns it on: visitors get a "back soon" page (503), and signed-in
  // admins carry on as normal (with a banner) so they can test the site before opening it again.
  // `php bin/update.php close|open` and the button on Manage > Setup switch it. Every site has it, with no setting.

  function maintenance_file( ) {

    return dirname( __DIR__ ) . '/cache/maintenance.json';

  }

  function maintenance_active( ) {

    return is_file( maintenance_file( ) );

  }

  function maintenance_since( ) {

    $data = is_file( maintenance_file( ) ) ? json_decode( (string) @file_get_contents( maintenance_file( ) ), true ) : null;

    return is_array( $data ) ? (int) ( $data['since'] ?? 0 ) : 0;

  }

  /**
  * Turns maintenance mode on or off. Returns false if the flag file couldn't be written or removed.
  */
  function maintenance_set( bool $on ) {

    $file = maintenance_file( );

    if( $on ):

      if( !is_dir( dirname( $file ) ) ): @mkdir( dirname( $file ), 0775, true ); endif;

      return @file_put_contents( $file, json_encode( [ 'since' => time( ) ] ) ) !== false;

    endif;

    return !is_file( $file ) || @unlink( $file );

  }

  // Pages that stay reachable for everyone so an admin can sign in
  function maintenance_path_open( string $path ) {

    return (bool) preg_match( '#^/(login|logout|asset)(/|$)#', $path );

  }

  /**
  * Call once, early in public/index.php. While maintenance is on, anyone who isn't a signed-in admin gets the
  * "back soon" page. An admin gets through, and the page shows a banner (the `maintenance_on` Twig global).
  */
  function maintenance_gate( ) {

    global $template;

    if( !maintenance_active( ) ): return; endif;

    $path = (string) parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH );

    if( maintenance_path_open( $path ) ): return; endif;

    $admin = false;

    try {

      $admin = function_exists( 'user' ) && user( ) && user_role( ) !== false && (int) user_role( ) <= 2;

    } catch( \Throwable $e ) { }

    if( $admin ):

      if( isset( $template ) && is_object( $template ) ): $template->addGlobal( 'maintenance_on', true ); endif;

      return;

    endif;

    http_response_code( 503 );

    header( 'Retry-After: 600' );
    header( 'Cache-Control: no-store' );

    echo $template->render( 'maintenance.twig' );

    exit;

  }

?>
