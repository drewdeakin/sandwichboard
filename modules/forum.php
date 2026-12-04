<?php

  /**
  * A basic forum: boards, threads, replies, reports, and moderation. Shared by every site: a site turns it on by
  * listing "forum" in site.modules (or by requiring this file from its own module).
  *
  * Its tables are the 'forum' feature (sql/migrations/0003-all-forum.sql); until they exist every forum page says it isn't available
  * yet. It needs the usernames feature (modules/members.php), which it loads itself.
  *
  * Members with a username can start threads and reply. A member's first few posts wait for approval; staff
  * posts never do. A post reported by enough different members is held for review. Authors can delete their own
  * posts; staff can hide, restore, delete, lock and pin.
  */

  require_once dirname( __DIR__ ) . '/lib/site.php';
  require_once dirname( __DIR__ ) . '/lib/schema.php';
  require_once dirname( __DIR__ ) . '/lib/notify.php';
  require_once __DIR__ . '/members.php';

  schema_register( 'forum', [ 'label' => 'Forum', 'sql' => 'sql/migrations/0003-all-forum.sql', 'needs' => [ 'forum_board' => [ ], 'forum_thread' => [ ], 'forum_post' => [ ], 'forum_report' => [ ] ] ] );

  notify_waiting_source( 'forum posts', 'forum_post', 'post_status', '/admin/forum/' );

  site_nav_add( 'Forum', '/forum/' );

  $sitemap['forum'] = [ 'title' => 'Forum', 'url' => '/forum/', 'priority' => 0.4, 'freq' => 'daily' ];

  // ===========================================================================
  // Settings and small helpers
  // ===========================================================================

  function forum_limits( ) {

    return [
      'title_min' => 5, 'title_max' => 120, 'body_min' => 2, 'body_max' => 5000,
      'threads_per_day' => 5, 'posts_per_day' => 30,
      'trusted_after' => max( 0, (int) reg_setting( 'forum.trusted_after', 3 ) ),   // published posts before posts go live without approval
      'report_hold' => max( 1, (int) reg_setting( 'forum.report_hold', 3 ) ),       // different members reporting a post holds it
      'per_page' => 20,
    ];

  }

  function forum_is_staff( ) {

    return user( ) && user_role( ) <= 2;

  }

  function forum_csrf( ) {

    return review_csrf( );

  }

  function forum_notice( string $type, string $message ) {

    $_SESSION['forum_notice'] = [ 'type' => $type, 'message' => $message ];

  }

  function forum_take_notice( ) {

    $n = $_SESSION['forum_notice'] ?? null;

    unset( $_SESSION['forum_notice'] );

    return $n;

  }

  function forum_redirect( string $path ) {

    header( 'Location: ' . $path );

  }

  function forum_not_found( ) {

    header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

    global $template;

    echo $template->render( 'forum/missing.twig' );

  }

  function forum_slug( string $name, ?int $except_id = null ) {

    global $database;

    $base = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $name ) ?: $name ) ), '-' );
    $base = substr( $base !== '' ? $base : 'board', 0, 50 );

    // "thread" is taken by the thread pages
    if( $base === 'thread' ): $base = 'thread-board'; endif;

    $slug = $base;
    $i = 2;

    while( $database->has( 'forum_board', [ 'board_slug' => $slug ] + ( $except_id ? [ 'board_id[!]' => $except_id ] : [ ] ) ) ):

      $slug = $base . '-' . $i++;

    endwhile;

    return $slug;

  }

  // The member for posting: signed in, has a username. Returns [ account, null ] or [ null, reason ].
  function forum_poster( ) {

    $account = review_account( );

    if( !$account ): return [ null, 'Log in to join in.' ]; endif;

    if( !$account['username'] ): return [ null, 'Choose a username on your account page first: it\'s the name shown on your posts.' ]; endif;

    return [ $account, null ];

  }

  function forum_validate( string $title, string $body, bool $needs_title ) {

    $limits = forum_limits( );
    $errors = [ ];

    if( $needs_title ):

      if( mb_strlen( $title ) < $limits['title_min'] ): $errors['thread_title'][] = 'Give the thread a title of at least ' . $limits['title_min'] . ' characters.';
      elseif( mb_strlen( $title ) > $limits['title_max'] ): $errors['thread_title'][] = 'Keep the title to ' . $limits['title_max'] . ' characters or fewer.';
      endif;

    endif;

    if( mb_strlen( $body ) < $limits['body_min'] ): $errors['post_body'][] = 'Write something first.';
    elseif( mb_strlen( $body ) > $limits['body_max'] ): $errors['post_body'][] = 'Keep it to ' . $limits['body_max'] . ' characters or fewer.';
    endif;

    return $errors;

  }

  // Does a member's next post go live straight away?
  function forum_auto_publish( int $user_id ) {

    global $database;

    if( forum_is_staff( ) ) return true;

    return (int) $database->count( 'forum_post', [ 'user_id' => $user_id, 'post_status' => 'published' ] ) >= forum_limits( )['trusted_after'];

  }

  // Posts and threads the member has made in the last day (for the daily limits)
  function forum_posted_today( int $user_id, bool $threads ) {

    global $database;

    $where = [ 'user_id' => $user_id, 'post_created[>]' => time( ) - 86400 ];

    if( $threads ): $where['post_first'] = 1; endif;

    return (int) $database->count( 'forum_post', $where );

  }

  // Brings a thread's counts and visibility in line with its posts
  function forum_thread_refresh( int $thread_id ) {

    global $database;

    $thread = $database->get( 'forum_thread', '*', [ 'thread_id' => $thread_id ] );

    if( !$thread ) return;

    $first = $database->get( 'forum_post', [ 'post_status', 'post_created' ], [ 'thread_id' => $thread_id, 'post_first' => 1 ] );

    $posts = (int) $database->count( 'forum_post', [ 'thread_id' => $thread_id, 'post_status' => 'published' ] );
    $last = (int) ( $database->max( 'forum_post', 'post_created', [ 'thread_id' => $thread_id, 'post_status' => 'published' ] ) ?: ( $first['post_created'] ?? $thread['thread_created'] ) );

    // Only a published or held opening post can keep a thread visible; a deleted one hides it
    $status = $first ? ( $first['post_status'] === 'deleted' ? 'hidden' : $first['post_status'] ) : 'hidden';

    $database->update( 'forum_thread', [ 'thread_posts' => $posts, 'thread_last_post' => $last, 'thread_status' => $status ], [ 'thread_id' => $thread_id ] );

  }

  // Changes one post's status and keeps its thread right. Returns false if there's no such post.
  function forum_post_set_status( int $post_id, string $status ) {

    global $database;

    $post = $database->get( 'forum_post', [ 'post_id', 'thread_id', 'post_status' ], [ 'post_id' => $post_id ] );

    if( !$post ) return false;

    $database->update( 'forum_post', [ 'post_status' => $status ], [ 'post_id' => $post_id ] );

    forum_thread_refresh( (int) $post['thread_id'] );

    if( $status === 'published' && function_exists( 'notify_forum_published' ) ): notify_forum_published( (int) $post_id, $post['post_status'] ); endif;

    return true;

  }

  // Level names for the authors on a page of posts (part 9b), when installed
  function forum_attach_levels( array $rows ) {

    $levels = function_exists( 'points_level_names' ) ? points_level_names( array_column( $rows, 'user_id' ) ) : [ ];

    foreach( $rows as $k => $r ): $rows[$k]['author_level'] = $levels[ (int) $r['user_id'] ] ?? null; endforeach;

    return $rows;

  }

  function forum_author( array $row ) {

    return ( empty( $row['user_deleted'] ) && !empty( $row['user_username'] ) ) ? $row['user_username'] : 'Former member';

  }

  // ===========================================================================
  // Public pages
  // ===========================================================================

  schema_guard( '/forum.*', 'forum', false );

  $router->mount( '/forum', function( ) use ( $router ) {

    // Boards
    $router->get( '/', function( ) {

      global $database, $template;

      $boards = [ ];
      $missing = false;

      try {

        foreach( $database->select( 'forum_board', '*', [ 'ORDER' => [ 'board_order' => 'ASC', 'board_name' => 'ASC' ] ] ) ?: [ ] as $b ):

          $b['threads'] = (int) $database->count( 'forum_thread', [ 'board_id' => $b['board_id'], 'thread_status' => 'published' ] );
          $b['last'] = $database->max( 'forum_thread', 'thread_last_post', [ 'board_id' => $b['board_id'], 'thread_status' => 'published' ] );
          $boards[] = $b;

        endforeach;

      } catch( \Throwable $e ) {

        $missing = true;

      }

      echo $template->render( 'forum/index.twig', [ 'boards' => $boards, 'missing' => $missing, 'notice' => forum_take_notice( ) ] );

    });

    // A thread (before the board route so "thread" isn't read as a board)
    $router->get( '/thread/(\d+)', function( $id ) {

      global $database, $template;

      $thread = $database->get( 'forum_thread', [ '[>]forum_board' => 'board_id' ], '*', [ 'forum_thread.thread_id' => $id ] );

      $staff = forum_is_staff( );
      $account = review_account( );

      if( !$thread || ( $thread['thread_status'] !== 'published' && !$staff && !( $account && (int) $account['id'] === (int) $thread['user_id'] ) ) ):

        forum_not_found( );

        return;

      endif;

      $limits = forum_limits( );
      $page = max( 1, (int) ( $_GET['page'] ?? 1 ) );

      $visible = $staff ? [ 'published', 'pending', 'hidden' ] : [ 'published' ];

      $where = [ 'forum_post.thread_id' => $id, 'forum_post.post_status' => $visible ];
      $total = (int) $database->count( 'forum_post', $where );
      $pager = admin_pager( $total, $page, $limits['per_page'], '/forum/thread/' . $id . '/', [ ] );

      $posts = $database->select( 'forum_post', [ '[>]user' => 'user_id' ], [ 'forum_post.post_id', 'forum_post.user_id', 'forum_post.post_first', 'forum_post.post_body', 'forum_post.post_status', 'forum_post.post_created', 'user.user_username', 'user.user_deleted' ], $where + [ 'ORDER' => [ 'forum_post.post_first' => 'DESC', 'forum_post.post_created' => 'ASC', 'forum_post.post_id' => 'ASC' ], 'LIMIT' => [ $pager['offset'], $limits['per_page'] ] ] ) ?: [ ];

      $posts = forum_attach_levels( $posts );

      foreach( $posts as $k => $p ):

        $posts[$k]['author'] = forum_author( $p );
        $posts[$k]['mine'] = $account && (int) $account['id'] === (int) $p['user_id'];

      endforeach;

      $reported = [ ];

      if( $account ):

        $reported = $database->select( 'forum_report', 'post_id', [ 'user_id' => $account['id'], 'post_id' => array_column( $posts, 'post_id' ) ?: [ 0 ] ] ) ?: [ ];

      endif;

      [ $poster, $why ] = forum_poster( );

      echo $template->render( 'forum/thread.twig', [
        'thread' => $thread,
        'posts' => $posts,
        'pager' => $pager,
        'reported' => $reported,
        'can_reply' => $poster && !$thread['thread_locked'] && $thread['board_status'] === 'open' && $thread['thread_status'] === 'published',
        'why' => $poster ? null : $why,
        'staff' => $staff,
        'limits' => $limits,
        'csrf' => forum_csrf( ),
        'notice' => forum_take_notice( ),
        'form' => $_SESSION['forum_form'] ?? [ ],
      ] );

      unset( $_SESSION['forum_form'] );

    });

    // Reply
    $router->post( '/thread/(\d+)/reply', function( $id ) {

      global $database;

      $back = '/forum/thread/' . $id . '/';

      if( !review_csrf_ok( ) ): forum_notice( 'error', 'Your session expired, so that wasn\'t posted. Please try again.' ); forum_redirect( $back ); return; endif;

      $thread = $database->get( 'forum_thread', [ '[>]forum_board' => 'board_id' ], '*', [ 'forum_thread.thread_id' => $id, 'forum_thread.thread_status' => 'published' ] );

      if( !$thread ): forum_not_found( ); return; endif;

      [ $account, $why ] = forum_poster( );

      if( !$account ): forum_notice( 'error', $why ); forum_redirect( $back ); return; endif;

      if( $thread['thread_locked'] || $thread['board_status'] !== 'open' ): forum_notice( 'error', 'This thread is closed to replies.' ); forum_redirect( $back ); return; endif;

      $limits = forum_limits( );
      $body = trim( (string) ( $_POST['post_body'] ?? '' ) );
      $errors = forum_validate( '', $body, false );

      if( !$errors && forum_posted_today( $account['id'], false ) >= $limits['posts_per_day'] ):

        $errors['post_body'][] = 'That\'s a lot of posts today. Please come back tomorrow.';

      endif;

      if( $errors ):

        $_SESSION['forum_form'] = [ 'post_body' => $body, 'error' => $errors ];

        forum_redirect( $back . '#reply' );

        return;

      endif;

      $live = forum_auto_publish( $account['id'] );

      $database->insert( 'forum_post', [ 'thread_id' => (int) $id, 'user_id' => $account['id'], 'post_first' => 0, 'post_body' => $body, 'post_status' => $live ? 'published' : 'pending', 'post_created' => time( ) ] );

      $post_id = (int) $database->id( );

      forum_thread_refresh( (int) $id );

      if( !$live && function_exists( 'notify_admin_waiting' ) ): notify_admin_waiting( 'A new forum reply' ); endif;

      forum_notice( 'success', $live ? 'Posted.' : 'Thanks! Your reply will appear once a moderator has approved it. After a few approved posts, yours go live straight away.' );

      forum_redirect( $live ? $back . '?' . http_build_query( [ 'page' => (int) ceil( (int) $database->count( 'forum_post', [ 'thread_id' => $id, 'post_status' => 'published' ] ) / $limits['per_page'] ) ] ) . '#post-' . $post_id : $back );

    });

    // Report a post
    $router->post( '/post/(\d+)/report', function( $post_id ) {

      global $database;

      $post = $database->get( 'forum_post', [ 'post_id', 'thread_id', 'user_id', 'post_status' ], [ 'post_id' => $post_id ] );
      $back = $post ? '/forum/thread/' . $post['thread_id'] . '/' : '/forum/';

      if( !review_csrf_ok( ) ): forum_notice( 'error', 'Your session expired. Please try again.' ); forum_redirect( $back ); return; endif;

      $account = review_account( );

      if( !$account ): forum_notice( 'error', 'Log in to report a post.' ); forum_redirect( $back ); return; endif;

      if( !$post || $post['post_status'] !== 'published' || (int) $post['user_id'] === (int) $account['id'] ): forum_redirect( $back ); return; endif;

      if( !$database->has( 'forum_report', [ 'post_id' => $post_id, 'user_id' => $account['id'] ] ) ):

        $database->insert( 'forum_report', [ 'post_id' => (int) $post_id, 'user_id' => $account['id'], 'report_reason' => mb_substr( trim( (string) ( $_POST['reason'] ?? '' ) ), 0, 200 ), 'report_status' => 'open', 'report_created' => time( ) ] );

        // Enough different members: hold it until a moderator looks
        if( (int) $database->count( 'forum_report', [ 'post_id' => $post_id, 'report_status' => 'open' ] ) >= forum_limits( )['report_hold'] ):

          forum_post_set_status( (int) $post_id, 'pending' );

          if( function_exists( 'notify_admin_waiting' ) ): notify_admin_waiting( 'A reported forum post' ); endif;

        endif;

      endif;

      forum_notice( 'success', 'Thanks, a moderator will take a look.' );

      forum_redirect( $back );

    });

    // Delete your own post
    $router->post( '/post/(\d+)/delete', function( $post_id ) {

      global $database;

      $post = $database->get( 'forum_post', [ 'post_id', 'thread_id', 'user_id' ], [ 'post_id' => $post_id ] );
      $back = $post ? '/forum/thread/' . $post['thread_id'] . '/' : '/forum/';

      if( !review_csrf_ok( ) ): forum_notice( 'error', 'Your session expired, so nothing was deleted.' ); forum_redirect( $back ); return; endif;

      $account = review_account( );

      if( !$post || !$account || (int) $post['user_id'] !== (int) $account['id'] ): forum_not_found( ); return; endif;

      forum_post_set_status( (int) $post_id, 'deleted' );

      forum_notice( 'success', 'Deleted.' );

      forum_redirect( $database->has( 'forum_thread', [ 'thread_id' => $post['thread_id'], 'thread_status' => 'published' ] ) ? $back : '/forum/' );

    });

    // A board's threads
    $router->get( '/([a-z0-9-]+)', function( $slug ) {

      global $database, $template;

      $board = $database->get( 'forum_board', '*', [ 'board_slug' => $slug ] );

      if( !$board ): forum_not_found( ); return; endif;

      $limits = forum_limits( );
      $page = max( 1, (int) ( $_GET['page'] ?? 1 ) );
      $where = [ 'forum_thread.board_id' => $board['board_id'], 'forum_thread.thread_status' => 'published' ];
      $pager = admin_pager( (int) $database->count( 'forum_thread', [ 'board_id' => $board['board_id'], 'thread_status' => 'published' ] ), $page, $limits['per_page'], '/forum/' . $slug . '/', [ ] );

      $threads = $database->select( 'forum_thread', [ '[>]user' => 'user_id' ], [ 'forum_thread.thread_id', 'forum_thread.thread_title', 'forum_thread.thread_locked', 'forum_thread.thread_pinned', 'forum_thread.thread_posts', 'forum_thread.thread_last_post', 'forum_thread.thread_created', 'user.user_username', 'user.user_deleted' ], $where + [ 'ORDER' => [ 'forum_thread.thread_pinned' => 'DESC', 'forum_thread.thread_last_post' => 'DESC', 'forum_thread.thread_id' => 'DESC' ], 'LIMIT' => [ $pager['offset'], $limits['per_page'] ] ] ) ?: [ ];

      foreach( $threads as $k => $t ): $threads[$k]['author'] = forum_author( $t ); $threads[$k]['replies'] = max( 0, (int) $t['thread_posts'] - 1 ); endforeach;

      [ $poster, $why ] = forum_poster( );

      echo $template->render( 'forum/board.twig', [ 'board' => $board, 'threads' => $threads, 'pager' => $pager, 'can_post' => $poster && $board['board_status'] === 'open', 'why' => $poster ? null : $why, 'notice' => forum_take_notice( ) ] );

    });

    // Start a thread
    $router->get( '/([a-z0-9-]+)/new', function( $slug ) {

      global $database, $template;

      $board = $database->get( 'forum_board', '*', [ 'board_slug' => $slug, 'board_status' => 'open' ] );

      if( !$board ): forum_not_found( ); return; endif;

      [ $poster, $why ] = forum_poster( );

      if( !$poster ): forum_notice( 'error', $why ); forum_redirect( '/forum/' . $slug . '/' ); return; endif;

      echo $template->render( 'forum/new.twig', [ 'board' => $board, 'limits' => forum_limits( ), 'csrf' => forum_csrf( ), 'form' => $_SESSION['forum_form'] ?? [ ], 'live' => forum_auto_publish( $poster['id'] ) ] );

      unset( $_SESSION['forum_form'] );

    });

    $router->post( '/([a-z0-9-]+)/new', function( $slug ) {

      global $database;

      $board = $database->get( 'forum_board', '*', [ 'board_slug' => $slug, 'board_status' => 'open' ] );

      if( !$board ): forum_not_found( ); return; endif;

      $back = '/forum/' . $slug . '/new/';

      if( !review_csrf_ok( ) ): forum_notice( 'error', 'Your session expired, so that wasn\'t posted. Please try again.' ); forum_redirect( $back ); return; endif;

      [ $account, $why ] = forum_poster( );

      if( !$account ): forum_notice( 'error', $why ); forum_redirect( '/forum/' . $slug . '/' ); return; endif;

      $limits = forum_limits( );
      $title = trim( preg_replace( '/\s+/', ' ', (string) ( $_POST['thread_title'] ?? '' ) ) );
      $body = trim( (string) ( $_POST['post_body'] ?? '' ) );
      $errors = forum_validate( $title, $body, true );

      if( !$errors && forum_posted_today( $account['id'], true ) >= $limits['threads_per_day'] ):

        $errors['thread_title'][] = 'You\'ve started the most threads we allow in a day. Please come back tomorrow.';

      endif;

      if( !$errors && forum_posted_today( $account['id'], false ) >= $limits['posts_per_day'] ):

        $errors['post_body'][] = 'That\'s a lot of posts today. Please come back tomorrow.';

      endif;

      if( $errors ):

        $_SESSION['forum_form'] = [ 'thread_title' => $title, 'post_body' => $body, 'error' => $errors ];

        forum_redirect( $back );

        return;

      endif;

      $live = forum_auto_publish( $account['id'] );
      $now = time( );
      $thread_id = 0;

      $done = false;

      $database->action( function( $db ) use ( $board, $account, $title, $body, $live, $now, &$thread_id, &$done ) {

        $db->insert( 'forum_thread', [ 'board_id' => (int) $board['board_id'], 'user_id' => $account['id'], 'thread_title' => $title, 'thread_status' => $live ? 'published' : 'pending', 'thread_posts' => $live ? 1 : 0, 'thread_last_post' => $now, 'thread_created' => $now ] );

        $thread_id = (int) $db->id( );

        $db->insert( 'forum_post', [ 'thread_id' => $thread_id, 'user_id' => $account['id'], 'post_first' => 1, 'post_body' => $body, 'post_status' => $live ? 'published' : 'pending', 'post_created' => $now ] );

        $done = true;

      });

      if( !$done || !$thread_id ): forum_notice( 'error', 'That couldn\'t be saved. Please try again.' ); forum_redirect( $back ); return; endif;

      if( !$live && function_exists( 'notify_admin_waiting' ) ): notify_admin_waiting( 'A new forum thread' ); endif;

      if( $live ):

        forum_notice( 'success', 'Your thread is up.' );
        forum_redirect( '/forum/thread/' . $thread_id . '/' );

      else:

        forum_notice( 'success', 'Thanks! Your thread will appear once a moderator has approved it. After a few approved posts, yours go live straight away.' );
        forum_redirect( '/forum/' . $slug . '/' );

      endif;

    });

  });

  // ===========================================================================
  // Admin
  // ===========================================================================

  $manage['forum'] = [
    'label' => 'Forum',
    'href' => '/admin/forum/',
    'icon' => '',
    'count' => function( ) { global $database; try { return (int) $database->count( 'forum_post', [ 'post_status' => 'pending' ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'waiting',
  ];

  $router->before( 'GET|POST', '/admin/forum.*', 'admin_guard' );

  schema_guard( '/admin/forum.*', 'forum', true );

  function forum_admin_back( string $type, string $message, string $default = '/admin/forum/' ) {

    flash_set( $type, $message );

    $to = (string) ( $_POST['return'] ?? '' );

    header( 'Location: ' . ( preg_match( '#^/(admin/forum|forum/thread/\d+)/(\?[A-Za-z0-9=&%_.-]*)?$#', $to ) ? $to : $default ) );

  }

  $router->mount( '/admin/forum', function( ) use ( $router ) {

    // Moderation queue, reported posts, boards
    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [ ];
      unset( $_SESSION['flash'] );

      $missing = false;
      $queue = [ ];
      $reported = [ ];
      $boards = [ ];

      $columns = [ 'forum_post.post_id', 'forum_post.thread_id', 'forum_post.post_first', 'forum_post.post_body', 'forum_post.post_status', 'forum_post.post_created', 'forum_thread.thread_title', 'user.user_username' ];
      $join = [ '[>]forum_thread' => 'thread_id', '[>]user' => [ 'forum_post.user_id' => 'user_id' ] ];

      try {

        $queue = $database->select( 'forum_post', $join, $columns, [ 'forum_post.post_status' => 'pending', 'ORDER' => [ 'forum_post.post_created' => 'ASC' ], 'LIMIT' => 50 ] ) ?: [ ];

        $ids = $database->select( 'forum_report', 'post_id', [ 'report_status' => 'open', 'GROUP' => 'post_id' ] ) ?: [ ];

        if( $ids ):

          $reported = $database->select( 'forum_post', $join, $columns, [ 'forum_post.post_id' => $ids, 'forum_post.post_status' => 'published', 'ORDER' => [ 'forum_post.post_created' => 'DESC' ], 'LIMIT' => 50 ] ) ?: [ ];

          foreach( $reported as $k => $r ):

            $reported[$k]['reports'] = $database->select( 'forum_report', [ '[>]user' => 'user_id' ], [ 'forum_report.report_reason', 'user.user_username' ], [ 'forum_report.post_id' => $r['post_id'], 'forum_report.report_status' => 'open' ] ) ?: [ ];

          endforeach;

        endif;

        foreach( $database->select( 'forum_board', '*', [ 'ORDER' => [ 'board_order' => 'ASC', 'board_name' => 'ASC' ] ] ) ?: [ ] as $b ):

          $b['threads'] = (int) $database->count( 'forum_thread', [ 'board_id' => $b['board_id'] ] );
          $boards[] = $b;

        endforeach;

      } catch( \Throwable $e ) {

        $missing = true;

      }

      echo $template->render( 'admin/forum/homepage.twig', [ 'queue' => $queue, 'reported' => $reported, 'boards' => $boards, 'toast' => $toast, 'missing_table' => $missing, 'csrf' => review_csrf( ) ] );

    });

    // Moderate one post: publish, hide, delete (kept, marked deleted), or dismiss reports
    $router->post( '/post/(\d+)/status', function( $post_id ) {

      global $database;

      if( !review_csrf_ok( ) ): forum_admin_back( 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $action = (string) ( $_POST['action'] ?? '' );
      $map = [ 'publish' => 'published', 'hide' => 'hidden', 'delete' => 'deleted' ];

      if( $action === 'dismiss' ):

        $database->update( 'forum_report', [ 'report_status' => 'closed' ], [ 'post_id' => $post_id, 'report_status' => 'open' ] );

        forum_admin_back( 'success', 'Reports dismissed.' );

        return;

      endif;

      if( !isset( $map[$action] ) || !forum_post_set_status( (int) $post_id, $map[$action] ) ): forum_admin_back( 'error', 'That didn\'t work.' ); return; endif;

      // Dealt with either way
      $database->update( 'forum_report', [ 'report_status' => 'closed' ], [ 'post_id' => $post_id, 'report_status' => 'open' ] );

      forum_admin_back( 'success', 'Done.' );

    });

    // Lock or pin a thread
    $router->post( '/thread/(\d+)/flag', function( $thread_id ) {

      global $database;

      $thread = $database->get( 'forum_thread', [ 'thread_id', 'thread_locked', 'thread_pinned' ], [ 'thread_id' => $thread_id ] );

      if( !review_csrf_ok( ) || !$thread ):

        header( 'Location: /forum/thread/' . (int) $thread_id . '/' );

        return;

      endif;

      $flag = (string) ( $_POST['flag'] ?? '' );

      if( $flag === 'lock' || $flag === 'pin' ):

        $column = $flag === 'lock' ? 'thread_locked' : 'thread_pinned';

        $database->update( 'forum_thread', [ $column => $thread[$column] ? 0 : 1 ], [ 'thread_id' => $thread_id ] );

        forum_notice( 'success', $flag === 'lock' ? ( $thread['thread_locked'] ? 'Thread unlocked.' : 'Thread locked.' ) : ( $thread['thread_pinned'] ? 'Thread unpinned.' : 'Thread pinned.' ) );

      endif;

      header( 'Location: /forum/thread/' . (int) $thread_id . '/' );

    });

    // Boards
    $router->post( '/boards/save', function( ) {

      global $database;

      if( !review_csrf_ok( ) ): forum_admin_back( 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $id = (int) ( $_POST['board_id'] ?? 0 );
      $name = trim( (string) ( $_POST['board_name'] ?? '' ) );
      $description = trim( (string) ( $_POST['board_description'] ?? '' ) );
      $order = (int) ( $_POST['board_order'] ?? 0 );
      $status = ( $_POST['board_status'] ?? 'open' ) === 'archived' ? 'archived' : 'open';

      if( $name === '' || mb_strlen( $name ) > 80 || mb_strlen( $description ) > 200 ): forum_admin_back( 'error', 'A board needs a name (up to 80 characters); the description can be up to 200.' ); return; endif;

      if( $id ):

        if( !$database->has( 'forum_board', [ 'board_id' => $id ] ) ): forum_admin_back( 'error', 'No such board.' ); return; endif;

        // The address (slug) stays the same so links keep working
        $database->update( 'forum_board', [ 'board_name' => $name, 'board_description' => $description, 'board_order' => $order, 'board_status' => $status ], [ 'board_id' => $id ] );

      else:

        $database->insert( 'forum_board', [ 'board_slug' => forum_slug( $name ), 'board_name' => $name, 'board_description' => $description, 'board_order' => $order, 'board_status' => $status ] );

      endif;

      forum_admin_back( 'success', 'Board saved.' );

    });

  });

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'forum_staff', function( ) { return forum_is_staff( ); } ) );

  endif;

  // Called after a post's status may have changed; emails the author only when it has just become published
  function notify_forum_published( int $post_id, ?string $old_status ) {

    global $database;

    try {

      $post = $database->get( 'forum_post', [ 'post_id', 'user_id', 'thread_id', 'post_first', 'post_status' ], [ 'post_id' => $post_id ] );

      if( !$post || $post['post_status'] !== 'published' || $old_status === 'published' ) return false;

      $thread = $database->get( 'forum_thread', [ 'thread_title' ], [ 'thread_id' => $post['thread_id'] ] );

      return notify_member( (int) $post['user_id'], 'Your ' . ( $post['post_first'] ? 'thread' : 'reply' ) . ' is live', 'Your ' . ( $post['post_first'] ? 'thread' : 'reply in' ) . ' "' . ( $thread['thread_title'] ?? 'the forum' ) . '" has been approved and is now on the forum.', '/forum/thread/' . (int) $post['thread_id'] . '/#post-' . $post_id );

    } catch( \Throwable $e ) {

      return false;

    }

  }

?>