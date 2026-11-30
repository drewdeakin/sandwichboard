<?php

  // Every form on this site carries a CSRF token (csrf_field() in the templates), so the core can insist on it
  if( function_exists( 'csrf_enforce' ) ): csrf_enforce( true ); endif;

  $sitemap['sandwichboard'] = [
    'title' => 'Explore',
    'children' => [
      [ 'title' => 'Auckland', 'url' => '/auckland', 'priority' => 0.8, 'freq' => 'weekly' ],
      [ 'title' => 'Forum', 'url' => '/forum/', 'priority' => 0.4, 'freq' => 'daily' ],
    ],
  ];

  // ===========================================================================
  // Admin: places
  // ===========================================================================

  // Dashboard tile ------------------------------------------------------------

  $manage['places'] = [
    'label' => 'Places',
    'href' => '/admin/places/',
    'icon' => '', // TODO: pick an svg
    'count' => function( ) { global $database; return $database->count( 'place', [ 'place_listing' => 'published' ] ); },
    'stat' => 'published',
  ];

  $manage['reviews'] = [
    'label' => 'Reviews',
    'href' => '/admin/reviews/',
    'icon' => '', // TODO: pick an svg
    'count' => function( ) { global $database; try { return $database->count( 'place_review', [ 'review_status' => 'pending' ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'pending',
  ];

  // Access: one guard for every places admin/API route -------------------------

  $place_guard = function( ) use ( $router ) {

    if( !( user( ) && user_role( ) <= 2 ) ):

      $router->trigger404( );

      exit;

    endif;

  };

  $router->before( 'GET|POST', '/admin/places.*', $place_guard );
  $router->before( 'GET|POST', '/api/admin/places.*', $place_guard );
  $router->before( 'GET|POST', '/admin/reviews.*', $place_guard );

  // Helpers --------------------------------------------------------------------

  function place_options( ) {

    return [
      'listing' => [
        'draft' => 'Draft',
        'pending' => 'Pending review',
        'published' => 'Published',
        'hidden' => 'Hidden',
      ],
      'trading' => [
        'operational' => 'Operational',
        'temporarily_closed' => 'Temporarily closed',
        'moved' => 'Moved',
        'permanently_closed' => 'Permanently closed',
        'coming_soon' => 'Coming soon',
        'unknown' => 'Unknown',
      ],
    ];

  }

  function place_lookups( ) {

    global $database;

    return [
      'cities' => $database->select( 'city', [ 'city_id', 'city_name', 'city_slug' ], [ 'ORDER' => [ 'city_name' => 'ASC' ] ] ) ?: [],
      'suburbs' => $database->select( 'suburb', [ 'suburb_id', 'city_id', 'suburb_name', 'suburb_slug' ], [ 'ORDER' => [ 'suburb_name' => 'ASC' ] ] ) ?: [],
      // Assumes building has a building_name column. If the query fails the field simply doesn't show.
      'buildings' => $database->select( 'building', [ 'building_id', 'building_name' ], [ 'ORDER' => [ 'building_name' => 'ASC' ] ] ) ?: [],
      'options' => place_options( ),
      'hour_types' => place_hour_types( ),
      'link_types' => place_link_types( ),
      'prices' => place_price_options( ),
      'cuisines' => cuisine_options( ),
      'cuisine_max' => place_max_cuisines( ),
    ];

  }

  function place_public_path( array $place, array $cities, array $suburbs ) {

    $city_slug = null;
    $suburb_slug = null;

    foreach( $cities as $city ):

      if( $city['city_id'] == $place['city_id'] ): $city_slug = $city['city_slug']; endif;

    endforeach;

    foreach( $suburbs as $suburb ):

      if( $place['suburb_id'] && $suburb['suburb_id'] == $place['suburb_id'] ): $suburb_slug = $suburb['suburb_slug']; endif;

    endforeach;

    if( !$city_slug ) return null;

    return '/' . implode( '/', array_filter( [ $city_slug, $suburb_slug, $place['place_slug'] ] ) );

  }

  // Trading details, hours and links ------------------------------------------

  // Which extra fields each trading status uses. Anything not listed is cleared on save,
  // so switching a place back to Operational doesn't leave stale dates behind.
  function place_trading_fields( ) {

    return [
      'coming_soon' => [ 'place_opens_on' ],
      'temporarily_closed' => [ 'place_closed_on', 'place_reopens_on' ],
      'permanently_closed' => [ 'place_closed_on' ],
      'moved' => [ 'place_closed_on', 'place_moved_to' ],
    ];

  }

  function place_hour_types( ) {

    return [
      'open' => 'Opening hours',
      'kitchen' => 'Kitchen hours',
      'happy_hour' => 'Happy hour',
      'delivery' => 'Delivery hours',
    ];

  }

  function place_days( ) {

    return [
      'monday' => 'Monday',
      'tuesday' => 'Tuesday',
      'wednesday' => 'Wednesday',
      'thursday' => 'Thursday',
      'friday' => 'Friday',
      'saturday' => 'Saturday',
      'sunday' => 'Sunday',
    ];

  }

  function place_link_types( ) {

    return [
      'website' => 'Website',
      'menu' => 'Menu',
      'online_ordering' => 'Order online',
      'delivery' => 'Delivery',
      'booking' => 'Book a table',
      'social' => 'Social media',
    ];

  }

  function place_price_options( ) {

    return [ 1 => '$', 2 => '$$', 3 => '$$$', 4 => '$$$$' ];

  }

  // Hours: stored as JSON, one spatie/opening-hours array per type -----------------

  // "HH:MM-HH:MM" -> the same string, or null if it isn't a usable range.
  // Sets $overflow when the range closes after midnight.
  function place_hours_range( $range, bool &$overflow ) {

    if( !is_string( $range ) || !preg_match( '/^(\d{2}):(\d{2})-(\d{2}):(\d{2})$/', $range, $m ) ) return null;

    $h1 = (int) $m[1];
    $m1 = (int) $m[2];
    $h2 = (int) $m[3];
    $m2 = (int) $m[4];

    // 24:00 is allowed as a closing time only
    if( $h1 > 23 || $m1 > 59 || $m2 > 59 || $h2 > 24 || ( $h2 === 24 && $m2 !== 0 ) ) return null;

    $start = $h1 * 60 + $m1;
    $end = $h2 * 60 + $m2;

    if( $start === $end ) return null;

    if( $end < $start ) $overflow = true;

    return $range;

  }

  function place_hours_ranges( $ranges, bool &$overflow ) {

    if( !is_array( $ranges ) ) return null;

    $out = [];

    foreach( $ranges as $range ):

      $ok = place_hours_range( $range, $overflow );

      if( $ok === null ) return null;

      $out[] = $ok;

    endforeach;

    sort( $out, SORT_STRING );

    return $out;

  }

  // YYYY-MM-DD (one-off) or MM-DD (every year)
  function place_hours_exception_key( $key ) {

    $key = (string) $key;

    if( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $key ) ):

      [ $y, $m, $d ] = array_map( 'intval', explode( '-', $key ) );

      return checkdate( $m, $d, $y );

    endif;

    if( preg_match( '/^\d{2}-\d{2}$/', $key ) ):

      [ $m, $d ] = array_map( 'intval', explode( '-', $key ) );

      // Non-leap year on purpose: spatie rejects a yearly 29 Feb
      return checkdate( $m, $d, 2001 );

    endif;

    return false;

  }

  /**
  * Validates the hours JSON posted by the form's editor.
  * Returns [ $error, $clean ]: $error is a message or null, $clean is the array to store
  * (or null when no hours are set). Anything spatie/opening-hours rejects, such as
  * overlapping ranges, comes back as the error.
  */
  function place_hours_normalise( $json ) {

    $json = trim( (string) $json );

    if( $json === '' || $json === 'null' ) return [ null, null ];

    $data = json_decode( $json, true );

    if( !is_array( $data ) ) return [ 'The hours couldn\'t be read. Reload the page and try again.', null ];

    $clean = [];

    foreach( place_hour_types( ) as $type => $type_label ):

      if( !isset( $data[$type] ) || !is_array( $data[$type] ) ) continue;

      $set = [];
      $overflow = false;

      foreach( place_days( ) as $day => $day_label ):

        $ranges = place_hours_ranges( $data[$type][$day] ?? [], $overflow );

        if( $ranges === null ) return [ $type_label . ': check the times for ' . $day_label . '. Each range needs an opening and a closing time, and they can\'t be the same.', null ];

        $set[$day] = $ranges;

      endforeach;

      $exceptions = [];

      foreach( (array) ( $data[$type]['exceptions'] ?? [] ) as $key => $ranges ):

        if( !place_hours_exception_key( $key ) ) return [ $type_label . ': an exception has an invalid date.', null ];

        $ranges = place_hours_ranges( $ranges, $overflow );

        if( $ranges === null ) return [ $type_label . ': check the times for the exception on ' . $key . '.', null ];

        $exceptions[(string) $key] = $ranges;

      endforeach;

      if( $exceptions ):

        ksort( $exceptions );

        $set['exceptions'] = $exceptions;

      endif;

      if( $overflow ): $set['overflow'] = true; endif;

      if( !class_exists( '\Spatie\OpeningHours\OpeningHours' ) ):

        return [ 'Hours can\'t be saved until spatie/opening-hours is installed (composer require spatie/opening-hours).', null ];

      endif;

      try {

        \Spatie\OpeningHours\OpeningHours::create( $set );

      } catch( \Throwable $e ) {

        return [ $type_label . ': ' . $e->getMessage( ), null ];

      }

      $clean[$type] = $set;

    endforeach;

    return [ null, $clean ?: null ];

  }

  // "17:30" -> "5:30pm", "12:00" -> "noon", "00:00" and "24:00" -> "midnight"
  function place_time_label( string $time ) {

    [ $h, $m ] = array_map( 'intval', explode( ':', $time ) );

    if( $h === 24 || ( $h === 0 && $m === 0 ) ) return 'midnight';

    if( $h === 12 && $m === 0 ) return 'noon';

    return ( $h % 12 ?: 12 ) . ( $m ? ':' . str_pad( (string) $m, 2, '0', STR_PAD_LEFT ) : '' ) . ( $h >= 12 ? 'pm' : 'am' );

  }

  function place_hours_range_label( string $range ) {

    if( $range === '00:00-24:00' ) return '24 hours';

    [ $from, $to ] = explode( '-', $range );

    return place_time_label( $from ) . ' to ' . place_time_label( $to );

  }

  // Groups consecutive days with identical hours: "Mon to Fri: 11:30am to 10pm"
  function place_hours_groups( array $set ) {

    $short = [ 'monday' => 'Mon', 'tuesday' => 'Tue', 'wednesday' => 'Wed', 'thursday' => 'Thu', 'friday' => 'Fri', 'saturday' => 'Sat', 'sunday' => 'Sun' ];

    $rows = [];

    foreach( $short as $day => $abbr ):

      $ranges = is_array( $set[$day] ?? null ) ? $set[$day] : [];

      $text = $ranges ? implode( ', ', array_map( 'place_hours_range_label', $ranges ) ) : 'Closed';

      $last = count( $rows ) - 1;

      if( $last >= 0 && $rows[$last]['text'] === $text ):

        $rows[$last]['to'] = $abbr;

      else:

        $rows[] = [ 'from' => $abbr, 'to' => $abbr, 'text' => $text ];

      endif;

    endforeach;

    foreach( $rows as &$row ):

      $row['days'] = $row['from'] === $row['to'] ? $row['from'] : $row['from'] . ' to ' . $row['to'];

    endforeach;

    unset( $row );

    return $rows;

  }

  // "10pm" / "tomorrow 2am" / "Fri 5:30pm"
  function place_when_label( \DateTimeInterface $when, \DateTimeImmutable $now, bool $closing ) {

    $local = ( new \DateTimeImmutable( '@' . $when->getTimestamp( ) ) )->setTimezone( $now->getTimezone( ) );

    $time = place_time_label( $local->format( 'H:i' ) );

    $days = (int) $now->setTime( 0, 0 )->diff( $local->setTime( 0, 0 ) )->format( '%r%a' );

    if( $days === 0 ) return $closing ? $time : 'today ' . $time;

    if( $days === 1 ) return ( $closing && $time === 'midnight' ) ? 'midnight' : 'tomorrow ' . $time;

    return $local->format( 'D' ) . ' ' . $time;

  }

  /**
  * Display data for the public place page.
  * $live = false skips the open-now check (used when trading status is unknown).
  * Returns a list of [ type, label, groups, open_now, status ] or null when there are no hours.
  */
  function place_hours_view( $json, bool $live = true ) {

    $data = json_decode( (string) $json, true );

    if( !is_array( $data ) ) return null;

    $tz = new \DateTimeZone( 'Pacific/Auckland' );
    $now = new \DateTimeImmutable( 'now', $tz );
    $package = class_exists( '\Spatie\OpeningHours\OpeningHours' );

    $out = [];

    foreach( place_hour_types( ) as $type => $label ):

      if( empty( $data[$type] ) || !is_array( $data[$type] ) ) continue;

      $entry = [ 'type' => $type, 'label' => $label, 'groups' => place_hours_groups( $data[$type] ), 'open_now' => null, 'status' => null ];

      if( $live && $package && $type === 'open' ):

        try {

          $hours = \Spatie\OpeningHours\OpeningHours::create( $data[$type], $tz );

          $entry['open_now'] = $hours->isOpenAt( $now );

          $entry['status'] = $entry['open_now']
            ? '<span>Open</span>, closes ' . place_when_label( $hours->nextClose( $now ), $now, true )
            : '<span>Closed</span>, opens ' . place_when_label( $hours->nextOpen( $now ), $now, false );

        } catch( \Throwable $e ) {

          // Open 24/7, or nothing to find: show the table without a status line
          $entry['status'] = null;

        }

      endif;

      $out[] = $entry;

    endforeach;

    return $out ?: null;

  }

  // Links: stored as JSON, a list in display order --------------------------------

  function place_link_platform( string $url ) {

    $host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
    $host = preg_replace( '/^www\./', '', $host );

    $known = [
      'facebook.com' => 'Facebook',
      'fb.com' => 'Facebook',
      'instagram.com' => 'Instagram',
      'tiktok.com' => 'TikTok',
      'x.com' => 'X',
      'twitter.com' => 'X',
      'threads.net' => 'Threads',
      'youtube.com' => 'YouTube',
      'youtu.be' => 'YouTube',
      'linkedin.com' => 'LinkedIn',
      'ubereats.com' => 'Uber Eats',
      'doordash.com' => 'DoorDash',
      'menulog.co.nz' => 'Menulog',
      'opentable.com' => 'OpenTable',
      'resdiary.com' => 'ResDiary',
      'sevenrooms.com' => 'SevenRooms',
      'nowbookit.com' => 'NowBookIt',
      'dineplan.com' => 'Dineplan',
    ];

    foreach( $known as $domain => $name ):

      if( $host === $domain || substr( $host, -( strlen( $domain ) + 1 ) ) === '.' . $domain ) return $name;

    endforeach;

    return $host;

  }

  /**
  * Validates the links JSON posted by the form's editor.
  * Returns [ $errors, $clean ]: $errors is a list of messages, $clean the list to store (or null).
  */
  function place_links_normalise( $json ) {

    $json = trim( (string) $json );

    if( $json === '' || $json === 'null' ) return [ [], null ];

    $data = json_decode( $json, true );

    if( !is_array( $data ) ) return [ [ 'The links couldn\'t be read. Reload the page and try again.' ], null ];

    $types = place_link_types( );
    $errors = [];
    $clean = [];
    $n = 0;

    foreach( $data as $link ):

      $n++;

      if( !is_array( $link ) ) continue;

      $type = (string) ( $link['type'] ?? '' );
      $url = trim( (string) ( $link['url'] ?? '' ) );
      $label = trim( (string) ( $link['label'] ?? '' ) );

      // Blank rows are ignored
      if( $url === '' && $label === '' ) continue;

      if( !isset( $types[$type] ) ):

        $errors[] = 'Link ' . $n . ': choose a type.';

        continue;

      endif;

      if( $url !== '' && !preg_match( '#^https?://#i', $url ) ): $url = 'https://' . $url; endif;

      if( strlen( $url ) > 500 || !filter_var( $url, FILTER_VALIDATE_URL ) || !preg_match( '#^https?://[^/?\#]+\.[^/?\#]+#i', $url ) ):

        $errors[] = 'Link ' . $n . ': enter a valid web address.';

        continue;

      endif;

      if( mb_strlen( $label ) > 100 ):

        $errors[] = 'Link ' . $n . ': the label is too long (100 characters at most).';

        continue;

      endif;

      $entry = [ 'type' => $type, 'url' => $url ];

      if( $label !== '' ): $entry['label'] = $label; endif;

      $clean[] = $entry;

    endforeach;

    if( count( $clean ) > 20 ): $errors[] = 'Add up to 20 links.'; endif;

    return [ $errors, $errors ? null : ( $clean ?: null ) ];

  }

  // Display data for the public page: links grouped by type, in type order.
  // $full = false drops ordering, delivery and booking links (the place isn't trading).
  function place_links_view( $json, bool $full = true ) {

    $data = json_decode( (string) $json, true );

    if( !is_array( $data ) ) return [];

    $types = place_link_types( );
    $skip = $full ? [] : [ 'online_ordering', 'delivery', 'booking' ];
    $groups = [];

    foreach( $data as $link ):

      $type = is_array( $link ) ? (string) ( $link['type'] ?? '' ) : '';

      if( !isset( $types[$type] ) || in_array( $type, $skip, true ) || empty( $link['url'] ) ) continue;

      $platform = place_link_platform( $link['url'] );

      $groups[$type][] = [ 'url' => $link['url'], 'platform' => $platform, 'label' => ( $link['label'] ?? '' ) ?: $platform ];

    endforeach;

    $out = [];

    foreach( $types as $type => $label ):

      if( isset( $groups[$type] ) ): $out[$type] = [ 'label' => $label, 'links' => $groups[$type] ]; endif;

    endforeach;

    return $out;

  }

  // "Name, Suburb, City" labels for the "moved to" picker. Duplicates get the id appended.
  // $rows need: id, place_name, suburb_name, city_name
  function place_option_labels( array $rows ) {

    $labels = [];

    foreach( $rows as $row ):

      $labels[] = $row['place_name'] . ( !empty( $row['suburb_name'] ) ? ', ' . $row['suburb_name'] : '' ) . ', ' . $row['city_name'];

    endforeach;

    $counts = array_count_values( $labels );

    $out = [];

    foreach( array_values( $rows ) as $i => $row ):

      $out[] = [ 'id' => (int) $row['id'], 'label' => $counts[$labels[$i]] > 1 ? $labels[$i] . ' (#' . $row['id'] . ')' : $labels[$i] ];

    endforeach;

    return $out;

  }

  // Cuisines ---------------------------------------------------------------------
  // Cuisines are rows in the shared `category` table with category_type = 'cuisine' (managed
  // by the existing category admin). A place has up to five, linked through place_cuisine,
  // and one of them is the "main" cuisine shown on cards.

  function place_max_cuisines( ) {

    return 5;

  }

  function cuisine_options( ) {

    global $database;

    try {

      $rows = $database->select( 'category', [ 'category_id', 'category_name', 'category_slug' ], [ 'category_type' => 'cuisine', 'ORDER' => [ 'category_name' => 'ASC' ] ] ) ?: [];

    } catch( \Throwable $e ) {

      return [];

    }

    return array_map( function( $row ) {

      return [ 'id' => (int) $row['category_id'], 'name' => $row['category_name'], 'slug' => $row['category_slug'] ];

    }, $rows );

  }

  // One place's cuisines, main first: [ { id, name, slug, primary } ]
  function place_cuisines_for( int $place_id ) {

    global $database;

    try {

      $rows = $database->select( 'place_cuisine', [ '[>]category' => 'category_id' ], [ 'category.category_id', 'category.category_name', 'category.category_slug', 'place_cuisine.place_cuisine_primary' ], [
        'place_cuisine.place_id' => $place_id,
        'category.category_type' => 'cuisine',
        'ORDER' => [ 'place_cuisine.place_cuisine_primary' => 'DESC', 'category.category_name' => 'ASC' ],
      ] ) ?: [];

    } catch( \Throwable $e ) {

      return [];

    }

    return array_map( function( $row ) {

      return [ 'id' => (int) $row['category_id'], 'name' => $row['category_name'], 'slug' => $row['category_slug'], 'primary' => (bool) $row['place_cuisine_primary'] ];

    }, $rows );

  }

  // "Japanese, Ramen" strings (main first) for a page of places: [ place_id => string ]
  function place_cuisine_names( array $place_ids ) {

    global $database;

    if( !$place_ids ) return [];

    try {

      $rows = $database->select( 'place_cuisine', [ '[>]category' => 'category_id' ], [ 'place_cuisine.place_id', 'category.category_name' ], [
        'place_cuisine.place_id' => array_values( $place_ids ),
        'ORDER' => [ 'place_cuisine.place_cuisine_primary' => 'DESC', 'category.category_name' => 'ASC' ],
      ] ) ?: [];

    } catch( \Throwable $e ) {

      return [];

    }

    $names = [];

    foreach( $rows as $row ): $names[ (int) $row['place_id'] ][] = $row['category_name']; endforeach;

    return array_map( function( $list ) { return implode( ', ', $list ); }, $names );

  }

  // place_validate() returns the cuisines inside $clean; take them out before saving the place row
  function place_cuisines_take( array &$clean ) {

    $ids = $clean['cuisine_ids'] ?? [];
    $primary = $clean['cuisine_primary'] ?? null;

    unset( $clean['cuisine_ids'], $clean['cuisine_primary'] );

    return [ $ids, $primary ];

  }

  // Replaces a place's cuisines. Returns false if it couldn't be saved.
  function place_cuisines_save( int $place_id, array $ids, ?int $primary ) {

    global $database;

    // Nothing chosen and nothing defined (or the SQL hasn't been run yet): nothing to do
    if( !$ids && !cuisine_options( ) ) return true;

    $rows = [];

    foreach( $ids as $id ):

      $rows[] = [ 'place_id' => $place_id, 'category_id' => $id, 'place_cuisine_primary' => $id === $primary ? 1 : 0 ];

    endforeach;

    try {

      $database->delete( 'place_cuisine', [ 'place_id' => $place_id ] );

      if( $rows && !$database->insert( 'place_cuisine', $rows ) ) return false;

    } catch( \Throwable $e ) {

      return false;

    }

    return true;

  }

  // Gallery ----------------------------------------------------------------------
  // Photos live in public/uploads/places/{place_id}/ (thumbnails in thumb/). Every upload is
  // re-encoded with GD, which shrinks it and strips metadata such as the GPS position phones add.

  function place_image_kinds( ) {

    return [ 'exterior' => 'Exterior', 'interior' => 'Interior', 'food' => 'Food', 'drink' => 'Drink', 'menu' => 'Menu', 'other' => 'Other' ];

  }

  function place_image_statuses( ) {

    return [ 'published' => 'Published', 'hidden' => 'Hidden', 'pending' => 'Pending review' ];

  }

  function place_image_limits( ) {

    return [ 'max_images' => 30, 'max_mb' => 12, 'max_side' => 1600, 'thumb_side' => 480, 'max_pixels' => 25000000 ];

  }

  function place_upload_dir( int $place_id ) {

    return dirname( __DIR__, 1 ) . '/public/uploads/places/' . $place_id . '/';

  }

  function place_upload_url( int $place_id ) {

    return '/uploads/places/' . $place_id . '/';

  }

  function place_image_view( array $row ) {

    return [
      'id' => (int) $row['image_id'],
      'place_id' => (int) $row['place_id'],
      'url' => $row['image_path'],
      'thumb' => $row['image_thumb'] ?: $row['image_path'],
      'name' => (string) $row['image_name'],
      'size' => (int) $row['image_size'],
      'width' => (int) $row['image_width'],
      'height' => (int) $row['image_height'],
      'kind' => $row['image_kind'],
      'alt' => (string) $row['image_alt'],
      'caption' => (string) $row['image_caption'],
      'credit' => (string) $row['image_credit'],
      'cover' => (bool) $row['image_cover'],
      'status' => $row['image_status'],
    ];

  }

  // A place's photos in order. For the public page ($published_only) the cover comes first.
  function place_images_for( int $place_id, bool $published_only = false ) {

    global $database;

    try {

      $rows = $database->select( 'place_image', '*', [ 'place_id' => $place_id, 'ORDER' => [ 'image_sort' => 'ASC', 'image_id' => 'ASC' ] ] ) ?: [];

    } catch( \Throwable $e ) {

      return [];

    }

    // A member's photo is credited by their current username, so a changed or deleted account is reflected
    // (an admin's photo keeps whatever credit was typed in)
    $uids = array_values( array_unique( array_filter( array_map( 'intval', array_column( $rows, 'image_user_id' ) ) ) ) );

    if( $uids ):

      $names = [ ];

      try {

        foreach( $database->select( 'user', [ 'user_id', 'user_username', 'user_deleted' ], [ 'user_id' => $uids ] ) ?: [ ] as $u ):

          $names[ (int) $u['user_id'] ] = ( empty( $u['user_deleted'] ) && !empty( $u['user_username'] ) ) ? $u['user_username'] : 'Former member';

        endforeach;

      } catch( \Throwable $e ) { }

      foreach( $rows as $k => $r ):

        if( !empty( $r['image_user_id'] ) ): $rows[$k]['image_credit'] = $names[ (int) $r['image_user_id'] ] ?? 'Former member'; endif;

      endforeach;

    endif;

    $images = array_map( 'place_image_view', $rows );

    if( !$published_only ) return $images;

    $images = array_values( array_filter( $images, function( $image ) { return $image['status'] === 'published'; } ) );

    // The flagged cover goes first; with none flagged the first published photo is the cover
    usort( $images, function( $a, $b ) { return (int) $b['cover'] <=> (int) $a['cover']; } );

    return $images;

  }

  function place_image_scaled( $image, int $max ) {

    $width = imagesx( $image );
    $height = imagesy( $image );

    if( max( $width, $height ) <= $max ) return $image;

    $ratio = $max / max( $width, $height );

    $scaled = imagescale( $image, max( 1, (int) round( $width * $ratio ) ), max( 1, (int) round( $height * $ratio ) ), IMG_BICUBIC );

    return $scaled ?: $image;

  }

  function place_image_write( $image, string $mime, string $path ) {

    if( $mime === 'image/png' ):

      imagealphablending( $image, false );
      imagesavealpha( $image, true );

      return imagepng( $image, $path, 7 );

    endif;

    if( $mime === 'image/webp' ) return imagewebp( $image, $path, 82 );

    return imagejpeg( $image, $path, 85 );

  }

  // Re-encodes an upload, shrinks it and writes a thumbnail. Returns [ width, height ] or an error message.
  function place_image_process( string $tmp, string $mime, string $dest, string $thumb_dest ) {

    $limits = place_image_limits( );

    if( !function_exists( 'imagecreatefromstring' ) ) return 'Image processing (GD) isn\'t available on this server.';

    $info = @getimagesize( $tmp );

    if( !$info || empty( $info[0] ) || empty( $info[1] ) ) return 'That file isn\'t a readable image.';

    if( $info[0] * $info[1] > $limits['max_pixels'] ) return 'That image is too large (over 25 megapixels). Please shrink it first.';

    $image = @imagecreatefromstring( (string) file_get_contents( $tmp ) );

    if( !$image ) return 'That file isn\'t a readable image.';

    if( !imageistruecolor( $image ) ): imagepalettetotruecolor( $image ); endif;

    // Phones store the rotation in the metadata rather than in the pixels
    if( $mime === 'image/jpeg' && function_exists( 'exif_read_data' ) ):

      $exif = @exif_read_data( $tmp );

      $angle = [ 3 => 180, 6 => -90, 8 => 90 ][ (int) ( $exif['Orientation'] ?? 0 ) ] ?? 0;

      if( $angle ):

        $rotated = imagerotate( $image, $angle, 0 );

        if( $rotated ): $image = $rotated; endif;

      endif;

    endif;

    $main = place_image_scaled( $image, $limits['max_side'] );
    $thumb = place_image_scaled( $main, $limits['thumb_side'] );

    if( !place_image_write( $main, $mime, $dest ) || !place_image_write( $thumb, $mime, $thumb_dest ) ):

      @unlink( $dest );
      @unlink( $thumb_dest );

      return 'Could not save the uploaded file.';

    endif;

    return [ imagesx( $main ), imagesy( $main ) ];

  }

  // Deletes one photo's files (never trusts the stored path beyond its file name)
  function place_image_unlink( int $place_id, array $row ) {

    $dir = place_upload_dir( $place_id );

    foreach( [ $dir . basename( (string) $row['image_path'] ), $dir . 'thumb/' . basename( (string) ( $row['image_thumb'] ?? '' ) ) ] as $file ):

      if( is_file( $file ) ): @unlink( $file ); endif;

    endforeach;

  }

  // Removes everything on disk for a place that has been deleted
  function place_images_cleanup( int $place_id ) {

    if( $place_id < 1 ) return;

    $dir = place_upload_dir( $place_id );

    foreach( [ $dir . 'thumb/', $dir ] as $folder ):

      foreach( (array) glob( $folder . '*' ) as $file ):

        if( is_file( $file ) ): @unlink( $file ); endif;

      endforeach;

      if( is_dir( $folder ) ): @rmdir( $folder ); endif;

    endforeach;

  }

  // Menus ------------------------------------------------------------------------
  // A place has any number of menus; a menu has sections; a section has items. The editor
  // sends the whole menu as JSON and menu_save() brings the database in line with it, keeping
  // the ids of rows that still exist.

  function menu_statuses( ) {

    return [ 'draft' => 'Draft', 'pending' => 'Pending review', 'published' => 'Published', 'hidden' => 'Hidden' ];

  }

  function menu_limits( ) {

    return [ 'max_sections' => 40, 'max_items' => 400 ];

  }

  // The shared list of dish types (Chicken Burger, Salad...) an item can be tagged with
  function menu_dish_types( ) {

    global $database;

    try {

      $rows = $database->select( 'dish_type', [ 'dish_id', 'dish_name' ], [ 'ORDER' => [ 'dish_name' => 'ASC' ] ] ) ?: [];

    } catch( \Throwable $e ) {

      return [];

    }

    return array_map( function( $row ) { return [ 'id' => (int) $row['dish_id'], 'name' => $row['dish_name'] ]; }, $rows );

  }

  // One place's menus with counts, for the Menus panel on the place form
  function place_menus_for_admin( int $place_id ) {

    global $database;

    try {

      $menus = $database->select( 'menu', '*', [ 'place_id' => $place_id, 'ORDER' => [ 'menu_name' => 'ASC' ] ] ) ?: [];

      if( !$menus ) return [];

      $sections = $database->select( 'menu_section', [ 'section_id', 'menu_id' ], [ 'menu_id' => array_column( $menus, 'menu_id' ) ] ) ?: [];

      $items = $sections ? ( $database->select( 'menu_item', [ 'item_id', 'section_id' ], [ 'section_id' => array_column( $sections, 'section_id' ) ] ) ?: [] ) : [];

    } catch( \Throwable $e ) {

      return [];

    }

    $menu_of_section = [];
    $section_count = [];
    $item_count = [];

    foreach( $sections as $section ):

      $menu_of_section[ (int) $section['section_id'] ] = (int) $section['menu_id'];
      $section_count[ (int) $section['menu_id'] ] = ( $section_count[ (int) $section['menu_id'] ] ?? 0 ) + 1;

    endforeach;

    foreach( $items as $item ):

      $menu_id = $menu_of_section[ (int) $item['section_id'] ] ?? 0;
      $item_count[$menu_id] = ( $item_count[$menu_id] ?? 0 ) + 1;

    endforeach;

    return array_map( function( $menu ) use ( $section_count, $item_count ) {

      return [
        'id' => (int) $menu['menu_id'],
        'name' => $menu['menu_name'],
        'status' => $menu['menu_status'],
        'sections' => $section_count[ (int) $menu['menu_id'] ] ?? 0,
        'items' => $item_count[ (int) $menu['menu_id'] ] ?? 0,
        'updated' => (int) $menu['menu_updated'],
      ];

    }, $menus );

  }

  // What the editor starts with: [ { id, name, description, items: [ { id, name, description, price, dish_id, vegetarian, vegan, gluten_free } ] } ]
  function menu_editor_data( int $menu_id ) {

    global $database;

    $sections = $database->select( 'menu_section', '*', [ 'menu_id' => $menu_id, 'ORDER' => [ 'section_sort' => 'ASC', 'section_id' => 'ASC' ] ] ) ?: [];

    $items = $sections ? ( $database->select( 'menu_item', '*', [ 'section_id' => array_column( $sections, 'section_id' ), 'ORDER' => [ 'item_sort' => 'ASC', 'item_id' => 'ASC' ] ] ) ?: [] ) : [];

    $by_section = [];

    foreach( $items as $item ):

      $by_section[ (int) $item['section_id'] ][] = [
        'id' => (int) $item['item_id'],
        'name' => (string) $item['item_name'],
        'description' => (string) $item['item_description'],
        'price' => $item['item_price'] === null ? '' : number_format( (float) $item['item_price'], 2, '.', '' ),
        'dish_id' => $item['dish_id'] === null ? '' : (int) $item['dish_id'],
        'vegetarian' => (bool) $item['item_vegetarian'],
        'vegan' => (bool) $item['item_vegan'],
        'gluten_free' => (bool) $item['item_gluten_free'],
      ];

    endforeach;

    return array_map( function( $section ) use ( $by_section ) {

      return [
        'id' => (int) $section['section_id'],
        'name' => (string) $section['section_name'],
        'description' => (string) $section['section_description'],
        'items' => $by_section[ (int) $section['section_id'] ] ?? [],
      ];

    }, $sections );

  }

  // Checks the posted menu. Returns [ $errors, $clean ] where $clean is { name, status, sections: [ { id, name, description, items: [...] } ] }.
  // Completely empty sections and item rows are dropped rather than complained about.
  function menu_validate( array $post ) {

    global $database;

    $limits = menu_limits( );
    $errors = [];

    $name = trim( (string) ( $post['menu_name'] ?? '' ) );
    $status = (string) ( $post['menu_status'] ?? '' );

    if( $name === '' ): $errors['menu_name'][] = 'Name is required.';
    elseif( mb_strlen( $name ) > 255 ): $errors['menu_name'][] = 'Name must be 255 characters or fewer.';
    endif;

    if( !isset( menu_statuses( )[$status] ) ): $errors['menu_status'][] = 'Choose a status.'; endif;

    $raw = json_decode( (string) ( $post['menu_data'] ?? '[]' ), true );
    $problems = [];

    if( !is_array( $raw ) ):

      $raw = [];
      $problems[] = 'The menu couldn\'t be read. Please reload the page and try again.';

    endif;

    $flag = function( $value ) { return $value === true || $value === 1 || $value === '1'; };
    $id_of = function( $value ) { return ( is_scalar( $value ) && ctype_digit( (string) $value ) && (int) $value > 0 ) ? (int) $value : null; };

    $sections = [];
    $dish_ids = [];
    $item_total = 0;

    foreach( array_values( $raw ) as $s_index => $section ):

      if( !is_array( $section ) ) continue;

      $s_name = trim( (string) ( $section['name'] ?? '' ) );
      $s_desc = trim( (string) ( $section['description'] ?? '' ) );
      $items = [];

      foreach( array_values( (array) ( $section['items'] ?? [] ) ) as $i_index => $item ):

        if( !is_array( $item ) ) continue;

        $i_name = trim( (string) ( $item['name'] ?? '' ) );
        $i_desc = trim( (string) ( $item['description'] ?? '' ) );
        $price_raw = trim( (string) ( $item['price'] ?? '' ) );

        if( $i_name === '' && $i_desc === '' && $price_raw === '' ) continue;

        $label = 'Section ' . ( $s_index + 1 ) . ', item ' . ( $i_index + 1 );

        if( $i_name === '' ): $problems[] = $label . ': name is required.';
        elseif( mb_strlen( $i_name ) > 255 ): $problems[] = $label . ': name must be 255 characters or fewer.';
        endif;

        if( mb_strlen( $i_desc ) > 255 ): $problems[] = $label . ': description must be 255 characters or fewer.'; endif;

        $price = null;

        if( $price_raw !== '' ):

          $digits = preg_replace( '/^\$\s*/', '', $price_raw );

          if( preg_match( '/^\d{1,4}(\.\d{1,2})?$/', $digits ) ): $price = number_format( (float) $digits, 2, '.', '' );
          else: $problems[] = $label . ': price must be a number such as 14.50.';
          endif;

        endif;

        $dish_id = null;
        $dish_raw = $item['dish_id'] ?? '';

        if( $dish_raw !== '' && $dish_raw !== null ):

          $dish_id = $id_of( $dish_raw );

          if( $dish_id ): $dish_ids[$dish_id] = $dish_id; else: $problems[] = $label . ': the dish type isn\'t valid.'; endif;

        endif;

        $vegan = $flag( $item['vegan'] ?? false );

        $items[] = [
          'id' => $id_of( $item['id'] ?? null ),
          'name' => $i_name,
          'description' => $i_desc,
          'price' => $price,
          'dish_id' => $dish_id,
          'vegetarian' => $vegan || $flag( $item['vegetarian'] ?? false ),
          'vegan' => $vegan,
          'gluten_free' => $flag( $item['gluten_free'] ?? false ),
        ];

      endforeach;

      if( $s_name === '' && !$items && $s_desc === '' ) continue;

      if( $s_name === '' ): $problems[] = 'Section ' . ( $s_index + 1 ) . ': name is required.';
      elseif( mb_strlen( $s_name ) > 255 ): $problems[] = 'Section ' . ( $s_index + 1 ) . ': name must be 255 characters or fewer.';
      endif;

      if( mb_strlen( $s_desc ) > 255 ): $problems[] = 'Section ' . ( $s_index + 1 ) . ': description must be 255 characters or fewer.'; endif;

      $item_total += count( $items );

      $sections[] = [ 'id' => $id_of( $section['id'] ?? null ), 'name' => $s_name, 'description' => $s_desc, 'items' => $items ];

    endforeach;

    if( count( $sections ) > $limits['max_sections'] ): $problems[] = 'A menu can have up to ' . $limits['max_sections'] . ' sections.'; endif;
    if( $item_total > $limits['max_items'] ): $problems[] = 'A menu can have up to ' . $limits['max_items'] . ' items.'; endif;

    if( $dish_ids && (int) $database->count( 'dish_type', [ 'dish_id' => array_values( $dish_ids ) ] ) !== count( $dish_ids ) ):

      $problems[] = 'One of the chosen dish types doesn\'t exist.';

    endif;

    if( $problems ): $errors['menu_data'] = $problems; endif;

    if( $errors ) return [ $errors, null ];

    return [ [], [ 'name' => $name, 'status' => $status, 'sections' => $sections ] ];

  }

  function menu_unique_slug( int $place_id, string $name ) {

    global $database;

    $generator = new \Ausi\SlugGenerator\SlugGenerator;

    $base = substr( $generator->generate( $name, [ 'ignoreChars' => "'" ] ), 0, 200 ) ?: 'menu';
    $slug = $base;
    $n = 2;

    while( $database->has( 'menu', [ 'place_id' => $place_id, 'menu_slug' => $slug ] ) ):

      $slug = $base . '-' . $n++;

    endwhile;

    return $slug;

  }

  // Creates or updates a menu and brings its sections and items into line with $clean, all or nothing.
  // Rows that still exist keep their ids; rows left out are deleted. Returns the menu id, or false.
  function menu_save( int $place_id, ?int $menu_id, array $clean ) {

    global $database;

    $now = time( );
    $saved = false;
    $result_id = $menu_id;

    try {

      $database->action( function( $db ) use ( $place_id, $menu_id, $clean, $now, &$saved, &$result_id ) {

        if( $menu_id ):

          $db->update( 'menu', [ 'menu_name' => $clean['name'], 'menu_status' => $clean['status'], 'menu_updated' => $now ], [ 'menu_id' => $menu_id ] );

        else:

          $db->insert( 'menu', [
            'place_id' => $place_id,
            'menu_status' => $clean['status'],
            'menu_name' => $clean['name'],
            'menu_slug' => menu_unique_slug( $place_id, $clean['name'] ),
            'menu_created' => $now,
            'menu_updated' => $now,
          ] );

          $result_id = (int) $db->id( );

          if( !$result_id ) return false;

        endif;

        $had_sections = $menu_id ? array_map( 'intval', $db->select( 'menu_section', 'section_id', [ 'menu_id' => $menu_id ] ) ?: [] ) : [];
        $had_items = $had_sections ? array_map( 'intval', $db->select( 'menu_item', 'item_id', [ 'section_id' => $had_sections ] ) ?: [] ) : [];

        $kept_sections = [];
        $kept_items = [];

        foreach( $clean['sections'] as $s_index => $section ):

          $section_row = [ 'section_name' => $section['name'], 'section_description' => $section['description'] === '' ? null : $section['description'], 'section_sort' => $s_index + 1 ];

          if( $section['id'] && in_array( $section['id'], $had_sections, true ) ):

            $db->update( 'menu_section', $section_row, [ 'section_id' => $section['id'] ] );

            $section_id = $section['id'];

          else:

            $db->insert( 'menu_section', $section_row + [ 'menu_id' => $result_id ] );

            $section_id = (int) $db->id( );

            if( !$section_id ) return false;

          endif;

          $kept_sections[] = $section_id;

          foreach( $section['items'] as $i_index => $item ):

            $item_row = [
              'section_id' => $section_id,
              'dish_id' => $item['dish_id'],
              'item_name' => $item['name'],
              'item_description' => $item['description'] === '' ? null : $item['description'],
              'item_price' => $item['price'],
              'item_vegetarian' => $item['vegetarian'] ? 1 : 0,
              'item_vegan' => $item['vegan'] ? 1 : 0,
              'item_gluten_free' => $item['gluten_free'] ? 1 : 0,
              'item_sort' => $i_index + 1,
            ];

            if( $item['id'] && in_array( $item['id'], $had_items, true ) ):

              $db->update( 'menu_item', $item_row, [ 'item_id' => $item['id'] ] );

              $kept_items[] = $item['id'];

            else:

              $db->insert( 'menu_item', $item_row );

              $item_id = (int) $db->id( );

              if( !$item_id ) return false;

              $kept_items[] = $item_id;

            endif;

          endforeach;

        endforeach;

        // Items first, because they point at sections
        $drop_items = array_values( array_diff( $had_items, $kept_items ) );
        $drop_sections = array_values( array_diff( $had_sections, $kept_sections ) );

        if( $drop_items ): $db->delete( 'menu_item', [ 'item_id' => $drop_items ] ); endif;
        if( $drop_sections ): $db->delete( 'menu_section', [ 'section_id' => $drop_sections ] ); endif;

        $saved = true;

      });

    } catch( \Throwable $e ) {

      return false;

    }

    return $saved ? $result_id : false;

  }

  function menu_delete( int $menu_id ) {

    global $database;

    $deleted = false;

    try {

      $database->action( function( $db ) use ( $menu_id, &$deleted ) {

        $sections = $db->select( 'menu_section', 'section_id', [ 'menu_id' => $menu_id ] ) ?: [];

        if( $sections ): $db->delete( 'menu_item', [ 'section_id' => $sections ] ); $db->delete( 'menu_section', [ 'menu_id' => $menu_id ] ); endif;

        $db->delete( 'menu', [ 'menu_id' => $menu_id ] );

        $deleted = true;

      });

    } catch( \Throwable $e ) {

      return false;

    }

    return $deleted;

  }

  function menu_render_form( array $place, ?array $menu, array $form, array $toast = [] ) {

    global $template;

    // After a failed save show what was posted, otherwise what's saved
    if( isset( $form['error'] ) ):

      $menu_data = (string) ( $form['value']['menu_data'] ?? '[]' );

    else:

      $menu_data = json_encode( $menu ? menu_editor_data( (int) $menu['menu_id'] ) : [] );

    endif;

    echo $template->render( 'admin/places/menu.twig', [
      'place' => $place,
      'menu' => $menu,
      'form' => $form,
      'toast' => $toast,
      'menu_statuses' => menu_statuses( ),
      'dish_types' => menu_dish_types( ),
      'menu_limits' => menu_limits( ),
      'menu_data' => $menu_data,
    ] );

  }

  // ---------------------------------------------------------------------------
  // Place star ratings
  // ---------------------------------------------------------------------------
  // A place's star rating is stored on the place row and recalculated by
  // place_ratings_recalculate() (nightly cron), never live.

  // Tuning for the rating: a flat baseline of 3 stars worth `prior` reviews, older reviews count
  // for less (halving every `half_life` days), and no stars show until `min_reviews` are published.
  function place_rating_params( ) {

    return [ 'baseline' => 3.0, 'prior' => 5.0, 'half_life' => 180.0, 'min_reviews' => 3 ];

  }

  /**
  * Recomputes place_rating and place_rating_count from Published star reviews.
  * Pass $only_place to do a single place. $now is for testing.
  * Returns [ 'places' => rows changed, 'reviews' => reviews counted ].
  */
  function place_ratings_recalculate( ?int $only_place = null, ?int $now = null ) {

    global $database;

    $now = $now ?? time( );
    $p = place_rating_params( );

    $where = [ 'review_status' => 'published', 'review_type' => 'review', 'review_rating[!]' => null ];

    if( $only_place ): $where['place_id'] = $only_place; endif;

    $reviews = $database->select( 'place_review', [ 'place_id', 'review_rating', 'review_created' ], $where ) ?: [];

    $sums = [];

    foreach( $reviews as $r ):

      $days = max( 0, ( $now - (int) $r['review_created'] ) / 86400 );
      $weight = pow( 0.5, $days / $p['half_life'] );
      $id = (int) $r['place_id'];

      $sums[$id] = $sums[$id] ?? [ 'n' => 0, 'w' => 0.0, 'wr' => 0.0 ];
      $sums[$id]['n']++;
      $sums[$id]['w'] += $weight;
      $sums[$id]['wr'] += $weight * (int) $r['review_rating'];

    endforeach;

    // Every place that has a stored rating or count must be looked at, so a place that lost its reviews is reset
    $stale_where = [ 'OR' => [ 'place_rating[!]' => null, 'place_rating_count[>]' => 0 ] ];

    if( $only_place ): $stale_where = [ 'AND' => [ 'place_id' => $only_place ] ]; endif;

    $current = $database->select( 'place', [ 'place_id', 'place_rating', 'place_rating_count' ], $stale_where ) ?: [];

    $known = [];

    foreach( $current as $row ): $known[ (int) $row['place_id'] ] = $row; endforeach;

    $ids = array_unique( array_merge( array_keys( $sums ), array_keys( $known ) ) );

    if( $only_place && !$ids ): $ids = [ $only_place ]; endif;

    $changed = 0;

    foreach( $ids as $id ):

      $s = $sums[$id] ?? null;
      $count = $s ? $s['n'] : 0;
      $rating = null;

      if( $s && $count >= $p['min_reviews'] ):

        $rating = round( ( $p['prior'] * $p['baseline'] + $s['wr'] ) / ( $p['prior'] + $s['w'] ), 2 );

      endif;

      $old = $known[$id] ?? null;

      if( $old && (int) $old['place_rating_count'] === $count && ( ( $old['place_rating'] === null && $rating === null ) || ( $old['place_rating'] !== null && $rating !== null && round( (float) $old['place_rating'], 2 ) === $rating ) ) ):

        continue;

      endif;

      $database->update( 'place', [ 'place_rating' => $rating, 'place_rating_count' => $count ], [ 'place_id' => $id ] );

      $changed++;

    endforeach;

    return [ 'places' => $changed, 'reviews' => count( $reviews ) ];

  }

  // ---------------------------------------------------------------------------
  // Reviews and tips (admin)
  // ---------------------------------------------------------------------------
  // Reviews carry a 1-5 star rating, tips are short text only. Only Published ones are public.

  function review_statuses( ) {

    return [ 'pending' => 'Pending', 'published' => 'Published', 'hidden' => 'Hidden' ];

  }

  function review_types( ) {

    return [ 'review' => 'Review', 'tip' => 'Tip' ];

  }

  function review_limits( ) {

    return [ 'review_body' => 2000, 'tip_body' => 300, 'per_page' => 25 ];

  }

  /**
  * Validates a review form. $existing is the saved row when editing (its created date is kept
  * unless a "written on" date is given). Returns [ $errors, $clean ].
  */
  function review_validate( array $post, ?array $existing = null ) {

    global $database;

    $limits = review_limits( );
    $errors = [];
    $clean = [];

    $place_id = ctype_digit( trim( (string) ( $post['place_id'] ?? '' ) ) ) ? (int) $post['place_id'] : 0;

    if( !$place_id || !$database->has( 'place', [ 'place_id' => $place_id ] ) ):

      $errors['place_id'][] = 'Choose the place this is about.';

    endif;

    $clean['place_id'] = $place_id;

    $type = (string) ( $post['review_type'] ?? '' );

    if( !isset( review_types( )[$type] ) ):

      $errors['review_type'][] = 'Choose Review or Tip.';

    endif;

    $clean['review_type'] = $type;

    $body = trim( str_replace( "\r\n", "\n", (string) ( $post['review_body'] ?? '' ) ) );

    if( $type === 'tip' ):

      if( $body === '' ): $errors['review_body'][] = 'A tip needs some text.';
      elseif( mb_strlen( $body ) > $limits['tip_body'] ): $errors['review_body'][] = 'Keep tips to ' . $limits['tip_body'] . ' characters or fewer.';
      endif;

      $clean['review_rating'] = null;

    else:

      $rating = trim( (string) ( $post['review_rating'] ?? '' ) );

      if( !preg_match( '/^[1-5]$/', $rating ) ):

        $errors['review_rating'][] = 'Choose a rating from 1 to 5 stars.';
        $clean['review_rating'] = null;

      else:

        $clean['review_rating'] = (int) $rating;

      endif;

      if( mb_strlen( $body ) > $limits['review_body'] ): $errors['review_body'][] = 'Keep reviews to ' . $limits['review_body'] . ' characters or fewer.'; endif;

    endif;

    $clean['review_body'] = $body === '' ? null : $body;

    $visited = trim( (string) ( $post['review_visited_on'] ?? '' ) );

    if( $visited === '' || $type === 'tip' ):

      $clean['review_visited_on'] = null;

    else:

      $d = \DateTime::createFromFormat( '!Y-m-d', $visited );

      if( !$d || $d->format( 'Y-m-d' ) !== $visited ): $errors['review_visited_on'][] = 'Enter a valid date.';
      elseif( $d->getTimestamp( ) > strtotime( 'tomorrow' ) - 1 ): $errors['review_visited_on'][] = 'The visit can\'t be in the future.';
      endif;

      $clean['review_visited_on'] = $visited;

    endif;

    $status = (string) ( $post['review_status'] ?? '' );

    if( !isset( review_statuses( )[$status] ) ): $errors['review_status'][] = 'Choose a status.'; endif;

    $clean['review_status'] = $status;

    // "Written on": blank keeps the saved date (or now for a new one)
    $written = trim( (string) ( $post['review_written_on'] ?? '' ) );
    $created = $existing ? (int) $existing['review_created'] : time( );

    if( $written !== '' ):

      $d = \DateTime::createFromFormat( '!Y-m-d', $written );

      if( !$d || $d->format( 'Y-m-d' ) !== $written ): $errors['review_written_on'][] = 'Enter a valid date.';
      elseif( $d->getTimestamp( ) > strtotime( 'tomorrow' ) - 1 ): $errors['review_written_on'][] = 'The written date can\'t be in the future.';
      elseif( !$existing || date( 'Y-m-d', $created ) !== $written ): $created = $d->getTimestamp( ) + 12 * 3600;
      endif;

    endif;

    $clean['review_created'] = $created;

    return [ $errors, $errors ? null : $clean ];

  }

  // Counts for the Reviews panel on a place form, and the place's stored rating
  function place_reviews_summary( int $place_id ) {

    global $database;

    $out = [ 'pending' => 0, 'published' => 0, 'hidden' => 0, 'total' => 0, 'rating' => null, 'rating_count' => 0 ];

    try {

      foreach( array_keys( review_statuses( ) ) as $s ):

        $out[$s] = (int) $database->count( 'place_review', [ 'place_id' => $place_id, 'review_status' => $s ] );
        $out['total'] += $out[$s];

      endforeach;

      $row = $database->get( 'place', [ 'place_rating', 'place_rating_count' ], [ 'place_id' => $place_id ] );

      if( $row ):

        $out['rating'] = $row['place_rating'] === null ? null : round( (float) $row['place_rating'], 1 );
        $out['rating_count'] = (int) $row['place_rating_count'];

      endif;

    } catch( \Throwable $e ) {

      return null; // part 7 SQL not applied yet: the panel hides itself

    }

    return $out;

  }

  // Published reviews and tips for the public page, newest first.
  // `author` is the account's current username, or "Former member" if the account was deleted.
  function place_reviews_public( int $place_id ) {

    global $database;

    $columns = [ 'place_review.review_id', 'place_review.review_type', 'place_review.review_rating', 'place_review.review_body', 'place_review.review_visited_on', 'place_review.review_created', 'place_review.user_id' ];
    $where = [ 'place_review.place_id' => $place_id, 'place_review.review_status' => 'published', 'ORDER' => [ 'place_review.review_created' => 'DESC', 'place_review.review_id' => 'DESC' ], 'LIMIT' => 200 ];

    try {

      $rows = $database->select( 'place_review', [ '[>]user' => [ 'user_id' => 'user_id' ] ], array_merge( $columns, [ 'user.user_username', 'user.user_deleted' ] ), $where ) ?: [];

    } catch( \Throwable $e ) {

      // Username columns not added yet, or the table is missing
      try {

        $rows = $database->select( 'place_review', $columns, $where ) ?: [];

      } catch( \Throwable $e2 ) {

        return [ 'reviews' => [], 'tips' => [] ];

      }

    }

    $out = [ 'reviews' => [], 'tips' => [] ];

    // Level names for the authors (part 9b); none if that isn't installed yet
    $levels = function_exists( 'points_level_names' ) ? points_level_names( array_column( $rows, 'user_id' ) ) : [ ];

    foreach( $rows as $r ):

      $r['author'] = ( empty( $r['user_deleted'] ) && !empty( $r['user_username'] ) ) ? $r['user_username'] : 'Former member';
      $r['author_level'] = ( $r['author'] !== 'Former member' && !empty( $r['user_id'] ) ) ? ( $levels[ (int) $r['user_id'] ] ?? null ) : null;

      unset( $r['user_username'], $r['user_deleted'] );

      $out[ $r['review_type'] === 'tip' ? 'tips' : 'reviews' ][] = $r;

    endforeach;

    return $out;

  }

  // ---------------------------------------------------------------------------
  // Reviews and tips submitted by logged-in accounts
  // ---------------------------------------------------------------------------
  // Everything arrives as Pending and is moderated in /admin/reviews/.

  function review_submit_limits( ) {

    return [ 'name_min' => 2, 'name_max' => 50, 'tip_min' => 10, 'tips_per_place' => 3, 'per_day' => 5 ];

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

  // "/auckland/ponsonby/slug" for a published place, or null
  function review_place_path( int $place_id ) {

    global $database;

    $row = $database->get( 'place', [ '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], [ 'place.place_slug', 'suburb.suburb_slug', 'city.city_slug' ], [ 'place.place_id' => $place_id, 'place.place_listing' => 'published' ] );

    if( !$row || empty( $row['city_slug'] ) ) return null;

    return '/' . implode( '/', array_filter( [ $row['city_slug'], $row['suburb_slug'], $row['place_slug'] ] ) );

  }

  // What this account has already sent for a place, and the name it used last time
  // ---------------------------------------------------------------------------
  // Usernames
  // ---------------------------------------------------------------------------
  // A username is the public name shown on an account's reviews and tips. It is
  // chosen on /account/username, and can be changed once every few weeks.

  function username_rules( ) {

    return [ 'min' => 3, 'max' => 20, 'change_days' => 30, 'reserved' => [ 'admin', 'administrator', 'moderator', 'mod', 'staff', 'support', 'help', 'sandwichboard', 'system', 'root', 'null', 'anonymous', 'guest', 'official', 'team', 'former member' ] ];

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

  // Lets user/account.twig show the section and fill it in. Other sites that share the
  // template never define these, so the section stays hidden there.
  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addGlobal' ) ):

    $template->addGlobal( 'features', [ 'usernames' => true, 'invites' => true, 'points' => true ] );

  endif;

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'current_username', function( ) { $account = review_account( ); return $account['username'] ?? null; } ) );
    $template->addFunction( new \Twig\TwigFunction( 'username_wait_days', function( ) { $account = review_account( ); return $account ? (int) ceil( username_wait( $account ) / 86400 ) : 0; } ) );
    $template->addFunction( new \Twig\TwigFunction( 'username_rules', function( ) { return username_rules( ); } ) );
    $template->addFunction( new \Twig\TwigFunction( 'account_csrf', function( ) { return review_csrf( ); } ) );

  endif;

  function review_my_feedback( int $place_id, int $user_id ) {

    global $database;

    $out = [ 'reviewed' => false, 'tips_left' => review_submit_limits( )['tips_per_place'] ];

    try {

      $out['reviewed'] = $database->has( 'place_review', [ 'place_id' => $place_id, 'user_id' => $user_id, 'review_type' => 'review' ] );
      $out['tips_left'] = max( 0, $out['tips_left'] - (int) $database->count( 'place_review', [ 'place_id' => $place_id, 'user_id' => $user_id, 'review_type' => 'tip' ] ) );

    } catch( \Throwable $e ) {

      // table missing: the form just treats it as a first submission

    }

    return $out;

  }

  /**
  * Validates a public submission. Returns [ $errors, $clean ]; $clean is ready to insert (as Pending).
  */
  function review_submit_validate( array $post, array $account, int $place_id ) {

    global $database;

    $limits = review_submit_limits( );
    $max = review_limits( );
    $errors = [];
    $clean = [ 'place_id' => $place_id, 'user_id' => $account['id'], 'review_status' => 'pending' ];

    $type = (string) ( $post['review_type'] ?? '' );

    if( !isset( review_types( )[$type] ) ): $errors['review_type'][] = 'Choose Review or Tip.'; endif;

    $clean['review_type'] = $type;

    // The name shown is always the account's current username
    if( empty( $account['username'] ) ):

      $errors['form'][] = 'Choose a username before posting.';

    endif;

    $body = trim( str_replace( "\r\n", "\n", (string) ( $post['review_body'] ?? '' ) ) );

    if( preg_match( '#https?://|www\.#i', $body ) ): $errors['review_body'][] = 'Please leave links out.'; endif;

    if( $type === 'tip' ):

      if( mb_strlen( $body ) < $limits['tip_min'] ): $errors['review_body'][] = 'Tips need at least ' . $limits['tip_min'] . ' characters.';
      elseif( mb_strlen( $body ) > $max['tip_body'] ): $errors['review_body'][] = 'Keep tips to ' . $max['tip_body'] . ' characters or fewer.';
      endif;

      $clean['review_rating'] = null;

    elseif( $type === 'review' ):

      $rating = trim( (string) ( $post['review_rating'] ?? '' ) );

      if( !preg_match( '/^[1-5]$/', $rating ) ):

        $errors['review_rating'][] = 'Choose a rating from 1 to 5 stars.';
        $clean['review_rating'] = null;

      else:

        $clean['review_rating'] = (int) $rating;

      endif;

      if( mb_strlen( $body ) > $max['review_body'] ): $errors['review_body'][] = 'Keep reviews to ' . $max['review_body'] . ' characters or fewer.'; endif;

    endif;

    $clean['review_body'] = $body === '' ? null : $body;

    // Month of the visit (<input type="month">), reviews only
    $visited = trim( (string) ( $post['review_visited_on'] ?? '' ) );
    $clean['review_visited_on'] = null;

    if( $visited !== '' && $type === 'review' ):

      $d = \DateTime::createFromFormat( '!Y-m', $visited );

      if( !$d || $d->format( 'Y-m' ) !== $visited ): $errors['review_visited_on'][] = 'Choose a valid month.';
      elseif( $d->getTimestamp( ) > time( ) ): $errors['review_visited_on'][] = 'The visit can\'t be in the future.';
      else: $clean['review_visited_on'] = $visited . '-01';
      endif;

    endif;

    // Limits that don't depend on what was typed
    if( !$errors ):

      try {

        if( $type === 'review' && $database->has( 'place_review', [ 'place_id' => $place_id, 'user_id' => $account['id'], 'review_type' => 'review' ] ) ):

          $errors['form'][] = 'You\'ve already reviewed this place. You can leave tips instead.';

        elseif( $type === 'tip' && (int) $database->count( 'place_review', [ 'place_id' => $place_id, 'user_id' => $account['id'], 'review_type' => 'tip' ] ) >= $limits['tips_per_place'] ):

          $errors['form'][] = 'You\'ve already left the most tips we allow for this place.';

        elseif( (int) $database->count( 'place_review', [ 'user_id' => $account['id'], 'review_created[>=]' => time( ) - 86400 ] ) >= $limits['per_day'] ):

          $errors['form'][] = 'You\'ve reached today\'s limit. Please come back tomorrow.';

        endif;

      } catch( \Throwable $e ) {

        $errors['form'][] = 'Reviews aren\'t available right now.';

      }

    endif;

    $clean['review_created'] = time( );
    $clean['review_updated'] = time( );

    return [ $errors, $errors ? null : $clean ];

  }

  // A user's own reviews and tips with a link to each place
  function review_account_list( int $user_id ) {

    global $database;

    try {

      $rows = $database->select( 'place_review', [ '[>]place' => [ 'place_id' => 'place_id' ], '[>]suburb' => [ 'place.suburb_id' => 'suburb_id' ], '[>]city' => [ 'place.city_id' => 'city_id' ] ], [ 'place_review.review_id', 'place_review.review_type', 'place_review.review_rating', 'place_review.review_body', 'place_review.review_status', 'place_review.review_created', 'place.place_name', 'place.place_slug', 'suburb.suburb_slug', 'city.city_slug' ], [ 'place_review.user_id' => $user_id, 'ORDER' => [ 'place_review.review_created' => 'DESC', 'place_review.review_id' => 'DESC' ], 'LIMIT' => 100 ] ) ?: [];

    } catch( \Throwable $e ) {

      return [];

    }

    foreach( $rows as &$row ):

      $row['url'] = '/' . implode( '/', array_filter( [ $row['city_slug'], $row['suburb_slug'], $row['place_slug'] ] ) );

    endforeach;

    unset( $row );

    return $rows;

  }

  function review_render_form( ?array $review, array $form, array $toast = [] ) {

    global $database, $template;

    $place_label = '';
    $pid = (int) ( $form['value']['place_id'] ?? 0 );

    if( $pid ):

      $row = $database->get( 'place', [ '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], [ 'place.place_id(id)', 'place.place_name', 'suburb.suburb_name', 'city.city_name' ], [ 'place.place_id' => $pid ] );

      if( $row ): $place_label = place_option_labels( [ $row ] )[0]['label']; endif;

    endif;

    // Who posted it (read only): the account's current username
    $author = '';

    if( $review && !empty( $review['user_id'] ) ):

      $u = $database->get( 'user', [ 'user_username', 'user_deleted' ], [ 'user_id' => $review['user_id'] ] );

      $author = ( $u && empty( $u['user_deleted'] ) && !empty( $u['user_username'] ) ) ? $u['user_username'] : 'Former member';

    endif;

    echo $template->render( 'admin/reviews/edit.twig', [
      'review' => $review,
      'author' => $author,
      'form' => $form,
      'toast' => $toast,
      'place_label' => $place_label,
      'review_statuses' => review_statuses( ),
      'review_types' => review_types( ),
      'review_limits' => review_limits( ),
    ] );

  }

  function place_render_form( ?array $item, array $form, array $toast = [] ) {

    global $database, $template;

    $lookups = place_lookups( );

    $menu_count = 0;
    $public_path = null;

    if( $item ):

      $menu_count = (int) $database->count( 'menu', [ 'place_id' => $item['place_id'] ] );

      if( $item['place_listing'] === 'published' ):

        $public_path = place_public_path( $item, $lookups['cities'], $lookups['suburbs'] );

      endif;

    endif;

    $moved_to_label = '';
    $moved_id = (int) ( $form['value']['place_moved_to'] ?? 0 );

    if( $moved_id ):

      $moved = $database->get( 'place', [ '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], [ 'place.place_id(id)', 'place.place_name', 'suburb.suburb_name', 'city.city_name' ], [ 'place.place_id' => $moved_id ] );

      if( $moved ): $moved_to_label = place_option_labels( [ $moved ] )[0]['label']; endif;

    endif;

    // Ticked cuisines: what was posted when re-showing errors, otherwise what's saved
    $cuisine_selected = [];
    $cuisine_primary = 0;

    if( isset( $form['error'] ) ):

      foreach( (array) ( $form['value']['cuisine_ids'] ?? [] ) as $id ):

        if( is_scalar( $id ) && ctype_digit( (string) $id ) ): $cuisine_selected[] = (int) $id; endif;

      endforeach;

      $cuisine_primary = (int) ( $form['value']['cuisine_primary'] ?? 0 );

    elseif( $item ):

      foreach( place_cuisines_for( (int) $item['place_id'] ) as $cuisine ):

        $cuisine_selected[] = $cuisine['id'];

        if( $cuisine['primary'] ): $cuisine_primary = $cuisine['id']; endif;

      endforeach;

    endif;

    if( !in_array( $cuisine_primary, $cuisine_selected, true ) ): $cuisine_primary = $cuisine_selected[0] ?? 0; endif;

    // Photos can only be added once the place exists (they're stored against its id)
    $images = $item ? place_images_for( (int) $item['place_id'] ) : [];
    $image_kinds = place_image_kinds( );
    $image_statuses = place_image_statuses( );
    $image_limits = place_image_limits( );

    $menus = $item ? place_menus_for_admin( (int) $item['place_id'] ) : [];
    $menu_statuses = menu_statuses( );

    $review_summary = $item ? place_reviews_summary( (int) $item['place_id'] ) : null;

    echo $template->render( 'admin/places/edit.twig', $lookups + compact( 'review_summary', 'item', 'form', 'toast', 'menu_count', 'public_path', 'moved_to_label', 'cuisine_selected', 'cuisine_primary', 'images', 'image_kinds', 'image_statuses', 'image_limits', 'menus', 'menu_statuses' ) );

  }

  /**
  * Validates and normalises a place form submission.
  * Returns [ $errors, $clean ] - $clean is null when there are errors.
  * Pass $place_id when editing so uniqueness checks ignore the place itself.
  */
  function place_validate( array $post, ?int $place_id = null ) {

    global $database;

    $options = place_options( );

    // Blank optional fields become null so they behave in validation and storage
    foreach( [ 'suburb_id', 'building_id', 'lat', 'long', 'place_address', 'place_slug', 'place_phone', 'place_price', 'place_trading_note', 'place_opens_on', 'place_closed_on', 'place_reopens_on', 'place_moved_to', 'place_verified_on' ] as $key ):

      $post[$key] = isset( $post[$key] ) && trim( (string) $post[$key] ) !== '' ? trim( (string) $post[$key] ) : null;

    endforeach;

    $post['place_name'] = trim( (string) ( $post['place_name'] ?? '' ) );

    $post['place_hours_note'] = isset( $post['place_hours_note'] ) && trim( (string) $post['place_hours_note'] ) !== '' ? trim( (string) $post['place_hours_note'] ) : null;

    // Clear the dates and target the chosen trading status doesn't use
    $uses = place_trading_fields( )[ $post['place_trading'] ?? '' ] ?? [];

    foreach( [ 'place_opens_on', 'place_closed_on', 'place_reopens_on', 'place_moved_to' ] as $key ):

      if( !in_array( $key, $uses, true ) ): $post[$key] = null; endif;

    endforeach;

    if( $post['place_phone'] !== null ): $post['place_phone'] = preg_replace( '/\s+/', ' ', $post['place_phone'] ); endif;

    $validator = new \Valitron\Validator( $post );

    $validator->labels([
      'place_listing' => 'Listing status',
      'place_trading' => 'Trading status',
      'place_name' => 'Name',
      'place_slug' => 'Slug',
      'city_id' => 'City',
      'suburb_id' => 'Suburb',
      'building_id' => 'Building',
      'lat' => 'Latitude',
      'long' => 'Longitude',
      'place_phone' => 'Phone',
      'place_price' => 'Price',
      'place_trading_note' => 'Public note',
      'place_opens_on' => 'Opening date',
      'place_closed_on' => 'Closed date',
      'place_reopens_on' => 'Reopening date',
      'place_moved_to' => 'New place',
      'place_verified_on' => 'Last verified',
      'place_hours_note' => 'Hours note',
    ]);

    $validator->rule( 'required', [ 'place_listing', 'place_trading', 'place_name', 'city_id' ] );
    $validator->rule( 'in', 'place_listing', array_keys( $options['listing'] ) );
    $validator->rule( 'in', 'place_trading', array_keys( $options['trading'] ) );
    $validator->rule( 'integer', [ 'city_id', 'suburb_id', 'building_id' ] );
    $validator->rule( 'numeric', [ 'lat', 'long' ] );
    $validator->rule( 'lengthMax', [ 'place_name', 'place_slug', 'place_trading_note' ], 255 );
    $validator->rule( 'lengthMax', 'place_hours_note', 255 );
    $validator->rule( 'dateFormat', [ 'place_opens_on', 'place_closed_on', 'place_reopens_on', 'place_verified_on' ], 'Y-m-d' );
    $validator->rule( 'integer', 'place_moved_to' );
    $validator->rule( 'in', 'place_price', [ 1, 2, 3, 4 ] );
    $validator->rule( 'regex', 'place_phone', '/^[+(]?[0-9][0-9 ()\-]{5,30}$/' )->message( 'Enter a valid phone number, like 09 123 4567.' );
    $validator->rule( function( $field, $value ) { return strlen( preg_replace( '/\D/', '', (string) $value ) ) >= 7; }, 'place_phone' )->message( 'Enter a valid phone number, like 09 123 4567.' );

    $errors = $validator->validate( ) ? [] : $validator->errors( );

    // City / suburb / building must exist, and the suburb must belong to the city

    if( empty( $errors['city_id'] ) && !$database->has( 'city', [ 'city_id' => $post['city_id'] ] ) ):

      $errors['city_id'][] = 'Choose a valid city.';

    endif;

    if( $post['suburb_id'] !== null && empty( $errors['suburb_id'] ) && empty( $errors['city_id'] ) ):

      if( !$database->has( 'suburb', [ 'suburb_id' => $post['suburb_id'], 'city_id' => $post['city_id'] ] ) ):

        $errors['suburb_id'][] = 'That suburb doesn\'t belong to the selected city.';

      endif;

    endif;

    if( $post['building_id'] !== null && empty( $errors['building_id'] ) && !$database->has( 'building', [ 'building_id' => $post['building_id'] ] ) ):

      $errors['building_id'][] = 'Choose a valid building.';

    endif;

    // Coordinates: both or neither, and plausibly in New Zealand (catches swapped lat/long)

    if( ( $post['lat'] === null ) !== ( $post['long'] === null ) ):

      $errors['lat'][] = 'Enter both latitude and longitude, or leave both empty.';

    elseif( $post['lat'] !== null && empty( $errors['lat'] ) && empty( $errors['long'] ) ):

      $lat = (float) $post['lat'];
      $long = (float) $post['long'];

      if( $lat < -48 || $lat > -29 || !( $long >= 165 || $long <= -175 ) ):

        $errors['lat'][] = 'These coordinates aren\'t in New Zealand. Are latitude and longitude the right way round? (NZ latitudes are negative.)';

      endif;

    endif;

    // Trading details

    if( $post['place_closed_on'] !== null && $post['place_reopens_on'] !== null && empty( $errors['place_closed_on'] ) && empty( $errors['place_reopens_on'] ) && $post['place_reopens_on'] <= $post['place_closed_on'] ):

      $errors['place_reopens_on'][] = 'The reopening date must be after the closed date.';

    endif;

    if( $post['place_moved_to'] !== null && empty( $errors['place_moved_to'] ) ):

      if( $place_id && (int) $post['place_moved_to'] === $place_id ):

        $errors['place_moved_to'][] = 'A place can\'t move to itself.';

      elseif( !$database->has( 'place', [ 'place_id' => $post['place_moved_to'] ] ) ):

        $errors['place_moved_to'][] = 'Choose a place from the list.';

      endif;

    endif;

    // Hours and links are built by the form's editors and arrive as JSON

    [ $hours_error, $hours ] = place_hours_normalise( $post['place_hours'] ?? '' );

    if( $hours_error ): $errors['place_hours'][] = $hours_error; endif;

    [ $link_errors, $links ] = place_links_normalise( $post['place_links'] ?? '' );

    if( $link_errors ): $errors['place_links'] = $link_errors; endif;

    // Slug + duplicate checks, scoped the same way the public URLs are

    $slug = '';

    if( empty( $errors['place_name'] ) && empty( $errors['place_slug'] ) && empty( $errors['city_id'] ) && empty( $errors['suburb_id'] ) ):

      $generator = new \Ausi\SlugGenerator\SlugGenerator;

      $auto_slug = $post['place_slug'] === null;
      $slug = $generator->generate( $post['place_slug'] ?? $post['place_name'], [ 'ignoreChars' => "'" ] );

      $city_id = (int) $post['city_id'];
      $suburb_id = $post['suburb_id'] !== null ? (int) $post['suburb_id'] : null;

      $scope = [ 'city_id' => $city_id, 'suburb_id' => $suburb_id ];
      $exclude = $place_id ? [ 'place_id[!]' => $place_id ] : [];

      if( $slug === '' ):

        $errors['place_slug'][] = 'Slug can\'t be empty.';

      else:

        // A place without a suburb lives at /city/slug, which the router tries as a suburb first,
        // so its slug must not match a suburb slug in that city either.
        $taken = function( $candidate ) use ( $database, $scope, $exclude, $city_id, $suburb_id ) {

          return $database->has( 'place', $scope + $exclude + [ 'place_slug' => $candidate ] )
            || ( $suburb_id === null && $database->has( 'suburb', [ 'city_id' => $city_id, 'suburb_slug' => $candidate ] ) );

        };

        if( $taken( $slug ) ):

          if( $auto_slug ):

            $base = $slug;
            $i = 2;

            while( $taken( $base . '-' . $i ) ): $i++; endwhile;

            $slug = $base . '-' . $i;

          else:

            $errors['place_slug'][] = 'That slug is already used here (or matches a suburb). Choose another.';

          endif;

        endif;

      endif;

      if( $database->has( 'place', $scope + $exclude + [ 'place_name' => $post['place_name'] ] ) ):

        $errors['place_name'][] = 'A place with this name already exists in this ' . ( $suburb_id ? 'suburb' : 'city' ) . '.';

      endif;

    endif;

    // Cuisines: up to five that exist (as cuisines), and the main one must be among them

    $cuisine_ids = [];

    foreach( (array) ( $post['cuisine_ids'] ?? [] ) as $id ):

      if( is_scalar( $id ) && ctype_digit( (string) $id ) && (int) $id > 0 ): $cuisine_ids[ (int) $id ] = (int) $id; endif;

    endforeach;

    $cuisine_ids = array_values( $cuisine_ids );

    if( count( $cuisine_ids ) > place_max_cuisines( ) ):

      $errors['cuisine_ids'][] = 'Choose up to ' . place_max_cuisines( ) . ' cuisines.';

    elseif( $cuisine_ids && (int) $database->count( 'category', [ 'category_id' => $cuisine_ids, 'category_type' => 'cuisine' ] ) !== count( $cuisine_ids ) ):

      $errors['cuisine_ids'][] = 'One of the chosen cuisines doesn\'t exist.';

    endif;

    $cuisine_primary = (int) ( $post['cuisine_primary'] ?? 0 );

    if( !in_array( $cuisine_primary, $cuisine_ids, true ) ): $cuisine_primary = $cuisine_ids[0] ?? null; endif;

    if( $errors ) return [ $errors, null ];

    return [ [], [
      'cuisine_ids' => $cuisine_ids,
      'cuisine_primary' => $cuisine_primary,
      'place_listing' => $post['place_listing'],
      'place_trading' => $post['place_trading'],
      'city_id' => (int) $post['city_id'],
      'suburb_id' => $post['suburb_id'] !== null ? (int) $post['suburb_id'] : null,
      'building_id' => $post['building_id'] !== null ? (int) $post['building_id'] : null,
      'place_name' => $post['place_name'],
      'place_slug' => $slug,
      'place_address' => $post['place_address'],
      'lat' => $post['lat'] !== null ? round( (float) $post['lat'], 6 ) : null,
      'long' => $post['long'] !== null ? round( (float) $post['long'], 6 ) : null,
      'place_phone' => $post['place_phone'],
      'place_price' => $post['place_price'] !== null ? (int) $post['place_price'] : null,
      'place_trading_note' => $post['place_trading_note'],
      'place_opens_on' => $post['place_opens_on'],
      'place_closed_on' => $post['place_closed_on'],
      'place_reopens_on' => $post['place_reopens_on'],
      'place_moved_to' => $post['place_moved_to'] !== null ? (int) $post['place_moved_to'] : null,
      'place_verified_on' => $post['place_verified_on'],
      // Encoded here rather than with Medoo's [JSON] so a missing value is stored as SQL NULL
      'place_links' => $links ? json_encode( $links, JSON_UNESCAPED_SLASHES ) : null,
      'place_hours_note' => $post['place_hours_note'],
      'place_hours' => $hours ? json_encode( $hours, JSON_UNESCAPED_SLASHES ) : null,
    ] ];

  }

  function place_redirect_after_save( int $place_id, array $clean ) {

    // "Save & add another" keeps the city/suburb so a run of places on one street is quick to enter
    if( ( $_POST['after'] ?? '' ) === 'add' ):

      header( 'Location: /admin/places/add?city=' . $clean['city_id'] . ( $clean['suburb_id'] ? '&suburb=' . $clean['suburb_id'] : '' ) );

    else:

      header( 'Location: /admin/places/' . $place_id . '/edit' );

    endif;

  }

  // Geocoding (OpenStreetMap Nominatim) -----------------------------------------
  // Admin-only, click-driven, results cached for 30 days, which keeps us inside the
  // Nominatim usage policy. If address accuracy matters more later, swap this one
  // function for AddressFinder or similar; the endpoints and the form don't care.

  // config.json: "geocoding": { "contact_email": "you@sandwichboard.co.nz" } (falls back to the Postmark from address)
  function place_geocoding_contact( ) {

    foreach( [ 'geocoding.contact_email', 'postmark.from' ] as $key ):

      $value = function_exists( 'reg_setting' ) ? trim( (string) reg_setting( $key, '' ) ) : '';

      if( preg_match( '/<([^>]+)>/', $value, $m ) ): $value = $m[1]; endif;

      if( filter_var( $value, FILTER_VALIDATE_EMAIL ) ): return $value; endif;

    endforeach;

    return '';

  }

  function place_nominatim( string $endpoint, array $params ) {

    $params += [ 'format' => 'jsonv2', 'addressdetails' => 1, 'accept-language' => 'en' ];

    $url = 'https://nominatim.openstreetmap.org/' . $endpoint . '?' . http_build_query( $params );

    // Nominatim's usage policy needs a real way to contact us in the User-Agent. No address set = no lookups,
    // rather than sending a made-up one.
    $contact = place_geocoding_contact( );

    if( $contact === '' ): return null; endif;

    $cache_dir = dirname( __DIR__, 1 ) . '/storage/geocode/';
    $cache_file = $cache_dir . md5( $url ) . '.json';

    if( is_file( $cache_file ) && filemtime( $cache_file ) > time( ) - 30 * 86400 ):

      return json_decode( file_get_contents( $cache_file ), true );

    endif;

    $ch = curl_init( $url );

    curl_setopt_array( $ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 8,
      // Nominatim requires an identifying User-Agent with a way to contact you
      CURLOPT_USERAGENT => 'Sandwichboard.co.nz admin (' . $contact . ')',
      CURLOPT_HTTPHEADER => [ 'Accept: application/json' ],
    ]);

    $body = curl_exec( $ch );
    $code = curl_getinfo( $ch, CURLINFO_HTTP_CODE );

    if( $body === false || $code !== 200 ) return null;

    $json = json_decode( $body, true );

    if( !is_array( $json ) ) return null;

    if( !is_dir( $cache_dir ) ): mkdir( $cache_dir, 0755, true ); endif;

    file_put_contents( $cache_file, $body );

    return $json;

  }

  function place_geo_shape( array $r ) {

    $a = $r['address'] ?? [];

    $street = trim( ( $a['house_number'] ?? '' ) . ' ' . ( $a['road'] ?? '' ) );
    $suburb = $a['suburb'] ?? $a['neighbourhood'] ?? $a['quarter'] ?? $a['city_district'] ?? null;
    $city = $a['city'] ?? $a['town'] ?? $a['village'] ?? '';
    $postcode = $a['postcode'] ?? '';

    // Full line is only for the picker's label. The saved address is the street alone;
    // suburb and city live in their own fields.
    $full = implode( ', ', array_filter( [ $street, $suburb, trim( $city . ' ' . $postcode ) ] ) ) ?: ( $r['display_name'] ?? '' );

    $name = $r['name'] ?? '';

    return [
      'label' => ( $name !== '' && $name !== $street ? $name . ' - ' : '' ) . $full,
      'address' => $street,
      'name' => $name,
      'suburb' => $suburb,
      'city' => $city,
      'lat' => (float) $r['lat'],
      'lon' => (float) $r['lon'],
    ];

  }

  // Admin: place CRUD ---------------------------------------------------------

  $router->mount( '/admin/places', function( ) use ( $router ) {

    // Menus: /admin/places/{place}/menus/add, /{menu}, /{menu}/delete ------------------

    $router->mount( '/(\d+)/menus', function( ) use ( $router ) {

      $router->get( '/add', function( $place_id ) {

        global $database;

        $place = $database->get( 'place', [ 'place_id', 'place_name' ], [ 'place_id' => $place_id ] );

        if( !$place ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

        menu_render_form( $place, null, [ 'value' => [ 'menu_status' => 'draft', 'menu_name' => '' ] ] );

      });

      $router->post( '/add', function( $place_id ) {

        global $database;

        $place = $database->get( 'place', [ 'place_id', 'place_name' ], [ 'place_id' => $place_id ] );

        if( !$place ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

        [ $errors, $clean ] = menu_validate( $_POST );

        if( !$errors ):

          $menu_id = menu_save( (int) $place_id, null, $clean );

          if( $menu_id ):

            flash_set( 'success', '\'' . $clean['name'] . '\' has been created' );

            header( 'Location: /admin/places/' . $place_id . '/menus/' . $menu_id );

            return;

          endif;

          $errors['form'][] = 'The menu couldn\'t be saved. If it has macrons or emoji, the menu tables may need converting to utf8mb4 (see the part 6 SQL).';

        endif;

        menu_render_form( $place, null, [ 'value' => $_POST, 'error' => $errors ] );

      });

      $router->get( '/(\d+)', function( $place_id, $menu_id ) {

        global $database;

        $toast = $_SESSION['flash'] ?? [];
        unset( $_SESSION['flash'] );

        $place = $database->get( 'place', [ 'place_id', 'place_name' ], [ 'place_id' => $place_id ] );
        $menu = $database->get( 'menu', '*', [ 'menu_id' => $menu_id, 'place_id' => $place_id ] );

        if( !$place || !$menu ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

        menu_render_form( $place, $menu, [ 'value' => [ 'menu_name' => $menu['menu_name'], 'menu_status' => $menu['menu_status'] ] ], $toast );

      });

      $router->post( '/(\d+)', function( $place_id, $menu_id ) {

        global $database;

        $place = $database->get( 'place', [ 'place_id', 'place_name' ], [ 'place_id' => $place_id ] );
        $menu = $database->get( 'menu', '*', [ 'menu_id' => $menu_id, 'place_id' => $place_id ] );

        if( !$place || !$menu ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

        [ $errors, $clean ] = menu_validate( $_POST );

        if( !$errors ):

          if( menu_save( (int) $place_id, (int) $menu_id, $clean ) ):

            flash_set( 'success', 'Menu has been updated' );

            header( 'Location: ' . ( ( $_POST['after'] ?? '' ) === 'place' ? '/admin/places/' . $place_id . '/edit' : '/admin/places/' . $place_id . '/menus/' . $menu_id ) );

            return;

          endif;

          $errors['form'][] = 'The menu couldn\'t be saved, so nothing was changed. If it has macrons or emoji, the menu tables may need converting to utf8mb4 (see the part 6 SQL).';

        endif;

        menu_render_form( $place, $menu, [ 'value' => $_POST, 'error' => $errors ] );

      });

      $router->post( '/(\d+)/delete', function( $place_id, $menu_id ) {

        global $database;

        $menu = $database->get( 'menu', [ 'menu_id', 'menu_name' ], [ 'menu_id' => $menu_id, 'place_id' => $place_id ] );

        if( !$menu ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

        if( menu_delete( (int) $menu_id ) ):

          flash_set( 'success', '\'' . $menu['menu_name'] . '\' has been deleted' );

        else:

          flash_set( 'error', 'The menu couldn\'t be deleted.' );

        endif;

        header( 'Location: /admin/places/' . $place_id . '/edit' );

      });

    });

    $router->mount( '/(\d+)/edit', function( ) use ( $router ) {

      $router->get( '/', function( $place_id ) {

        global $database;

        $toast = $_SESSION['flash'] ?? [];
        unset( $_SESSION['flash'] );

        $item = $database->get( 'place', '*', [ 'place_id' => $place_id ] );

        if( !$item ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        place_render_form( $item, [ 'value' => $item ], $toast );

      });

      $router->post( '/', function( $place_id ) {

        global $database;

        $item = $database->get( 'place', '*', [ 'place_id' => $place_id ] );

        if( !$item ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        [ $errors, $clean ] = place_validate( $_POST, (int) $place_id );

        if( !$errors ):

          [ $cuisine_ids, $cuisine_primary ] = place_cuisines_take( $clean );

          $result = $database->update( 'place', $clean, [ 'place_id' => $place_id ] );

          if( $result ):

            if( place_cuisines_save( (int) $place_id, $cuisine_ids, $cuisine_primary ) ):

              flash_set( 'success', 'Place has been updated' );

            else:

              flash_set( 'error', 'Place has been updated, but its cuisines could not be saved. Has the place_cuisine table been created?' );

            endif;

            place_redirect_after_save( (int) $place_id, $clean );

            return;

          endif;

          $errors['form'][] = 'The place could not be saved. Check the database connection and column character sets, then try again.';

        endif;

        place_render_form( $item, [ 'value' => $_POST, 'error' => $errors ] );

      });

    });

    $router->post( '/(\d+)/delete', function( $place_id ) {

      global $database;

      $place = $database->get( 'place', [ 'place_id', 'place_name' ], [ 'place_id' => $place_id ] );

      if( !$place ):

        header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

        return;

      endif;

      $menus = (int) $database->count( 'menu', [ 'place_id' => $place_id ] );

      if( $menus > 0 ):

        flash_set( 'error', 'This place has ' . $menus . ' menu(s), so it can\'t be deleted. Set it to Hidden instead, or remove the menus first.' );

        header( 'Location: /admin/places/' . $place_id . '/edit' );

        return;

      endif;

      // What members earned points for here, so those points can be taken back once the place is gone
      $review_ids = [ ];
      $image_ids = [ ];

      try {

        $review_ids = $database->select( 'place_review', 'review_id', [ 'place_id' => $place_id ] ) ?: [ ];
        $image_ids = $database->select( 'place_image', 'image_id', [ 'place_id' => $place_id ] ) ?: [ ];

      } catch( \Throwable $e ) { }

      $result = $database->delete( 'place', [ 'place_id' => $place_id ] );

      if( !$result || $result->rowCount( ) < 1 ):

        flash_set( 'error', 'The place couldn\'t be deleted because other records still point at it. Set it to Hidden instead.' );

        header( 'Location: /admin/places/' . $place_id . '/edit' );

        return;

      endif;

      place_images_cleanup( (int) $place_id );

      // Reviews, tips and photos of a deleted place go with it, and so do the points they earned
      try {

        $database->delete( 'place_review', [ 'place_id' => $place_id ] );
        $database->delete( 'place_image', [ 'place_id' => $place_id ] );

        if( function_exists( 'points_reverse' ) ):

          foreach( $review_ids as $id ): points_reverse( 'contribution', (int) $id ); endforeach;
          foreach( $image_ids as $id ): points_reverse( 'photo', (int) $id ); endforeach;

        endif;

      } catch( \Throwable $e ) { }

      flash_set( 'success', '\'' . $place['place_name'] . '\' has been deleted' );

      header( 'Location: /admin/places/' );

    });

    $router->get( '/add', function( ) {

      $toast = $_SESSION['flash'] ?? [];
      unset( $_SESSION['flash'] );

      $lookups = place_lookups( );

      $city_id = (int) ( $_GET['city'] ?? 0 ) ?: ( $lookups['cities'][0]['city_id'] ?? null );
      $suburb_id = (int) ( $_GET['suburb'] ?? 0 ) ?: null;

      place_render_form( null, [ 'value' => [
        'place_listing' => 'draft',
        'place_trading' => 'operational',
        'city_id' => $city_id,
        'suburb_id' => $suburb_id,
      ] ], $toast );

    });

    $router->post( '/add', function( ) {

      global $database;

      [ $errors, $clean ] = place_validate( $_POST );

      if( !$errors ):

        [ $cuisine_ids, $cuisine_primary ] = place_cuisines_take( $clean );

        $result = $database->insert( 'place', $clean );

        $place_id = (int) $database->id( );

        if( $result && $result->rowCount( ) && $place_id ):

          if( place_cuisines_save( $place_id, $cuisine_ids, $cuisine_primary ) ):

            flash_set( 'success', '\'' . $clean['place_name'] . '\' has been created' );

          else:

            flash_set( 'error', '\'' . $clean['place_name'] . '\' has been created, but its cuisines could not be saved. Has the place_cuisine table been created?' );

          endif;

          place_redirect_after_save( $place_id, $clean );

          return;

        endif;

        $errors['form'][] = 'The place could not be saved. Check the database connection and column character sets, then try again.';

      endif;

      place_render_form( null, [ 'value' => $_POST, 'error' => $errors ] );

    });

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [];
      unset( $_SESSION['flash'] );

      $lookups = place_lookups( );
      $options = $lookups['options'];

      // Input handling

      $per_page = 25;

      $sortable = [
        'name' => 'place.place_name',
        'city' => 'city.city_name',
        'suburb' => 'suburb.suburb_name',
        'listing' => 'place.place_listing',
        'trading' => 'place.place_trading',
        'newest' => 'place.place_id',
      ];

      $sort_key = $_GET['sort'] ?? 'name';

      if( !isset( $sortable[ $sort_key ] ) ): $sort_key = 'name'; endif;

      $dir = ( ( $_GET['dir'] ?? 'asc' ) === 'desc' ) ? 'DESC' : 'ASC';

      $page = max( 1, (int) ( $_GET['page'] ?? 1 ) );

      $filters = [
        'q' => trim( (string) ( $_GET['q'] ?? '' ) ),
        'city' => (int) ( $_GET['city'] ?? 0 ) ?: '',
        'suburb' => (int) ( $_GET['suburb'] ?? 0 ) ?: '',
        'listing' => isset( $options['listing'][ $_GET['listing'] ?? '' ] ) ? $_GET['listing'] : '',
        'trading' => isset( $options['trading'][ $_GET['trading'] ?? '' ] ) ? $_GET['trading'] : '',
        'cuisine' => (int) ( $_GET['cuisine'] ?? 0 ) ?: '',
        'missing' => in_array( $_GET['missing'] ?? '', [ 'coords', 'address', 'suburb', 'cuisine', 'photos', 'menus' ], true ) ? $_GET['missing'] : '',
      ];

      // A suburb filter only makes sense inside a city
      if( !$filters['city'] ): $filters['suburb'] = ''; endif;

      // Query

      $join = [
        '[>]suburb' => [ 'suburb_id' => 'suburb_id' ],
        '[>]city' => [ 'city_id' => 'city_id' ],
      ];

      $where = [];

      if( $filters['q'] !== '' ): $where['OR #q'] = [ 'place.place_name[~]' => $filters['q'], 'place.place_address[~]' => $filters['q'] ]; endif;
      if( $filters['city'] ): $where['place.city_id'] = $filters['city']; endif;
      if( $filters['suburb'] ): $where['place.suburb_id'] = $filters['suburb']; endif;
      if( $filters['listing'] ): $where['place.place_listing'] = $filters['listing']; endif;
      if( $filters['trading'] ): $where['place.place_trading'] = $filters['trading']; endif;

      if( $filters['cuisine'] ):

        $with_cuisine = $database->select( 'place_cuisine', 'place_id', [ 'category_id' => $filters['cuisine'] ] ) ?: [];

        $where['place.place_id'] = $with_cuisine ?: [ 0 ];

      endif;

      if( $filters['missing'] === 'cuisine' ):

        $has_cuisine = $database->select( 'place_cuisine', 'place_id' ) ?: [];

        if( $has_cuisine ): $where['place.place_id[!]'] = array_values( array_unique( array_map( 'intval', $has_cuisine ) ) ); endif;

      endif;

      if( $filters['missing'] === 'menus' ):

        $has_menus = $database->select( 'menu', 'place_id' ) ?: [];

        if( $has_menus ): $where['place.place_id[!]'] = array_values( array_unique( array_map( 'intval', $has_menus ) ) ); endif;

      endif;

      if( $filters['missing'] === 'photos' ):

        $has_photos = $database->select( 'place_image', 'place_id' ) ?: [];

        if( $has_photos ): $where['place.place_id[!]'] = array_values( array_unique( array_map( 'intval', $has_photos ) ) ); endif;

      endif;

      if( $filters['missing'] === 'coords' ): $where['OR #coords'] = [ 'place.lat' => null, 'place.long' => null ]; endif;
      if( $filters['missing'] === 'address' ): $where['place.place_address'] = null; endif;
      if( $filters['missing'] === 'suburb' ): $where['place.suburb_id'] = null; endif;

      $total = (int) $database->count( 'place', $join, 'place.place_id', $where );
      $total_pages = max( 1, (int) ceil( $total / $per_page ) );
      $page = min( $page, $total_pages );

      $data = $database->select( 'place', $join, [
        'place.place_id', 'place.place_name', 'place.place_slug', 'place.place_listing', 'place.place_trading',
        'place.place_address', 'place.lat', 'place.long',
        'city.city_name', 'city.city_slug', 'suburb.suburb_name', 'suburb.suburb_slug',
      ], $where + [
        'ORDER' => [ $sortable[ $sort_key ] => $dir ],
        'LIMIT' => [ ( $page - 1 ) * $per_page, $per_page ],
      ] ) ?: [];

      // Cuisine names for the rows on this page (main first)
      $cuisine_names = place_cuisine_names( array_column( $data, 'place_id' ) );

      $data = array_map( function( $row ) use ( $cuisine_names ) { return $row + [ 'cuisines' => $cuisine_names[ (int) $row['place_id'] ] ?? '' ]; }, $data );

      // Links that keep the current filters

      $base_query = array_filter( $filters, function( $v ) { return $v !== '' && $v !== null; } );

      $url = function( array $extra ) use ( $base_query, $sort_key, $dir ) {

        return '?' . http_build_query( $extra + [ 'sort' => $sort_key, 'dir' => strtolower( $dir ) ] + $base_query );

      };

      $sorts = [];

      foreach( array_keys( $sortable ) as $key ):

        $active = $key === $sort_key;

        $sorts[$key] = [
          'url' => $url( [ 'sort' => $key, 'dir' => ( $active && $dir === 'ASC' ) ? 'desc' : 'asc', 'page' => 1 ] ),
          'arrow' => $active ? ( $dir === 'ASC' ? ' &#9650;' : ' &#9660;' ) : '',
        ];

      endforeach;

      $pages = [];

      foreach( range( max( 1, $page - 3 ), min( $total_pages, $page + 3 ) ) as $n ):

        $pages[] = [ 'n' => $n, 'url' => $url( [ 'page' => $n ] ), 'current' => $n === $page ];

      endforeach;

      $pagination = [
        'page' => $page,
        'total_pages' => $total_pages,
        'total' => $total,
        'prev' => $page > 1 ? $url( [ 'page' => $page - 1 ] ) : null,
        'next' => $page < $total_pages ? $url( [ 'page' => $page + 1 ] ) : null,
        'pages' => $pages,
      ];

      // Status chips

      $counts = [ 'listing' => [], 'all' => (int) $database->count( 'place' ) ];

      foreach( array_keys( $options['listing'] ) as $status ):

        $counts['listing'][$status] = (int) $database->count( 'place', [ 'place_listing' => $status ] );

      endforeach;

      $counts['no_coords'] = (int) $database->count( 'place', [ 'OR' => [ 'lat' => null, 'long' => null ] ] );

      $filter_suburbs = $filters['city'] ? array_values( array_filter( $lookups['suburbs'], function( $s ) use ( $filters ) { return $s['city_id'] == $filters['city']; } ) ) : [];

      echo $template->render( 'admin/places/homepage.twig', $lookups + compact( 'data', 'filters', 'filter_suburbs', 'sorts', 'pagination', 'counts', 'toast' ) );

    });

  });

  // Admin: reviews ---------------------------------------------------------------

  $router->mount( '/admin/reviews', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [];
      unset( $_SESSION['flash'] );

      $limits = review_limits( );
      $statuses = review_statuses( );
      $types = review_types( );

      $page = max( 1, (int) ( $_GET['page'] ?? 1 ) );

      $filters = [
        'q' => trim( (string) ( $_GET['q'] ?? '' ) ),
        'status' => isset( $statuses[ $_GET['status'] ?? '' ] ) ? $_GET['status'] : '',
        'type' => isset( $types[ $_GET['type'] ?? '' ] ) ? $_GET['type'] : '',
        'place' => (int) ( $_GET['place'] ?? 0 ) ?: '',
      ];

      $where = [];

      if( $filters['status'] ): $where['place_review.review_status'] = $filters['status']; endif;
      if( $filters['type'] ): $where['place_review.review_type'] = $filters['type']; endif;
      if( $filters['place'] ): $where['place_review.place_id'] = $filters['place']; endif;

      if( $filters['q'] !== '' ):

        $where['OR'] = [ 'user.user_username[~]' => $filters['q'], 'place_review.review_body[~]' => $filters['q'], 'place.place_name[~]' => $filters['q'] ];

      endif;

      $join = [ '[>]place' => [ 'place_id' => 'place_id' ], '[>]user' => [ 'user_id' => 'user_id' ] ];

      $data = [];
      $total = 0;
      $counts = [ 'all' => 0, 'status' => array_fill_keys( array_keys( $statuses ), 0 ) ];
      $missing_table = false;
      $place_name = '';

      try {

        $total = (int) $database->count( 'place_review', $join, 'place_review.review_id', $where );
        $total_pages = max( 1, (int) ceil( $total / $limits['per_page'] ) );
        $page = min( $page, $total_pages );

        $data = $database->select( 'place_review', $join, [ 'place_review.review_id', 'place_review.place_id', 'place_review.review_type', 'place_review.review_rating', 'place_review.review_body', 'place_review.review_status', 'place_review.review_created', 'place.place_name', 'user.user_username(review_author)', 'user.user_deleted' ], $where + [ 'ORDER' => [ 'place_review.review_created' => 'DESC', 'place_review.review_id' => 'DESC' ], 'LIMIT' => [ ( $page - 1 ) * $limits['per_page'], $limits['per_page'] ] ] ) ?: [];

        foreach( $statuses as $s => $label ):

          $counts['status'][$s] = (int) $database->count( 'place_review', [ 'review_status' => $s ] );
          $counts['all'] += $counts['status'][$s];

        endforeach;

        if( $filters['place'] ): $place_name = (string) $database->get( 'place', 'place_name', [ 'place_id' => $filters['place'] ] ); endif;

      } catch( \Throwable $e ) {

        $missing_table = true;
        $total_pages = 1;

      }

      foreach( $data as &$row ):

        $row['excerpt'] = $row['review_body'] === null ? '' : ( mb_strlen( $row['review_body'] ) > 140 ? mb_substr( $row['review_body'], 0, 140 ) . '...' : $row['review_body'] );

      endforeach;

      unset( $row );

      $base_query = array_filter( $filters, function( $v ) { return $v !== '' && $v !== null; } );

      $url = function( array $extra ) use ( $base_query ) {

        return '?' . http_build_query( $extra + $base_query );

      };

      $pages = [];

      foreach( range( max( 1, $page - 3 ), min( $total_pages, $page + 3 ) ) as $n ):

        $pages[] = [ 'n' => $n, 'url' => $url( [ 'page' => $n ] ), 'current' => $n === $page ];

      endforeach;

      $pagination = [
        'page' => $page,
        'total_pages' => $total_pages,
        'total' => $total,
        'prev' => $page > 1 ? $url( [ 'page' => $page - 1 ] ) : null,
        'next' => $page < $total_pages ? $url( [ 'page' => $page + 1 ] ) : null,
        'pages' => $pages,
      ];

      $params = place_rating_params( );
      $return = $_SERVER['REQUEST_URI'] ?? '/admin/reviews/';

      echo $template->render( 'admin/reviews/homepage.twig', compact( 'data', 'filters', 'pagination', 'counts', 'toast', 'statuses', 'types', 'missing_table', 'place_name', 'params', 'return' ) );

    });

    $router->get( '/(\d+)/edit', function( $id ) {

      global $database;

      $toast = $_SESSION['flash'] ?? [];
      unset( $_SESSION['flash'] );

      $review = $database->get( 'place_review', '*', [ 'review_id' => $id ] );

      if( !$review ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

      $value = $review + [ 'review_written_on' => date( 'Y-m-d', (int) $review['review_created'] ) ];

      review_render_form( $review, [ 'value' => $value ], $toast );

    });

    $router->post( '/(\d+)/edit', function( $id ) {

      global $database;

      $review = $database->get( 'place_review', '*', [ 'review_id' => $id ] );

      if( !$review ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

      [ $errors, $clean ] = review_validate( $_POST, $review );

      if( !$errors ):

        $clean['review_updated'] = time( );

        try {

          $database->update( 'place_review', $clean, [ 'review_id' => $id ] );

          $saved = true;

        } catch( \Throwable $e ) {

          $saved = false;

        }

        if( $saved ):

          // Both places if it was moved from one to another
          place_ratings_recalculate( (int) $clean['place_id'] );

          points_sync_review( (int) $id );

          if( function_exists( 'notify_review_published' ) ): notify_review_published( (int) $id, $review['review_status'] ); endif;

          if( (int) $review['place_id'] !== (int) $clean['place_id'] ): place_ratings_recalculate( (int) $review['place_id'] ); endif;

          flash_set( 'success', 'Saved' );

          header( 'Location: /admin/reviews/' . $id . '/edit' );

          return;

        endif;

        $errors['form'][] = 'It couldn\'t be saved, so nothing was changed.';

      endif;

      review_render_form( $review, [ 'value' => $_POST, 'error' => $errors ] );

    });

    // Quick status change from the list: only local return paths are followed
    $router->post( '/(\d+)/status', function( $id ) {

      global $database;

      $review = $database->get( 'place_review', '*', [ 'review_id' => $id ] );

      if( !$review ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

      $status = (string) ( $_POST['review_status'] ?? '' );

      if( isset( review_statuses( )[$status] ) ):

        $database->update( 'place_review', [ 'review_status' => $status, 'review_updated' => time( ) ], [ 'review_id' => $id ] );

        place_ratings_recalculate( (int) $review['place_id'] );

        points_sync_review( (int) $id );

        if( function_exists( 'notify_review_published' ) ): notify_review_published( (int) $id, $review['review_status'] ); endif;

        flash_set( 'success', 'Marked ' . strtolower( review_statuses( )[$status] ) );

      else:

        flash_set( 'error', 'That isn\'t a valid status.' );

      endif;

      $back = (string) ( $_POST['return'] ?? '' );

      header( 'Location: ' . ( preg_match( '#^/admin/reviews/(\?[^\r\n]*)?$#', $back ) ? $back : '/admin/reviews/' ) );

    });

    $router->post( '/(\d+)/delete', function( $id ) {

      global $database;

      $review = $database->get( 'place_review', '*', [ 'review_id' => $id ] );

      if( !$review ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

      $database->delete( 'place_review', [ 'review_id' => $id ] );

      place_ratings_recalculate( (int) $review['place_id'] );

      points_sync_review( (int) $id );

      flash_set( 'success', 'Deleted' );

      header( 'Location: /admin/reviews/' );

    });

    $router->post( '/recalculate', function( ) {

      try {

        $result = place_ratings_recalculate( );

        flash_set( 'success', 'Ratings recalculated from ' . $result['reviews'] . ' review' . ( $result['reviews'] === 1 ? '' : 's' ) . '; ' . $result['places'] . ' place' . ( $result['places'] === 1 ? '' : 's' ) . ' changed' );

      } catch( \Throwable $e ) {

        flash_set( 'error', 'The ratings couldn\'t be recalculated. Has the part 7 SQL been applied?' );

      }

      header( 'Location: /admin/reviews/' );

    });

  });

  // Public: reviews and tips from logged-in accounts ----------------------------

  $router->post( '/place/(\d+)/feedback', function( $place_id ) {

    global $database;

    $place_id = (int) $place_id;
    $path = review_place_path( $place_id );

    if( !$path ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    if( !review_csrf_ok( ) ):

      $_SESSION['review_notice'] = [ 'type' => 'error', 'message' => 'Your session expired, so that wasn\'t sent. Please try again.' ];
      header( 'Location: ' . $path . '#review-form' );

      return;

    endif;

    [ $errors, $clean ] = review_submit_validate( $_POST, $account, $place_id );

    if( $errors ):

      // Back to the place page with what they typed, so nothing is lost
      $_SESSION['review_form'] = [ 'value' => array_intersect_key( $_POST, array_flip( [ 'review_type', 'review_rating', 'review_body', 'review_visited_on' ] ) ), 'error' => $errors ];
      header( 'Location: ' . $path . '#review-form' );

      return;

    endif;

    try {

      $database->insert( 'place_review', $clean );

      $_SESSION['review_notice'] = [ 'type' => 'success', 'message' => 'Thanks! Your ' . ( $clean['review_type'] === 'tip' ? 'tip' : 'review' ) . ' will appear once it has been approved.' ];

      if( function_exists( 'notify_admin_waiting' ) ): notify_admin_waiting( 'A new ' . ( $clean['review_type'] === 'tip' ? 'tip' : 'review' ) ); endif;

    } catch( \Throwable $e ) {

      $_SESSION['review_form'] = [ 'value' => array_intersect_key( $_POST, array_flip( [ 'review_type', 'review_rating', 'review_body', 'review_visited_on' ] ) ), 'error' => [ 'form' => [ 'That couldn\'t be saved. If your text has emoji or special characters, please try without them.' ] ] ];

    }

    header( 'Location: ' . $path . '#review-form' );

  });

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

  // My reviews: see status, delete your own
  $router->get( '/account/reviews', function( ) {

    global $template;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    $notice = $_SESSION['review_notice'] ?? null;
    unset( $_SESSION['review_notice'] );

    echo $template->render( 'account/reviews.twig', [ 'items' => review_account_list( $account['id'] ), 'photos' => function_exists( 'photo_my_list' ) ? photo_my_list( $account['id'] ) : [ ], 'photo_statuses' => place_image_statuses( ), 'notice' => $notice, 'csrf' => review_csrf( ), 'statuses' => review_statuses( ), 'types' => review_types( ) ] );

  });

  $router->post( '/account/reviews/(\d+)/delete', function( $id ) {

    global $database;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    if( !review_csrf_ok( ) ):

      $_SESSION['review_notice'] = [ 'type' => 'error', 'message' => 'Your session expired, so nothing was deleted. Please try again.' ];

    else:

      $review = $database->get( 'place_review', [ 'review_id', 'place_id' ], [ 'review_id' => $id, 'user_id' => $account['id'] ] );

      if( $review ):

        $database->delete( 'place_review', [ 'review_id' => $review['review_id'] ] );

        place_ratings_recalculate( (int) $review['place_id'] );

        points_sync_review( (int) $review['review_id'] );

        $_SESSION['review_notice'] = [ 'type' => 'success', 'message' => 'Deleted.' ];

      endif;

    endif;

    header( 'Location: /account/reviews' );

  });

  // Nightly job: set place.cron_key in your config file, then have cPanel cron run
  //   curl -s "https://sandwichboard.co.nz/cron/place-ratings?key=YOUR_KEY"
  // Anything else gets a 404 so the URL isn't discoverable.
  $router->get( '/cron/place-ratings', function( ) {

    global $config;

    $key = (string) $config->get( 'place.cron_key', '' );

    if( $key === '' || !hash_equals( $key, (string) ( $_GET['key'] ?? '' ) ) ):

      header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

      return;

    endif;

    header( 'Content-Type: text/plain' );

    try {

      $result = place_ratings_recalculate( );

      echo 'ok places=' . $result['places'] . ' reviews=' . $result['reviews'] . "\n";

    } catch( \Throwable $e ) {

      http_response_code( 500 );

      echo "failed\n";

    }

  });

  // API: address / coordinate lookup (used by the place admin form) -----------

  $router->mount( '/api/admin/places', function( ) use ( $router ) {

    // Photos ------------------------------------------------------------------
    // JSON in, JSON out. Each call changes one thing, so the form's own Save button isn't involved.

    $router->mount( '/images', function( ) use ( $router ) {

      $json_fail = function( int $code, string $message, string $field = 'image' ) {

        http_response_code( $code );

        echo json_encode( [ 'success' => false, 'errors' => [ $field => [ $message ] ] ] );

      };

      $router->post( '/upload', function( ) use ( $json_fail ) {

        global $database;

        header( 'Content-Type: application/json' );

        $limits = place_image_limits( );

        // Over post_max_size PHP throws the whole request away, so nothing arrives at all
        if( empty( $_POST ) && empty( $_FILES ) && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0 ):

          return $json_fail( 422, 'That file is bigger than this server allows (post_max_size is ' . ini_get( 'post_max_size' ) . ').' );

        endif;

        $place_id = (int) ( $_POST['item_id'] ?? 0 );
        $file = $_FILES['image'] ?? null;
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if( !$place_id || !$database->has( 'place', [ 'place_id' => $place_id ] ) ) return $json_fail( 404, 'Place not found.' );

        if( $error !== UPLOAD_ERR_OK ):

          if( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ):

            return $json_fail( 422, 'That file is bigger than this server allows (upload_max_filesize is ' . ini_get( 'upload_max_filesize' ) . ').' );

          endif;

          return $json_fail( 422, 'There was a problem receiving the file.' );

        endif;

        if( $file['size'] > $limits['max_mb'] * 1024 * 1024 ) return $json_fail( 422, 'Photos must be ' . $limits['max_mb'] . 'MB or smaller.' );

        $types = [ 'image/jpeg' => 'jpg', 'image/png' => 'png' ];

        if( function_exists( 'imagewebp' ) ): $types['image/webp'] = 'webp'; endif;

        $mime = (string) mime_content_type( $file['tmp_name'] );

        if( !isset( $types[$mime] ) ) return $json_fail( 422, 'Please choose a JPG, PNG' . ( isset( $types['image/webp'] ) ? ' or WebP' : '' ) . ' image.' );

        try {

          $existing = (int) $database->count( 'place_image', [ 'place_id' => $place_id ] );

        } catch( \Throwable $e ) {

          return $json_fail( 500, 'Photos can\'t be saved yet. Has the place_image table been created?' );

        }

        if( $existing >= $limits['max_images'] ):

          return $json_fail( 422, 'A place can have up to ' . $limits['max_images'] . ' photos. Delete one first.' );

        endif;

        $dir = place_upload_dir( $place_id );
        $filename = bin2hex( random_bytes( 8 ) ) . '.' . $types[$mime];

        if( ( !is_dir( $dir . 'thumb/' ) && !@mkdir( $dir . 'thumb/', 0755, true ) ) ):

          return $json_fail( 500, 'Could not create the upload folder.' );

        endif;

        $result = place_image_process( $file['tmp_name'], $mime, $dir . $filename, $dir . 'thumb/' . $filename );

        if( is_string( $result ) ) return $json_fail( 422, $result );

        try {

          $database->insert( 'place_image', [
            'place_id' => $place_id,
            'image_path' => place_upload_url( $place_id ) . $filename,
            'image_thumb' => place_upload_url( $place_id ) . 'thumb/' . $filename,
            'image_name' => mb_substr( basename( str_replace( '\\', '/', (string) $file['name'] ) ), 0, 255 ),
            'image_size' => (int) filesize( $dir . $filename ),
            'image_width' => $result[0],
            'image_height' => $result[1],
            'image_kind' => 'other',
            'image_cover' => 0,
            'image_sort' => (int) $database->max( 'place_image', 'image_sort', [ 'place_id' => $place_id ] ) + 1,
            'image_status' => 'published',
            'image_created' => time( ),
          ] );

          $image_id = (int) $database->id( );

        } catch( \Throwable $e ) {

          $image_id = 0;

        }

        $row = $image_id ? $database->get( 'place_image', '*', [ 'image_id' => $image_id ] ) : null;

        if( !$row ):

          @unlink( $dir . $filename );
          @unlink( $dir . 'thumb/' . $filename );

          return $json_fail( 500, 'The photo could not be saved. Has the place_image table been created?' );

        endif;

        echo json_encode( [ 'success' => true, 'image' => place_image_view( $row ) ] );

      });

      // Edits one photo's details: any of kind, alt, caption, credit, status
      $router->post( '/update', function( ) use ( $json_fail ) {

        global $database;

        header( 'Content-Type: application/json' );

        $row = $database->get( 'place_image', '*', [ 'image_id' => (int) ( $_POST['image_id'] ?? 0 ) ] );

        if( !$row ) return $json_fail( 404, 'Photo not found.', 'image_id' );

        $changes = [];
        $errors = [];

        foreach( [ 'alt' => 'image_alt', 'caption' => 'image_caption', 'credit' => 'image_credit' ] as $field => $column ):

          if( !array_key_exists( $field, $_POST ) ) continue;

          // A member's photo is always credited to the member
          if( $column === 'image_credit' && !empty( $row['image_user_id'] ) ) continue;

          $value = trim( (string) $_POST[$field] );

          if( mb_strlen( $value ) > 255 ):

            $errors[$field] = ucfirst( $field ) . ' must be 255 characters or fewer.';

          else:

            $changes[$column] = $value === '' ? null : $value;

          endif;

        endforeach;

        if( array_key_exists( 'kind', $_POST ) ):

          if( isset( place_image_kinds( )[ $_POST['kind'] ] ) ): $changes['image_kind'] = $_POST['kind']; else: $errors['kind'] = 'Unknown photo type.'; endif;

        endif;

        if( array_key_exists( 'status', $_POST ) ):

          if( isset( place_image_statuses( )[ $_POST['status'] ] ) ):

            $changes['image_status'] = $_POST['status'];

            // Only a published photo can be the cover
            if( $_POST['status'] !== 'published' ): $changes['image_cover'] = 0; endif;

          else:

            $errors['status'] = 'Unknown status.';

          endif;

        endif;

        if( $errors ):

          http_response_code( 422 );

          echo json_encode( [ 'success' => false, 'errors' => array_map( function( $message ) { return [ $message ]; }, $errors ) ] );

          return;

        endif;

        if( $changes ): $database->update( 'place_image', $changes, [ 'image_id' => $row['image_id'] ] ); endif;

        if( isset( $changes['image_status'] ) && function_exists( 'points_sync_image' ) ): points_sync_image( (int) $row['image_id'] ); endif;

        if( isset( $changes['image_status'] ) && function_exists( 'notify_photo_published' ) ): notify_photo_published( (int) $row['image_id'], $row['image_status'] ); endif;

        echo json_encode( [ 'success' => true, 'image' => place_image_view( $database->get( 'place_image', '*', [ 'image_id' => $row['image_id'] ] ) ) ] );

      });

      $router->post( '/cover', function( ) use ( $json_fail ) {

        global $database;

        header( 'Content-Type: application/json' );

        $row = $database->get( 'place_image', '*', [ 'image_id' => (int) ( $_POST['image_id'] ?? 0 ) ] );

        if( !$row ) return $json_fail( 404, 'Photo not found.', 'image_id' );

        if( $row['image_status'] !== 'published' ) return $json_fail( 422, 'Only a published photo can be the cover.', 'image_id' );

        $database->update( 'place_image', [ 'image_cover' => 0 ], [ 'place_id' => $row['place_id'] ] );
        $database->update( 'place_image', [ 'image_cover' => 1 ], [ 'image_id' => $row['image_id'] ] );

        echo json_encode( [ 'success' => true, 'id' => (int) $row['image_id'] ] );

      });

      // ids[] is the new order. Photos left out keep their relative order after the ones listed.
      $router->post( '/reorder', function( ) use ( $json_fail ) {

        global $database;

        header( 'Content-Type: application/json' );

        $place_id = (int) ( $_POST['place_id'] ?? 0 );
        $ids = [];

        foreach( (array) ( $_POST['ids'] ?? [] ) as $id ):

          if( is_scalar( $id ) && ctype_digit( (string) $id ) ): $ids[ (int) $id ] = (int) $id; endif;

        endforeach;

        $existing = array_map( 'intval', $database->select( 'place_image', 'image_id', [ 'place_id' => $place_id, 'ORDER' => [ 'image_sort' => 'ASC', 'image_id' => 'ASC' ] ] ) ?: [] );

        if( !$existing ) return $json_fail( 404, 'No photos found for this place.', 'ids' );

        if( array_diff( $ids, $existing ) ) return $json_fail( 422, 'One of those photos doesn\'t belong to this place.', 'ids' );

        $order = array_merge( array_values( $ids ), array_values( array_diff( $existing, $ids ) ) );

        foreach( $order as $position => $id ):

          $database->update( 'place_image', [ 'image_sort' => $position + 1 ], [ 'image_id' => $id ] );

        endforeach;

        echo json_encode( [ 'success' => true, 'ids' => $order ] );

      });

      $router->post( '/delete', function( ) use ( $json_fail ) {

        global $database;

        header( 'Content-Type: application/json' );

        $row = $database->get( 'place_image', '*', [ 'image_id' => (int) ( $_POST['image_id'] ?? 0 ) ] );

        if( !$row ) return $json_fail( 404, 'Photo not found.', 'image_id' );

        $database->delete( 'place_image', [ 'image_id' => $row['image_id'] ] );

        place_image_unlink( (int) $row['place_id'], $row );

        if( function_exists( 'points_sync_image' ) ): points_sync_image( (int) $row['image_id'] ); endif;

        echo json_encode( [ 'success' => true, 'id' => (int) $row['image_id'] ] );

      });

    });

    // Place picker for the "moved to" field: [ { id, label } ]
    $router->get( '/search', function( ) {

      global $database;

      header( 'Content-Type: application/json' );

      $q = trim( (string) ( $_GET['q'] ?? '' ) );
      $exclude = (int) ( $_GET['exclude'] ?? 0 );

      if( mb_strlen( $q ) < 2 ):

        echo '[]';

        return;

      endif;

      $where = [ 'place.place_name[~]' => $q, 'ORDER' => [ 'place.place_name' => 'ASC' ], 'LIMIT' => 10 ];

      if( $exclude ): $where['place.place_id[!]'] = $exclude; endif;

      $rows = $database->select( 'place', [ '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], [ 'place.place_id(id)', 'place.place_name', 'suburb.suburb_name', 'city.city_name' ], $where ) ?: [];

      echo json_encode( place_option_labels( $rows ) );

    });

    $router->get( '/geocode', function( ) {

      global $database;

      header( 'Content-Type: application/json' );

      $q = trim( (string) ( $_GET['q'] ?? '' ) );

      if( mb_strlen( $q ) < 3 ):

        http_response_code( 422 );

        echo json_encode( [ 'success' => false, 'error' => 'Type at least 3 characters.' ] );

        return;

      endif;

      // Bias towards the selected city unless the query already names it
      $city_id = (int) ( $_GET['city_id'] ?? 0 );

      if( $city_id ):

        $city = $database->get( 'city', [ 'city_name' ], [ 'city_id' => $city_id ] );

        if( $city && stripos( $q, $city['city_name'] ) === false ): $q .= ', ' . $city['city_name']; endif;

      endif;

      $found = place_nominatim( 'search', [ 'q' => $q, 'countrycodes' => 'nz', 'limit' => 6 ] );

      if( $found === null ):

        http_response_code( 502 );

        echo json_encode( [ 'success' => false, 'error' => place_geocoding_contact( ) === '' ? 'Address lookup isn\'t set up yet: add geocoding.contact_email to config.json.' : 'The address lookup service didn\'t respond. Try again in a moment.' ] );

        return;

      endif;

      echo json_encode( [ 'success' => true, 'results' => array_map( 'place_geo_shape', $found ) ] );

    });

    $router->get( '/reverse', function( ) {

      header( 'Content-Type: application/json' );

      $lat = $_GET['lat'] ?? null;
      $lon = $_GET['lon'] ?? null;

      if( !is_numeric( $lat ) || !is_numeric( $lon ) ):

        http_response_code( 422 );

        echo json_encode( [ 'success' => false, 'error' => 'Invalid coordinates.' ] );

        return;

      endif;

      $found = place_nominatim( 'reverse', [ 'lat' => round( (float) $lat, 5 ), 'lon' => round( (float) $lon, 5 ), 'zoom' => 18 ] );

      if( $found === null ):

        http_response_code( 502 );

        echo json_encode( [ 'success' => false, 'error' => place_geocoding_contact( ) === '' ? 'Address lookup isn\'t set up yet: add geocoding.contact_email to config.json.' : 'The address lookup service didn\'t respond.' ] );

        return;

      endif;

      if( isset( $found['error'] ) ):

        echo json_encode( [ 'success' => false, 'error' => 'No address found at that spot.' ] );

        return;

      endif;

      echo json_encode( [ 'success' => true, 'result' => place_geo_shape( $found ) ] );

    });

  });

  // ===========================================================================
  // Public
  // ===========================================================================

  function render_city( $city ) {

    global $database, $template;

    // Input handling

    $per_page = 15;

    // Whitelist

    $sortable = [
      'name' => 'place.place_name',
      'suburb' => 'suburb.suburb_name',
      'newest' => 'place.place_id',
    ];

    $sort_key = $_GET['sort'] ?? 'name';

    if( !isset( $sortable[ $sort_key ] ) ):

      $sort_key = 'name';

    endif;

    $dir = ( ( $_GET['dir'] ?? 'asc' ) === 'desc' ) ? 'DESC' : 'ASC';

    $page = max( 1, (int) ( $_GET['page'] ?? 1 ) );

    // Query

    $join  = [
      '[>]suburb' => [ 'suburb_id' => 'suburb_id' ],
      '[>]city' => [ 'city_id' => 'city_id' ],
    ];

    $where = [ 'place.city_id' => $city['city_id'], 'place.place_listing' => 'published' ];

    $total = $database->count( 'place', $join, 'place.place_id', $where );
    $total_pages = max( 1, (int) ceil( $total / $per_page ) );
    $page = min( $page, $total_pages );

    $places = $database->select( 'place', $join, '*', $where + [ 'ORDER' => [ $sortable[ $sort_key ] => $dir ], 'LIMIT' => [ ( $page - 1 ) * $per_page, $per_page ], ] );

    $pagination = [
      'page' => $page,
      'total_pages' => $total_pages,
      'total' => $total,
      'sort' => $sort_key,
      'dir' => strtolower( $dir ),
    ];

    echo $template->render( 'sandwichboard/city.twig', compact( 'city', 'places', 'pagination' ) );

  }

  function render_suburb( $suburb ) {

    global $database, $template;

    // Input handling

    $per_page = 15;

    // Whitelist

    $sortable = [
      'name' => 'place.place_name',
      'newest' => 'place.place_id',
    ];

    $sort_key = $_GET['sort'] ?? 'name';

    if( !isset( $sortable[ $sort_key ] ) ):

      $sort_key = 'name';

    endif;

    $dir = ( ( $_GET['dir'] ?? 'asc' ) === 'desc' ) ? 'DESC' : 'ASC';

    $page = max( 1, (int) ( $_GET['page'] ?? 1 ) );

    // Query

    $join  = [
      '[>]suburb' => [ 'suburb_id' => 'suburb_id' ],
      '[>]city' => [ 'city_id' => 'city_id' ],
    ];

    $where = [ 'place.suburb_id' => $suburb['suburb_id'], 'place.place_listing' => 'published' ];

    $total = $database->count( 'place', $join, 'place.place_id', $where );
    $total_pages = max( 1, (int) ceil( $total / $per_page ) );
    $page = min( $page, $total_pages );

    $places = $database->select( 'place', $join, '*', $where + [ 'ORDER' => [ $sortable[ $sort_key ] => $dir ], 'LIMIT' => [ ( $page - 1 ) * $per_page, $per_page ], ] );

    $pagination = [
      'page' => $page,
      'total_pages' => $total_pages,
      'total' => $total,
      'sort' => $sort_key,
      'dir' => strtolower( $dir ),
    ];

    echo $template->render( 'sandwichboard/suburb.twig', compact( 'suburb', 'places', 'pagination' ) );

  }

  function render_place( $place ) {

    global $config, $database, $template;

    $recombee = new \Recombee\RecommApi\Client( $config->get( 'recombee.api' ), $config->get( 'recombee.token' ), [ 'region' => 'ap-se' ] );

    if( !empty( $_GET['similar'] ) && user( ) ):

      $user = user( );

      $recombee->send(new \Recombee\RecommApi\Requests\AddDetailView( $user['key'], $place['place_id'], [ 'recommId' => $_GET['similar'], 'cascadeCreate' => true, ] ) );

    endif;

    // Only published menus are public
    $menus = $database->select( 'menu', '*', [ 'place_id' => $place['place_id'], 'menu_status' => 'published', 'ORDER' => [ 'menu_name' => 'ASC' ] ] );

    if ( $menus ):

      // One query per level; Medoo turns an array value into an IN (...) clause
      $sections = $database->select( 'menu_section', '*', [ 'menu_id' => array_column( $menus, 'menu_id' ), 'ORDER' => [ 'section_sort' => 'ASC', 'section_id' => 'ASC' ] ] );

      $items = $sections ? $database->select( 'menu_item', '*', [ 'section_id' => array_column( $sections, 'section_id' ), 'ORDER' => [ 'item_sort' => 'ASC', 'item_id' => 'ASC' ] ] ) : [];

      // Each item's dish type name (Chicken Burger...) when it has one
      $dish_ids = array_values( array_unique( array_filter( array_column( $items, 'dish_id' ) ) ) );
      $dish_names = $dish_ids ? array_column( $database->select( 'dish_type', [ 'dish_id', 'dish_name' ], [ 'dish_id' => $dish_ids ] ) ?: [], 'dish_name', 'dish_id' ) : [];

      $items = array_map( function( $item ) use ( $dish_names ) { return $item + [ 'dish_name' => $dish_names[ $item['dish_id'] ] ?? null ]; }, $items );

      // Group children under their parent id
      $items_by_section = [];
      foreach( $items as $item ):

        $items_by_section[ $item['section_id'] ][] = $item;

      endforeach;

      $sections_by_menu = [];

      foreach( $sections as $section ):

        $section['items'] = $items_by_section[ $section['section_id'] ] ?? [];
        $sections_by_menu[ $section['menu_id'] ][] = $section;

      endforeach;

      foreach( $menus as &$menu ):

          $menu['sections'] = $sections_by_menu[ $menu['menu_id'] ] ?? [];

      endforeach;

      unset( $menu );

    endif;

    // Trading status drives what the page shows: hours and ordering links only while the place is trading
    $status = $place['place_trading'] ?? 'unknown';
    $trading_now = in_array( $status, [ 'operational', 'unknown' ], true );

    $hours = null;
    $links = [];

    $hours = $trading_now ? place_hours_view( $place['place_hours'] ?? null, $status === 'operational' ) : null;
    $links = place_links_view( $place['place_links'] ?? null, $trading_now );

    $cuisines = place_cuisines_for( (int) $place['place_id'] );
    $images = place_images_for( (int) $place['place_id'], true );

    // Star rating shows only once the nightly job has stored one (3+ published reviews)
    $feedback = place_reviews_public( (int) $place['place_id'] );
    $reviews = $feedback['reviews'];
    $tips = $feedback['tips'];
    $rating = ( $place['place_rating'] ?? null ) === null ? null : [ 'value' => round( (float) $place['place_rating'], 1 ), 'count' => (int) $place['place_rating_count'] ];

    // Submit form state: signed-in account, what they typed if it bounced, and a one-off notice
    $account = review_account( );
    $bounced = $_SESSION['review_form'] ?? null;
    $notice = $_SESSION['review_notice'] ?? null;
    unset( $_SESSION['review_form'], $_SESSION['review_notice'] );

    $mine = $account ? review_my_feedback( (int) $place['place_id'], $account['id'] ) : [ 'reviewed' => false, 'tips_left' => review_submit_limits( )['tips_per_place'] ];

    $review_form = [
      'account' => (bool) $account,
      'username' => $account['username'] ?? null,
      'csrf' => $account ? review_csrf( ) : '',
      'value' => $bounced['value'] ?? [ 'review_type' => $mine['reviewed'] ? 'tip' : 'review' ],
      'error' => $bounced['error'] ?? [],
      'reviewed' => $mine['reviewed'],
      'tips_left' => $mine['tips_left'],
      'limits' => review_limits( ),
      'submit_limits' => review_submit_limits( ),
    ];

    $moved_to = null;

    if( $status === 'moved' && !empty( $place['place_moved_to'] ) ):

      $target = $database->get( 'place', [ '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], [ 'place.place_name', 'place.place_slug', 'suburb.suburb_slug', 'city.city_slug' ], [ 'place.place_id' => $place['place_moved_to'], 'place.place_listing' => 'published' ] );

      if( $target ):

        $moved_to = [ 'name' => $target['place_name'], 'url' => '/' . implode( '/', array_filter( [ $target['city_slug'], $target['suburb_slug'], $target['place_slug'] ] ) ) ];

      endif;

    endif;

    $user = user( );

    $recommend = $recombee->send( new \Recombee\RecommApi\Requests\RecommendItemsToItem( $place['place_id'], $user['key'] ?? 'null', '3', [ 'cascadeCreate' => true, ] ) );

    $recommended_ids = array_column( $recommend['recomms'], 'id' );

    $recommended = $database->select( 'place', [ '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], '*', [ 'place_id' => $recommended_ids ] );

    echo $template->render( 'sandwichboard/place.twig', compact( 'place', 'menus', 'hours', 'links', 'moved_to', 'cuisines', 'images', 'reviews', 'tips', 'rating', 'review_form', 'notice', 'recommend', 'recommended' ) );

  }

  $cities = implode( '|', [ 'auckland', 'napier' ] );

  $resolve = function( string $city_slug, ?string $second = null, ?string $third = null ) use ( $database, $template, $router ) {

    // City

    $city = $database->get( 'city', '*', [ 'city_slug' => $city_slug ] );

    if( !$city ) return $router->trigger404( );

    if( $second == null ):

      return render_city( $city );

    endif;

    // Suburb or Place (without Suburb)

    $suburb = $database->get( 'suburb', [ '[>]city' => 'city_id' ], '*', [ 'city_id' => $city['city_id'], 'suburb_slug' => $second ] );

    if( $third == null ):

      if( $suburb ) return render_suburb( $suburb );

      $place = $database->get( 'place', [ '[>]building' => [ 'building_id' => 'building_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], '*', [ 'place.city_id' => $city['city_id'], 'suburb_id' => null, 'place_slug' => $second, 'place_listing' => 'published', ] );

      return $place ? render_place( $place ) : $router->trigger404();

    endif;

    // Place (with Suburb)

    if( !$suburb ) return $router->trigger404( );

    $place = $database->get( 'place', [ '[>]building' => [ 'building_id' => 'building_id' ], '[>]suburb' => [ 'suburb_id' => 'suburb_id' ], '[>]city' => [ 'city_id' => 'city_id' ] ], '*', [ 'place.city_id' => $city['city_id'], 'place.suburb_id' => $suburb['suburb_id'], 'place_slug' => $third, 'place_listing' => 'published', ] );

    if( !$place ) return $router->trigger404();

    return render_place( $place );

  };

  $router->get( "/($cities)(/[a-z0-9-]+(/[a-z0-9-]+)?)?", $resolve );

  // Search

  $router->get( '/search', function( ) {

    global $template;

    $tnt = new \TeamTNT\TNTSearch\TNTSearch;
    $tnt->loadConfig([
      'storage' => dirname( __DIR__, 1 ) . '/storage/',
    ]);

    $tnt->selectIndex( 'places.index' );

    $search = $tnt->search( $_GET['q'], 20 );

    echo $template->render( 'sandwichboard/search.twig' );

    echo '<pre>';
    print_r( $search );

  });

  // Homepage

  $router->get( '/', function( ) {

    global $template;

    echo $template->render( 'homepage.twig' );

  });

  // Registration modes, waitlist, invites and email (part 8c-2)

  require __DIR__ . '/sandwichboard/schema.php';
  require __DIR__ . '/sandwichboard/invites.php';
  require __DIR__ . '/sandwichboard/notify.php';
  require __DIR__ . '/sandwichboard/forum.php';
  require __DIR__ . '/sandwichboard/photos.php';
  require __DIR__ . '/sandwichboard/points.php';

?>
