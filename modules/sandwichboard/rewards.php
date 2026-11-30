<?php

  /**
  * Part 9b: levels, badges and the monthly draw. Builds on the points ledger in points.php (part 9a).
  *
  * Loaded from the end of points.php. Levels come from total points, badges are earned once and kept,
  * and entries for the monthly draw are the points earned in that calendar month.
  */

  // ===========================================================================
  // Levels
  // ===========================================================================

  function points_levels( ) {

    return [
      [ 'key' => 'regular', 'name' => 'Regular', 'min' => 0 ],
      [ 'key' => 'local', 'name' => 'Local', 'min' => 100 ],
      [ 'key' => 'insider', 'name' => 'Insider', 'min' => 300 ],
      [ 'key' => 'legend', 'name' => 'Legend', 'min' => 800 ],
    ];

  }

  // The level for a points total, with progress towards the next one.
  function points_level_for( int $total ) {

    $levels = points_levels( );
    $current = $levels[0];
    $next = null;

    foreach( $levels as $i => $level ):

      if( $total >= $level['min'] ): $current = $level; $next = $levels[$i + 1] ?? null; endif;

    endforeach;

    $percent = 100;

    if( $next ): $percent = (int) floor( ( $total - $current['min'] ) / ( $next['min'] - $current['min'] ) * 100 ); endif;

    return [
      'key' => $current['key'],
      'name' => $current['name'],
      'min' => $current['min'],
      'next_name' => $next['name'] ?? null,
      'next_min' => $next['min'] ?? null,
      'to_next' => $next ? $next['min'] - $total : 0,
      'percent' => max( 0, min( 100, $percent ) ),
    ];

  }

  // Level names for many members at once (the place page), keyed by user id.
  function points_level_names( array $user_ids ) {

    global $database;

    $ids = array_values( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ) );

    if( !$ids ) return [];

    $names = [];

    try {

      $map = [ ];
      $marks = [ ];

      foreach( $ids as $k => $id ): $map[ ':u' . $k ] = $id; $marks[] = ':u' . $k; endforeach;

      $rows = $database->query( 'SELECT user_id, COALESCE(SUM(ledger_points), 0) AS total FROM points_ledger WHERE ledger_reversed IS NULL AND user_id IN (' . implode( ',', $marks ) . ') GROUP BY user_id', $map )->fetchAll( \PDO::FETCH_ASSOC );

      $totals = [];

      foreach( $rows as $r ): $totals[ (int) $r['user_id'] ] = (int) $r['total']; endforeach;

      foreach( $ids as $id ): $names[$id] = points_level_for( $totals[$id] ?? 0 )['name']; endforeach;

    } catch( \Throwable $e ) {

      return [];

    }

    return $names;

  }

  // ===========================================================================
  // Badges: earned once, kept
  // ===========================================================================

  function badge_definitions( ) {

    return [
      'first_review' => [ 'name' => 'First review', 'how' => 'Have your first review published.', 'stat' => 'reviews', 'need' => 1 ],
      'menu_hunter' => [ 'name' => 'Menu hunter', 'how' => 'Have 5 tips published.', 'stat' => 'tips', 'need' => 5 ],
      'neighbourhood_regular' => [ 'name' => 'Neighbourhood regular', 'how' => 'Review 3 different places in the same suburb.', 'stat' => 'suburb_places', 'need' => 3 ],
      'around_aotearoa' => [ 'name' => 'Around Aotearoa', 'how' => 'Review places in 3 different cities.', 'stat' => 'cities', 'need' => 3 ],
      'photographer' => [ 'name' => 'Photographer', 'how' => 'Have 5 of your photos published.', 'stat' => 'photos', 'need' => 5 ],
      'connector' => [ 'name' => 'Connector', 'how' => 'Invite 2 people who go on to join.', 'stat' => 'invited', 'need' => 2 ],
    ];

  }

  function badge_stats( int $user_id ) {

    global $database;

    $stats = [ 'reviews' => 0, 'tips' => 0, 'suburb_places' => 0, 'cities' => 0, 'photos' => 0, 'invited' => 0 ];

    try {

      $stats['reviews'] = (int) $database->count( 'place_review', [ 'user_id' => $user_id, 'review_status' => 'published', 'review_type' => 'review' ] );
      $stats['tips'] = (int) $database->count( 'place_review', [ 'user_id' => $user_id, 'review_status' => 'published', 'review_type' => 'tip' ] );

      $rows = $database->query( 'SELECT p.suburb_id, p.city_id, COUNT(DISTINCT r.place_id) AS places FROM place_review r JOIN place p ON p.place_id = r.place_id WHERE r.user_id = :u AND r.review_status = \'published\' AND r.review_type = \'review\' GROUP BY p.suburb_id, p.city_id', [ ':u' => $user_id ] )->fetchAll( \PDO::FETCH_ASSOC );

      $cities = [];

      foreach( $rows as $r ):

        if( !empty( $r['city_id'] ) ): $cities[ $r['city_id'] ] = true; endif;

        if( !empty( $r['suburb_id'] ) ): $stats['suburb_places'] = max( $stats['suburb_places'], (int) $r['places'] ); endif;

      endforeach;

      $stats['cities'] = count( $cities );

    } catch( \Throwable $e ) { }

    try {

      $stats['invited'] = (int) $database->count( 'invite', [ 'invite_user_id' => $user_id, 'invite_status' => 'used' ] );

    } catch( \Throwable $e ) { }

    // Member photo submissions arrive in part 8d (image_user_id); until then this stays 0
    try {

      $stats['photos'] = (int) $database->count( 'place_image', [ 'image_user_id' => $user_id, 'image_status' => 'published' ] );

    } catch( \Throwable $e ) { }

    return $stats;

  }

  // Records any badge the member has now earned. Never removes one.
  function badges_check( int $user_id ) {

    global $database;

    try {

      $have = $database->select( 'user_badge', 'badge_key', [ 'user_id' => $user_id ] ) ?: [];
      $stats = badge_stats( $user_id );

      foreach( badge_definitions( ) as $key => $def ):

        if( !in_array( $key, $have, true ) && $stats[ $def['stat'] ] >= $def['need'] ):

          $database->insert( 'user_badge', [ 'user_id' => $user_id, 'badge_key' => $key, 'badge_earned' => time( ) ] );

        endif;

      endforeach;

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  function badges_view( int $user_id ) {

    global $database;

    $earned = [];

    try {

      foreach( $database->select( 'user_badge', [ 'badge_key', 'badge_earned' ], [ 'user_id' => $user_id ] ) ?: [] as $b ): $earned[ $b['badge_key'] ] = (int) $b['badge_earned']; endforeach;

    } catch( \Throwable $e ) { }

    $stats = badge_stats( $user_id );
    $out = [];

    foreach( badge_definitions( ) as $key => $def ):

      $out[] = [
        'key' => $key,
        'name' => $def['name'],
        'how' => $def['how'],
        'earned' => isset( $earned[$key] ),
        'earned_on' => $earned[$key] ?? null,
        'have' => min( $stats[ $def['stat'] ], $def['need'] ),
        'need' => $def['need'],
      ];

    endforeach;

    return $out;

  }

  // ===========================================================================
  // The monthly draw
  // ===========================================================================

  // Everyone with points in the month, biggest first. Deleted accounts and people with no username are left out.
  function draw_entrants( string $month ) {

    global $database;

    $rows = $database->query( 'SELECT l.user_id, u.user_username AS username, u.user_email AS email, SUM(l.ledger_points) AS entries FROM points_ledger l JOIN `user` u ON u.user_id = l.user_id WHERE l.ledger_month = :m AND l.ledger_reversed IS NULL AND u.user_deleted IS NULL AND u.user_username IS NOT NULL GROUP BY l.user_id, u.user_username, u.user_email HAVING SUM(l.ledger_points) > 0 ORDER BY entries DESC, u.user_username ASC', [ ':m' => $month ] )->fetchAll( \PDO::FETCH_ASSOC );

    $out = [];

    foreach( $rows as $r ): $out[] = [ 'user_id' => (int) $r['user_id'], 'username' => $r['username'], 'email' => $r['email'], 'entries' => (int) $r['entries'] ]; endforeach;

    return $out;

  }

  // One winner, chosen at random with each point counting as one ticket. $exclude is a user id to skip (a redraw).
  function draw_pick( array $entrants, ?int $exclude = null ) {

    $pool = array_values( array_filter( $entrants, fn( $e ) => $e['user_id'] !== $exclude ) );

    if( !$pool ) return null;

    $total = array_sum( array_column( $pool, 'entries' ) );
    $ticket = random_int( 1, $total );
    $running = 0;

    foreach( $pool as $e ):

      $running += $e['entries'];

      if( $ticket <= $running ) return $e;

    endforeach;

    return end( $pool );

  }

  // The account page extras: level and progress, badges, this month's draw.
  function rewards_panel( int $user_id ) {

    global $database;

    $total = points_total( $user_id );
    $month = points_month( );
    $draw = null;
    $last = null;

    try {

      $draw = $database->get( 'draw', '*', [ 'draw_month' => $month ] );
      $last = $database->get( 'draw', [ '[>]user' => [ 'draw_winner_user_id' => 'user_id' ] ], [ 'draw.draw_month', 'user.user_username(winner)', 'user.user_deleted' ], [ 'draw.draw_winner_user_id[!]' => null, 'draw.draw_month[<]' => $month, 'ORDER' => [ 'draw.draw_month' => 'DESC' ] ] );

    } catch( \Throwable $e ) { }

    return [
      'level' => points_level_for( $total ),
      'levels' => points_levels( ),
      'badges' => badges_view( $user_id ),
      'draw' => [
        'month_label' => points_month_label( $month ),
        'ends' => date( 'j F', strtotime( date( 'Y-m-t', strtotime( $month . '-01' ) ) ) ),
        'prize' => $draw['draw_prize'] ?? '',
        'last_winner' => ( $last && empty( $last['user_deleted'] ) && $last['winner'] ) ? [ 'name' => $last['winner'], 'month' => points_month_label( $last['draw_month'] ) ] : null,
      ],
    ];

  }

  // ===========================================================================
  // Admin: draw
  // ===========================================================================

  $manage['draw'] = [
    'label' => 'Monthly draw',
    'href' => '/admin/draw/',
    'icon' => '',
    'count' => function( ) { try { return count( draw_entrants( points_month( ) ) ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'entered this month',
  ];

  $router->before( 'GET|POST', '/admin/draw.*', $place_guard );

  schema_guard( '/admin/draw.*', 'rewards', true );

  $router->mount( '/admin/draw', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [ ];
      unset( $_SESSION['flash'] );

      $current = points_month( );
      $month = points_month_valid( (string) ( $_GET['month'] ?? '' ) ) ? $_GET['month'] : $current;

      $entrants = [ ];
      $draw = null;
      $history = [ ];
      $months = [ ];
      $missing_table = false;

      try {

        $entrants = draw_entrants( $month );
        $draw = $database->get( 'draw', [ '[>]user' => [ 'draw_winner_user_id' => 'user_id' ] ], [ 'draw.draw_id', 'draw.draw_prize', 'draw.draw_winner_user_id', 'draw.draw_winner_entries', 'draw.draw_total_entries', 'draw.draw_drawn_at', 'user.user_username(winner)', 'user.user_email(winner_email)', 'user.user_deleted(winner_deleted)' ], [ 'draw.draw_month' => $month ] );
        $history = $database->select( 'draw', [ '[>]user' => [ 'draw_winner_user_id' => 'user_id' ] ], [ 'draw.draw_month', 'draw.draw_prize', 'user.user_username(winner)' ], [ 'draw.draw_winner_user_id[!]' => null, 'ORDER' => [ 'draw.draw_month' => 'DESC' ], 'LIMIT' => 24 ] ) ?: [ ];

        // This month and the previous eleven, so a missed draw can still be run
        for( $i = 0; $i < 12; $i++ ): $m = points_month( strtotime( "first day of -$i month", strtotime( $current . '-01' ) ) ); $months[] = [ 'month' => $m, 'label' => points_month_label( $m ) ]; endfor;

      } catch( \Throwable $e ) {

        $missing_table = true;

      }

      $total = array_sum( array_column( $entrants, 'entries' ) );

      foreach( $entrants as $k => $e ): $entrants[$k]['share'] = $total ? round( $e['entries'] / $total * 100, 1 ) : 0; endforeach;

      echo $template->render( 'admin/draw/homepage.twig', [
        'month' => $month,
        'month_label' => points_month_label( $month ),
        'is_current' => $month === $current,
        'months' => $months,
        'entrants' => $entrants,
        'total' => $total,
        'draw' => $draw,
        'winner_ok' => $draw && $draw['draw_winner_user_id'] && empty( $draw['winner_deleted'] ),
        'history' => $history,
        'toast' => $toast,
        'missing_table' => $missing_table,
        'csrf' => review_csrf( ),
      ] );

    });

    $router->post( '/prize', function( ) {

      global $database;

      $month = (string) ( $_POST['month'] ?? '' );
      $back = '/admin/draw/?month=' . urlencode( $month );

      if( !review_csrf_ok( ) ): points_back( $back, 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      if( !points_month_valid( $month ) ): points_back( '/admin/draw/', 'error', 'That isn\'t a month.' ); return; endif;

      $prize = trim( (string) ( $_POST['prize'] ?? '' ) );

      if( mb_strlen( $prize ) > 200 ): points_back( $back, 'error', 'Keep the prize to 200 characters or fewer.' ); return; endif;

      if( $database->has( 'draw', [ 'draw_month' => $month ] ) ):

        $database->update( 'draw', [ 'draw_prize' => $prize ], [ 'draw_month' => $month ] );

      else:

        $database->insert( 'draw', [ 'draw_month' => $month, 'draw_prize' => $prize, 'draw_created' => time( ) ] );

      endif;

      points_back( $back, 'success', 'Prize saved.' );

    });

    $router->post( '/draw', function( ) {

      global $database;

      $month = (string) ( $_POST['month'] ?? '' );
      $back = '/admin/draw/?month=' . urlencode( $month );

      if( !review_csrf_ok( ) ): points_back( $back, 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      if( !points_month_valid( $month ) ): points_back( '/admin/draw/', 'error', 'That isn\'t a month.' ); return; endif;

      $draw = $database->get( 'draw', '*', [ 'draw_month' => $month ] );
      $redraw = !empty( $_POST['redraw'] );

      if( $draw && $draw['draw_winner_user_id'] && !$redraw ): points_back( $back, 'error', 'This month has already been drawn. Use Draw again if you need a different winner.' ); return; endif;

      $entrants = draw_entrants( $month );
      $winner = draw_pick( $entrants, ( $redraw && $draw ) ? ( $draw['draw_winner_user_id'] ? (int) $draw['draw_winner_user_id'] : null ) : null );

      if( !$winner ): points_back( $back, 'error', 'Nobody to draw: there are no entries for ' . points_month_label( $month ) . '.' ); return; endif;

      $fields = [ 'draw_winner_user_id' => $winner['user_id'], 'draw_winner_entries' => $winner['entries'], 'draw_total_entries' => array_sum( array_column( $entrants, 'entries' ) ), 'draw_drawn_at' => time( ) ];

      if( $draw ): $database->update( 'draw', $fields, [ 'draw_month' => $month ] );
      else: $database->insert( 'draw', $fields + [ 'draw_month' => $month, 'draw_prize' => '', 'draw_created' => time( ) ] );
      endif;

      points_back( $back, 'success', 'Winner: ' . $winner['username'] . '.' );

    });

  });

