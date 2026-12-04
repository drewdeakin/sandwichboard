<?php

  /**
  * GayNZ.com: the events guide, a form to send an event in, and the forum. Turn it on with "gaynz" in site.modules.
  *
  * Everything shared (accounts, usernames, forum, email, database checks) comes from lib/ and modules/members.php and
  * modules/forum.php; this file only adds what is GayNZ's own. Needs sql/migrations/0004-gaynz-events.sql and, for the forum, sql/migrations/0003-all-forum.sql.
  */

  require_once dirname( __DIR__ ) . '/lib/site.php';

  site_nav_add( 'Events', '/events/' );
  site_search_set( '/events/', 'Search events...' );

  require_once __DIR__ . '/members.php';
  require_once __DIR__ . '/forum.php';
  require_once __DIR__ . '/gaynz/events.php';
  require_once __DIR__ . '/gaynz/events-submit.php';
  require_once __DIR__ . '/gaynz/events-admin.php';

  // The home page: what's on soon, how to add an event, and the latest in the forum
  $router->get( '/', function( ) {

    global $database, $template;

    $events = [ ];
    $total = 0;

    if( schema_ready( 'events' ) ):

      try {

        [ $events, $total ] = event_list( [ ], 1, 8 );

      } catch( \Throwable $e ) { }

    endif;

    $threads = [ ];

    if( schema_ready( 'forum' ) ):

      try {

        $threads = $database->select( 'forum_thread', [ '[>]forum_board' => 'board_id', '[>]user' => [ 'forum_thread.user_id' => 'user_id' ] ], [ 'forum_thread.thread_id', 'forum_thread.thread_title', 'forum_thread.thread_last_post', 'forum_thread.thread_posts', 'user.user_username' ], [ 'forum_thread.thread_status' => 'published', 'ORDER' => [ 'forum_thread.thread_last_post' => 'DESC' ], 'LIMIT' => 5 ] ) ?: [ ];

      } catch( \Throwable $e ) { }

    endif;

    echo $template->render( 'gaynz/homepage.twig', [ 'events' => $events, 'total' => $total, 'threads' => $threads, 'events_on' => schema_ready( 'events' ), 'forum_on' => schema_ready( 'forum' ), 'submit' => event_submit_enabled( ) ] );

  });

?>
