<?php

  /**
  * The public form for sending an event in (/events/submit/). Anyone can use it, signed in or not.
  *
  * - Every event waits for approval in Manage > Events; staff events are published straight away.
  * - A guest gives a name and email (private: only used to say the event is live). A member's are taken from their account.
  * - Limits: one address can send 5 events in 24 hours ("events": { "submits_per_day": 5 } in config.json); failed attempts
  *   don't count, and staff aren't limited.
  * - A hidden box that real visitors never see: if a script fills it in, the form looks like it worked and nothing is saved.
  * - Staff are emailed when an event is waiting (notifications.admin_email), and the sender when it goes live.
  *
  * CSRF is checked for every POST by lib/security.php. The checks on what was typed are event_validate() in events.php.
  */

  require_once __DIR__ . '/events.php';

  // Events one address can send in 24 hours
  function event_submit_limit( ) {

    return max( 1, (int) reg_setting( 'events.submits_per_day', 5 ) );

  }

  function event_form_render( array $form = [ ], array $notice = [ ] ) {

    global $template;

    $account = review_account( );

    echo $template->render( 'gaynz/submit.twig', [
      'form' => $form, 'notice' => $notice, 'limits' => event_limits( ), 'options' => event_form_options( ),
      'account' => $account, 'staff' => event_is_staff( ), 'today' => date( 'Y-m-d' ),
    ] );

  }

  $router->mount( '/events', function( ) use ( $router ) {

    // The form and what it does when sent
    $router->get( '/submit', function( ) {

      $notice = $_SESSION['event_notice'] ?? [ ];

      unset( $_SESSION['event_notice'] );

      event_form_render( [ ], $notice );

    });

    $router->post( '/submit', function( ) {

      global $database;

      $account = review_account( );
      $staff = event_is_staff( );

      // A box real visitors never see: if it has something in it, a script filled in the form. Look like it worked.
      if( trim( (string) ( $_POST['event_website'] ?? '' ) ) !== '' ):

        $_SESSION['event_notice'] = [ 'type' => 'success', 'message' => 'Thanks! Your event has been sent. We\'ll check it and put it in the guide.' ];

        header( 'Location: /events/submit/' );

        return;

      endif;

      if( !$staff && rate_limited( 'event_submit', client_ip( ), event_submit_limit( ), 86400 ) ):

        event_form_render( [ 'value' => $_POST, 'error' => [ 'form' => [ 'You\'ve sent a lot of events today. Please try again tomorrow.' ] ] ] );

        return;

      endif;

      [ $errors, $clean, $values ] = event_validate( $_POST, [ 'admin' => false, 'account' => $account ] );

      if( $errors ):

        event_form_render( [ 'value' => $values, 'error' => $errors ] );

        return;

      endif;

      $now = time( );
      $status = $staff ? 'published' : 'pending';

      try {

        $database->insert( 'event', $clean + [
          'event_slug' => event_slug_make( $clean['event_title'], (int) $clean['event_start'] ), 'event_status' => $status, 'user_id' => $account['id'] ?? null,
          'event_created' => $now, 'event_updated' => $now, 'event_published' => $staff ? $now : null,
        ] );

      } catch( \Throwable $e ) {

        event_form_render( [ 'value' => $values, 'error' => [ 'form' => [ 'That couldn\'t be saved. If your text has emoji or special characters, please try without them.' ] ] ] );

        return;

      }

      if( !$staff ): rate_record( 'event_submit', client_ip( ) ); endif;

      if( $status === 'pending' && function_exists( 'notify_admin_waiting' ) ): notify_admin_waiting( 'A new event' ); endif;

      $_SESSION['event_notice'] = [ 'type' => 'success', 'message' => $staff ? 'Published. It\'s in the guide now.' : 'Thanks! Your event has been sent. We\'ll check it and put it in the guide' . ( $clean['event_contact_email'] ? ', and email you when it\'s up.' : '.' ) ];

      header( 'Location: /events/submit/' );

    });

  });

?>
