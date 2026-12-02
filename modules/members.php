<?php

  /**
  * Usernames: the public name shown with what a member posts. Shared by every site; the forum needs it, and a site
  * with reviews or comments would too.
  *
  * A username is chosen on registration or on /account/username (a section of the normal account page), and can be
  * changed once every few weeks. Turning this on adds the 'usernames' feature, which is what makes the shared account
  * and registration templates show the username fields.
  */

  require_once dirname( __DIR__ ) . '/lib/site.php';

  site_feature( 'usernames' );

  // ===========================================================================
  // Rules and checks
  // ===========================================================================

  function username_rules( ) {

    // The site's own name can't be taken as a username, on any site
    $reserved = [ 'admin', 'administrator', 'moderator', 'mod', 'staff', 'support', 'help', 'sandwichboard', 'gaynz', 'system', 'root', 'null', 'anonymous', 'guest', 'official', 'team', 'former member' ];

    $reserved[] = strtolower( preg_replace( '/[^A-Za-z0-9 ]/', '', site_display_name( ) ) );

    return [ 'min' => 3, 'max' => 20, 'change_days' => 30, 'reserved' => $reserved ];

  }

  /**
  * Checks a username. $user_id is the account asking for it (their own current name is fine).
  * Returns [ $error_or_null, $clean_username ].
  */

  function username_validate( string $name, int $user_id ) {

    global $database;

    $rules = username_rules( );
    $name = trim( $name );

    if( !preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $name ) ):

      return [ 'Use letters, numbers, underscores and hyphens, starting with a letter or number.', $name ];

    endif;

    if( strlen( $name ) < $rules['min'] || strlen( $name ) > $rules['max'] ):

      return [ 'Usernames are ' . $rules['min'] . ' to ' . $rules['max'] . ' characters.', $name ];

    endif;

    if( in_array( strtolower( $name ), $rules['reserved'], true ) ):

      return [ 'That username isn\'t available.', $name ];

    endif;

    try {

      // Case-insensitive whatever the column collation is
      $taken = $database->query( 'SELECT 1 FROM <user> WHERE LOWER(<user_username>) = :name AND <user_id> != :id LIMIT 1', [ ':name' => strtolower( $name ), ':id' => $user_id ] )->fetchColumn( );

    } catch( \Throwable $e ) {

      return [ 'Usernames aren\'t available yet.', $name ];

    }

    if( $taken ): return [ 'That username is taken.', $name ]; endif;

    return [ null, $name ];

  }

  // Seconds until this account may change its username again (0 = now). A first username is always free.

  function username_wait( array $account ) {

    $changed = (int) ( $account['username_changed'] ?? 0 );

    if( empty( $account['username'] ) || !$changed ) return 0;

    return max( 0, $changed + username_rules( )['change_days'] * 86400 - time( ) );

  }

  // The username form is a section on the normal account page (user/account.twig), like email and password

  function username_render( array $account, array $form = [], array $toast = [] ) {

    global $database, $template;

    $row = $database->get( 'user', [ 'user_email(email)' ], [ 'user_id' => $account['id'] ] );

    echo $template->render( 'user/account.twig', [
      'account' => [ 'email' => $row['email'] ?? '' ],
      'form' => $form,
      'toast' => $toast ? $toast + [ 'section' => 'username' ] : [],
    ] );

  }

  // Extra columns the core delete-account route should clear (index.php calls this when it exists),
  // so a deleted member's username becomes free again.

  function account_delete_fields( ) {

    return [ 'user_username' => null ];

  }


  // Template functions -------------------------------------------------------------

  site_twig( 'current_username', function( ) { $account = review_account( ); return $account['username'] ?? null; } );
  site_twig( 'username_wait_days', function( ) { $account = review_account( ); return $account ? (int) ceil( username_wait( $account ) / 86400 ) : 0; } );
  site_twig( 'username_rules', function( ) { return username_rules( ); } );

  // Routes -------------------------------------------------------------------------

  // Account: username -----------------------------------------------------------

  $router->get( '/account/username', function( ) {

    header( 'Location: /account/#username' );

  });

  $router->post( '/account/username', function( ) {

    global $database;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    $name = trim( (string) ( $_POST['user_username'] ?? '' ) );

    if( !review_csrf_ok( ) ):

      username_render( $account, [ 'value' => $_POST ], [ 'type' => 'error', 'message' => 'Your session expired. Please try again.' ] );

      return;

    endif;

    if( $account['username'] !== null && $account['username'] === $name ):

      username_render( $account, [ 'value' => [ 'user_username' => $name ] ], [ 'type' => 'success', 'message' => 'Your username is unchanged.' ] );

      return;

    endif;

    // Only the capital letters differ: allowed without using up the wait
    $recase_only = $account['username'] !== null && strcasecmp( $account['username'], $name ) === 0;

    if( !$recase_only && username_wait( $account ) > 0 ):

      username_render( $account, [ 'value' => $_POST ], [ 'type' => 'error', 'message' => 'You can change your username again in ' . (int) ceil( username_wait( $account ) / 86400 ) . ' day(s).' ] );

      return;

    endif;

    [ $error, $clean ] = username_validate( $name, $account['id'] );

    if( $error ):

      username_render( $account, [ 'value' => $_POST, 'error' => [ 'user_username' => [ $error ] ] ] );

      return;

    endif;

    try {

      $update = [ 'user_username' => $clean ];

      if( !$recase_only ): $update['user_username_changed'] = time( ); endif;

      $database->update( 'user', $update, [ 'user_id' => $account['id'] ] );

    } catch( \Throwable $e ) {

      // Two people racing for the same name end up here (unique key)
      username_render( $account, [ 'value' => $_POST, 'error' => [ 'user_username' => [ 'That username is taken.' ] ] ] );

      return;

    }

    if( !$recase_only && function_exists( 'account_log' ) ): account_log( (int) $account['id'], 'username_updated' ); endif;

    $account['username'] = $clean;

    if( !$recase_only ): $account['username_changed'] = time( ); endif;

    username_render( $account, [ 'value' => [ 'user_username' => $clean ] ], [ 'type' => 'success', 'message' => 'Your username is now ' . $clean . '.' ] );

  });

?>
