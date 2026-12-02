<?php

  /**
  * Manage > Events: the approval queue and a plain editor. Staff only.
  *
  * Approve, reject or cancel from the list; Edit changes anything (past dates are allowed here). The address of an
  * event never changes once it's saved, so links to it keep working. Approving an event emails the person who sent
  * it, once (see event_notify_published in events.php).
  */

  require_once __DIR__ . '/events.php';

  $manage['events'] = [
    'label' => 'Events',
    'href' => '/admin/events/',
    'icon' => '',
    'count' => function( ) { global $database; try { return (int) $database->count( 'event', [ 'event_status' => 'pending' ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'waiting',
  ];

  $router->before( 'GET|POST', '/admin/events.*', 'admin_guard' );

  schema_guard( '/admin/events.*', 'events', true );

  function event_admin_back( string $type, string $message, string $to = '/admin/events/' ) {

    flash_set( $type, $message );

    header( 'Location: ' . $to );

  }

  function event_admin_render( string $view, array $data = [ ] ) {

    global $template;

    $toast = $_SESSION['flash'] ?? [ ];
    unset( $_SESSION['flash'] );

    echo $template->render( $view, $data + [ 'toast' => $toast, 'csrf' => review_csrf( ), 'statuses' => event_statuses( ), 'limits' => event_limits( ), 'options' => event_form_options( ) ] );

  }

  $router->mount( '/admin/events', function( ) use ( $router ) {

    // The list, one status at a time
    $router->get( '/', function( ) {

      global $database;

      $statuses = event_statuses( );
      $status = isset( $statuses[$_GET['status'] ?? ''] ) ? $_GET['status'] : 'pending';
      $q = mb_substr( trim( (string) ( $_GET['q'] ?? '' ) ), 0, 80 );

      $counts = [ ];

      foreach( $statuses as $key => $label ): $counts[$key] = (int) $database->count( 'event', [ 'event_status' => $key ] ); endforeach;

      $where = [ 'event.event_status' => $status ];

      if( $q !== '' ): $where['OR #search'] = [ 'event.event_title[~]' => $q, 'event.event_venue[~]' => $q ]; endif;

      $total = (int) $database->count( 'event', $where );
      $pager = admin_pager( $total, max( 1, (int) ( $_GET['page'] ?? 1 ) ), 25, '/admin/events/', [ 'status' => $status, 'q' => $q ] );

      // Waiting ones oldest first (first come, first checked); the rest by date, newest first
      $order = $status === 'pending' ? [ 'event.event_created' => 'ASC' ] : [ 'event.event_start' => 'DESC' ];

      $events = $database->select( 'event', event_join( ), event_columns( ), $where + [ 'ORDER' => $order, 'LIMIT' => [ $pager['offset'], 25 ] ] ) ?: [ ];

      event_admin_render( 'admin/events/homepage.twig', [ 'events' => array_map( 'event_present', $events ), 'status' => $status, 'counts' => $counts, 'q' => $q, 'pager' => $pager ] );

    });

    $router->get( '/add', function( ) {

      event_admin_render( 'admin/events/edit.twig', [ 'form' => [ 'value' => [ 'event_status' => 'published' ] ], 'event' => null ] );

    });

    $router->post( '/add', function( ) {

      global $database;

      [ $errors, $clean, $values ] = event_validate( $_POST, [ 'admin' => true ] );

      $status = isset( event_statuses( )[$_POST['event_status'] ?? ''] ) ? $_POST['event_status'] : 'published';
      $values['event_status'] = $status;

      if( $errors ):

        event_admin_render( 'admin/events/edit.twig', [ 'form' => [ 'value' => $values, 'error' => $errors ], 'event' => null ] );

        return;

      endif;

      $now = time( );

      try {

        $database->insert( 'event', $clean + [
          'event_slug' => event_slug_make( $clean['event_title'], (int) $clean['event_start'] ), 'event_status' => $status, 'user_id' => null,
          'event_created' => $now, 'event_updated' => $now, 'event_published' => $status === 'published' ? $now : null,
        ] );

      } catch( \Throwable $e ) {

        event_admin_render( 'admin/events/edit.twig', [ 'form' => [ 'value' => $values, 'error' => [ 'form' => [ 'That couldn\'t be saved.' ] ] ], 'event' => null ] );

        return;

      }

      event_admin_back( 'success', 'Event added.' );

    });

    $router->get( '/(\d+)/edit', function( $id ) {

      global $database;

      $e = $database->get( 'event', event_join( ), event_columns( ), [ 'event.event_id' => (int) $id ] );

      if( !$e ): event_admin_back( 'error', 'That event wasn\'t found.' ); return; endif;

      event_admin_render( 'admin/events/edit.twig', [ 'form' => [ 'value' => event_form_values( $e ) ], 'event' => event_present( $e ) ] );

    });

    $router->post( '/(\d+)/edit', function( $id ) {

      global $database;

      $e = $database->get( 'event', event_join( ), event_columns( ), [ 'event.event_id' => (int) $id ] );

      if( !$e ): event_admin_back( 'error', 'That event wasn\'t found.' ); return; endif;

      [ $errors, $clean, $values ] = event_validate( $_POST, [ 'admin' => true, 'id' => (int) $id ] );

      $status = isset( event_statuses( )[$_POST['event_status'] ?? ''] ) ? $_POST['event_status'] : $e['event_status'];
      $values['event_status'] = $status;

      if( $errors ):

        event_admin_render( 'admin/events/edit.twig', [ 'form' => [ 'value' => $values, 'error' => $errors ], 'event' => event_present( $e ) ] );

        return;

      endif;

      $now = time( );

      $database->update( 'event', $clean + [ 'event_status' => $status, 'event_updated' => $now, 'event_published' => $status === 'published' ? ( $e['event_published'] ?: $now ) : $e['event_published'] ], [ 'event_id' => (int) $id ] );

      event_notify_published( (int) $id, $e['event_status'] );

      event_admin_back( 'success', 'Saved.', '/admin/events/?status=' . $status );

    });

    // Approve, reject or cancel
    $router->post( '/(\d+)/status', function( $id ) {

      global $database;

      $map = [ 'publish' => 'published', 'reject' => 'rejected', 'cancel' => 'cancelled', 'pending' => 'pending' ];
      $action = (string) ( $_POST['action'] ?? '' );
      $e = $database->get( 'event', [ 'event_id', 'event_status', 'event_published' ], [ 'event_id' => (int) $id ] );

      if( !$e || !isset( $map[$action] ) ): event_admin_back( 'error', 'That didn\'t work.' ); return; endif;

      $status = $map[$action];
      $now = time( );

      $database->update( 'event', [ 'event_status' => $status, 'event_updated' => $now, 'event_published' => $status === 'published' ? ( $e['event_published'] ?: $now ) : $e['event_published'] ], [ 'event_id' => (int) $id ] );

      event_notify_published( (int) $id, $e['event_status'] );

      event_admin_back( 'success', 'Event ' . strtolower( event_statuses( )[$status] ) . '.', '/admin/events/?status=' . ( $_POST['back'] ?? $e['event_status'] ) );

    });

    $router->post( '/(\d+)/delete', function( $id ) {

      global $database;

      $database->delete( 'event', [ 'event_id' => (int) $id ] );

      event_admin_back( 'success', 'Event deleted.' );

    });

  });

?>
