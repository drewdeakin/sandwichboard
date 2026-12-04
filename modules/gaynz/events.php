<?php

  /**
  * The GayNZ events guide: what's on, a page for each event, and a calendar download. Events are added and approved by
  * staff in Manage > Events (events-admin.php); the public form for sending one in is events-submit.php.
  *
  * Its table is the 'events' feature (sql/migrations/0004-gaynz-events.sql); until it exists every events page says it isn't available yet.
  *
  * Times are stored as Unix timestamps and always have an end (a missing end is filled in when saved), so "still on"
  * is simply end >= now. Everything typed and shown is in the app timezone, Pacific/Auckland.
  */

  require_once dirname( __DIR__, 2 ) . '/lib/site.php';
  require_once dirname( __DIR__, 2 ) . '/lib/schema.php';
  require_once dirname( __DIR__, 2 ) . '/lib/notify.php';

  schema_register( 'events', [ 'label' => 'Events', 'sql' => 'sql/migrations/0004-gaynz-events.sql', 'needs' => [ 'event' => [ ] ] ] );

  notify_waiting_source( 'events', 'event', 'event_status', '/admin/events/' );

  $sitemap['events'] = [ 'title' => 'Events', 'url' => '/events/', 'priority' => 0.9, 'freq' => 'daily' ];

  // ===========================================================================
  // Settings and small helpers
  // ===========================================================================

  function event_statuses( ) {

    return [ 'pending' => 'Waiting', 'published' => 'Published', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled' ];

  }

  function event_limits( ) {

    return [
      'title_min' => 5, 'title_max' => 120, 'desc_max' => 3000, 'venue_max' => 120, 'address_max' => 200,
      'cost_max' => 60, 'link_max' => 255, 'name_max' => 80, 'email_max' => 190,
      'per_page' => 20, 'future_days' => 730, 'max_days' => 31, 'default_hours' => 3,
    ];

  }

  function event_is_staff( ) {

    return user( ) && user_role( ) <= 2;

  }

  function event_slugify( string $text ) {

    $ascii = @iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $text );
    $base = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $ascii !== false && $ascii !== '' ? $ascii : $text ) ), '-' );

    return mb_substr( $base !== '' ? $base : 'event', 0, 60 );

  }

  // "pride-picnic-2026-12-05", with -2, -3... if that's taken
  function event_slug_make( string $title, int $start ) {

    global $database;

    $slug = event_slugify( $title ) . '-' . date( 'Y-m-d', $start );
    $try = $slug;

    for( $i = 2; $i < 50 && $database->has( 'event', [ 'event_slug' => $try ] ); $i++ ): $try = $slug . '-' . $i; endfor;

    return $database->has( 'event', [ 'event_slug' => $try ] ) ? $slug . '-' . bin2hex( random_bytes( 3 ) ) : $try;

  }

  // ===========================================================================
  // Dates
  // ===========================================================================

  // "2026-12-05" + "19:00" (app timezone) to a timestamp, or null if it isn't a real date and time
  function event_ts( string $date, string $time = '00:00' ) {

    if( !preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || !preg_match( '/^\d{2}:\d{2}$/', $time ) ) return null;

    $d = \DateTime::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time );

    return $d && $d->format( 'Y-m-d H:i' ) === $date . ' ' . $time ? $d->getTimestamp( ) : null;

  }

  // The last second of that day (a day is 23 or 25 hours long when the clocks change)
  function event_day_end( string $date ) {

    $d = \DateTime::createFromFormat( '!Y-m-d', $date );

    return $d ? $d->modify( '+1 day' )->getTimestamp( ) - 1 : null;

  }

  // [ from, to ] for a quick filter; to is null for "everything from now". Unknown names mean no filter.
  function event_window( string $when ) {

    $now = time( );
    $today = new \DateTime( 'today' );
    $day = (int) $today->format( 'N' );

    switch( $when ):

      case 'today':

        return [ $now, ( clone $today )->modify( '+1 day' )->getTimestamp( ) - 1 ];

      case 'weekend':

        $saturday = $day < 6 ? ( clone $today )->modify( '+' . ( 6 - $day ) . ' days' ) : ( $day === 6 ? clone $today : ( clone $today )->modify( '-1 day' ) );

        return [ max( $now, $saturday->getTimestamp( ) ), ( clone $saturday )->modify( '+2 days' )->getTimestamp( ) - 1 ];

      case 'week':

        return [ $now, ( clone $today )->modify( '+7 days' )->getTimestamp( ) - 1 ];

      case 'month':

        return [ $now, ( clone $today )->modify( 'first day of next month' )->getTimestamp( ) - 1 ];

    endswitch;

    return [ $now, null ];

  }

  // How an event's time reads: "Saturday 5 December 2026, 7:00pm to 10:00pm"
  function event_when( array $e ) {

    $start = (int) $e['event_start'];
    $end = (int) $e['event_end'];
    $same_day = date( 'Y-m-d', $start ) === date( 'Y-m-d', $end );

    if( !empty( $e['event_all_day'] ) ):

      return $same_day ? date( 'l j F Y', $start ) . ', all day' : date( 'D j M', $start ) . ' to ' . date( 'D j M Y', $end ) . ', all day';

    endif;

    if( $same_day ) return date( 'l j F Y', $start ) . ', ' . date( 'g:ia', $start ) . ' to ' . date( 'g:ia', $end );

    return date( 'D j M, g:ia', $start ) . ' to ' . date( 'D j M Y, g:ia', $end );

  }

  // Just the time of day for lists
  function event_time_label( array $e ) {

    return !empty( $e['event_all_day'] ) ? 'All day' : date( 'g:ia', (int) $e['event_start'] );

  }

  // ===========================================================================
  // Reading events
  // ===========================================================================

  function event_columns( ) {

    return [
      'event.event_id', 'event.event_title', 'event.event_slug', 'event.event_description', 'event.event_start', 'event.event_end',
      'event.event_all_day', 'event.event_venue', 'event.event_address', 'event.city_id', 'event.category_id', 'event.event_cost',
      'event.event_link', 'event.event_status', 'event.event_contact_name', 'event.event_contact_email', 'event.user_id',
      'event.event_created', 'event.event_updated', 'event.event_published', 'city.city_name', 'city.city_slug', 'category.category_name', 'category.category_slug',
    ];

  }

  function event_join( ) {

    return [ '[>]city' => 'city_id', '[>]category' => 'category_id' ];

  }

  // A row ready for a template
  function event_present( array $e ) {

    $e['path'] = '/events/' . $e['event_slug'] . '/';
    $e['when'] = event_when( $e );
    $e['time_label'] = event_time_label( $e );
    $e['is_past'] = (int) $e['event_end'] < time( );
    $e['status_label'] = event_statuses( )[$e['event_status']] ?? $e['event_status'];
    $place = array_filter( [ $e['event_venue'] ?? '', $e['event_address'] ?? '', $e['city_name'] ?? '' ] );
    $e['maps_url'] = $place ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( implode( ', ', $place ) ) : null;

    return $e;

  }

  // One page of what's on: [ rows, total ]. $f may hold q, city (slug), category (slug), when (today, weekend, week, month).
  function event_list( array $f, int $page, int $per ) {

    global $database;

    [ $from, $to ] = event_window( (string) ( $f['when'] ?? '' ) );

    $where = [ 'event.event_status' => 'published', 'event.event_end[>=]' => $from ];

    if( $to !== null ): $where['event.event_start[<=]'] = $to; endif;

    if( !empty( $f['city'] ) ): $where['event.city_id'] = (int) $database->get( 'city', 'city_id', [ 'city_slug' => $f['city'] ] ); endif;

    if( !empty( $f['category'] ) ): $where['event.category_id'] = (int) $database->get( 'category', 'category_id', [ 'category_slug' => $f['category'], 'category_type' => 'event' ] ); endif;

    if( !empty( $f['q'] ) ): $where['OR #search'] = [ 'event.event_title[~]' => $f['q'], 'event.event_venue[~]' => $f['q'], 'event.event_description[~]' => $f['q'] ]; endif;

    $total = (int) $database->count( 'event', $where );

    $pager = admin_pager( $total, $page, $per, '/events/', array_filter( [ 'q' => $f['q'] ?? '', 'city' => $f['city'] ?? '', 'category' => $f['category'] ?? '', 'when' => $f['when'] ?? '' ] ) );

    $rows = $database->select( 'event', event_join( ), event_columns( ), $where + [ 'ORDER' => [ 'event.event_start' => 'ASC', 'event.event_id' => 'ASC' ], 'LIMIT' => [ $pager['offset'], $per ] ] ) ?: [ ];

    return [ array_map( 'event_present', $rows ), $total, $pager ];

  }

  // Cities and categories that have something coming up, for the filter drop-downs
  function event_filter_options( ) {

    global $database;

    $out = [ 'cities' => [ ], 'categories' => [ ] ];

    try {

      $now = time( );
      $city_ids = $database->select( 'event', 'city_id', [ 'event_status' => 'published', 'event_end[>=]' => $now, 'city_id[!]' => null, 'GROUP' => 'city_id' ] ) ?: [ ];
      $category_ids = $database->select( 'event', 'category_id', [ 'event_status' => 'published', 'event_end[>=]' => $now, 'category_id[!]' => null, 'GROUP' => 'category_id' ] ) ?: [ ];

      if( $city_ids ): $out['cities'] = $database->select( 'city', [ 'city_name', 'city_slug' ], [ 'city_id' => $city_ids, 'ORDER' => [ 'city_name' => 'ASC' ] ] ) ?: [ ]; endif;
      if( $category_ids ): $out['categories'] = $database->select( 'category', [ 'category_name', 'category_slug' ], [ 'category_id' => $category_ids, 'category_type' => 'event', 'ORDER' => [ 'category_name' => 'ASC' ] ] ) ?: [ ]; endif;

    } catch( \Throwable $e ) { }

    return $out;

  }

  // All cities and all event categories, for the form
  function event_form_options( ) {

    global $database;

    $out = [ 'cities' => [ ], 'categories' => [ ] ];

    try {

      $out['cities'] = $database->select( 'city', [ 'city_id', 'city_name' ], [ 'ORDER' => [ 'city_name' => 'ASC' ] ] ) ?: [ ];
      $out['categories'] = $database->select( 'category', [ 'category_id', 'category_name' ], [ 'category_type' => 'event', 'ORDER' => [ 'category_name' => 'ASC' ] ] ) ?: [ ];

    } catch( \Throwable $e ) { }

    return $out;

  }

  // ===========================================================================
  // Checking what was typed
  // ===========================================================================

  /**
  * $o: admin (true on the admin form: past dates allowed, contact optional), account (the signed-in member or null),
  * id (the event being edited, so it isn't its own duplicate).
  * Returns [ $errors, $clean, $values ]. $clean is ready to save; $values is what to put back in the form.
  */
  function event_validate( array $post, array $o = [ ] ) {

    global $database;

    $L = event_limits( );
    $admin = !empty( $o['admin'] );
    $account = $o['account'] ?? null;
    $errors = [ ];
    $now = time( );

    $text = function( string $key ) use ( $post ) {

      $v = trim( preg_replace( '/[^\P{C}\n]+/u', '', str_replace( "\r\n", "\n", (string) ( $post[$key] ?? '' ) ) ) ?? '' );

      return $v;

    };

    $title = trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^\P{C}\s]+/u', '', (string) ( $post['event_title'] ?? '' ) ) ?? '' ) );

    if( mb_strlen( $title ) < $L['title_min'] ): $errors['event_title'][] = 'Give the event a name (at least ' . $L['title_min'] . ' characters).';
    elseif( mb_strlen( $title ) > $L['title_max'] ): $errors['event_title'][] = 'Keep the name to ' . $L['title_max'] . ' characters or fewer.';
    endif;

    // When
    $all_day = !empty( $post['event_all_day'] );
    $sd = trim( (string) ( $post['event_start_date'] ?? '' ) );
    $st = $all_day ? '00:00' : trim( (string) ( $post['event_start_time'] ?? '' ) );
    $ed = trim( (string) ( $post['event_end_date'] ?? '' ) );
    $et = $all_day ? '' : trim( (string) ( $post['event_end_time'] ?? '' ) );

    $start = event_ts( $sd, $st );
    $end = null;

    if( $sd === '' || event_ts( $sd ) === null ): $errors['event_start_date'][] = 'Choose the start date.';
    elseif( $start === null ): $errors['event_start_time'][] = 'Choose the start time.';
    endif;

    if( $start !== null ):

      if( $ed === '' ) $ed = $sd;

      if( $all_day ):

        $end = event_day_end( $ed );

      elseif( $et === '' && trim( (string) ( $post['event_end_date'] ?? '' ) ) === '' ):

        $end = $start + $L['default_hours'] * 3600;

      elseif( $et === '' ):

        $end = event_day_end( $ed );

      else:

        $end = event_ts( $ed, $et );

      endif;

      if( $end === null ):

        $errors['event_end_date'][] = 'Check the end date and time.';

      elseif( $end <= $start ):

        $errors['event_end_date'][] = 'The event can\'t end before it starts.';

      elseif( $end - $start > $L['max_days'] * 86400 ):

        $errors['event_end_date'][] = 'Events can run for up to ' . $L['max_days'] . ' days. Send long-running events as more than one.';

      elseif( !$admin && $end < $now ):

        $errors['event_start_date'][] = 'That event has already finished.';

      elseif( !$admin && $start > $now + $L['future_days'] * 86400 ):

        $errors['event_start_date'][] = 'That\'s too far ahead. Please send it closer to the date.';

      endif;

    endif;

    // Where
    $venue = $text( 'event_venue' );
    $address = $text( 'event_address' );

    if( mb_strlen( $venue ) > $L['venue_max'] ): $errors['event_venue'][] = 'Keep the venue to ' . $L['venue_max'] . ' characters or fewer.'; endif;
    if( mb_strlen( $address ) > $L['address_max'] ): $errors['event_address'][] = 'Keep the address to ' . $L['address_max'] . ' characters or fewer.'; endif;

    $city_id = trim( (string) ( $post['city_id'] ?? '' ) );
    $category_id = trim( (string) ( $post['category_id'] ?? '' ) );

    try {

      if( $city_id !== '' && ( !ctype_digit( $city_id ) || !$database->has( 'city', [ 'city_id' => (int) $city_id ] ) ) ): $errors['city_id'][] = 'Choose a city from the list.'; endif;
      if( $category_id !== '' && ( !ctype_digit( $category_id ) || !$database->has( 'category', [ 'category_id' => (int) $category_id, 'category_type' => 'event' ] ) ) ): $errors['category_id'][] = 'Choose a category from the list.'; endif;

    } catch( \Throwable $e ) {

      $errors['form'][] = 'That couldn\'t be checked. Please try again.';

    }

    if( $venue === '' && $city_id === '' ): $errors['event_venue'][] = 'Add the venue, or choose a city.'; endif;

    // The rest
    $cost = $text( 'event_cost' );

    if( mb_strlen( $cost ) > $L['cost_max'] ): $errors['event_cost'][] = 'Keep this to ' . $L['cost_max'] . ' characters or fewer.'; endif;

    $link = trim( (string) ( $post['event_link'] ?? '' ) );

    if( $link !== '' && ( strlen( $link ) > $L['link_max'] || !filter_var( $link, FILTER_VALIDATE_URL ) || !in_array( strtolower( (string) parse_url( $link, PHP_URL_SCHEME ) ), [ 'http', 'https' ], true ) ) ):

      $errors['event_link'][] = 'Enter a full web address, starting with https://';

    endif;

    $description = $text( 'event_description' );

    if( mb_strlen( $description ) > $L['desc_max'] ): $errors['event_description'][] = 'Keep the description to ' . $L['desc_max'] . ' characters or fewer.'; endif;

    // Who to tell when it's live (never shown on the site)
    $contact_name = trim( preg_replace( '/[^\P{C}\s]+/u', '', (string) ( $post['event_contact_name'] ?? '' ) ) ?? '' );
    $contact_email = trim( (string) ( $post['event_contact_email'] ?? '' ) );

    if( $account && !$admin ):

      $contact_name = $account['username'] ?: 'Member';
      $contact_email = (string) $database->get( 'user', 'user_email', [ 'user_id' => $account['id'] ] );

    elseif( !$admin ):

      if( $contact_name === '' || mb_strlen( $contact_name ) > $L['name_max'] ): $errors['event_contact_name'][] = 'Tell us your name, so we can reach you if there\'s a question.'; endif;
      if( !filter_var( $contact_email, FILTER_VALIDATE_EMAIL ) || strlen( $contact_email ) > $L['email_max'] ): $errors['event_contact_email'][] = 'Enter an email address we can reach you on. It won\'t be shown on the site.'; endif;

    else:

      if( mb_strlen( $contact_name ) > $L['name_max'] ): $errors['event_contact_name'][] = 'Too long.'; endif;
      if( $contact_email !== '' && ( !filter_var( $contact_email, FILTER_VALIDATE_EMAIL ) || strlen( $contact_email ) > $L['email_max'] ) ): $errors['event_contact_email'][] = 'Enter a valid email address.'; endif;

    endif;

    // The same event twice
    if( !$errors && $start !== null ):

      try {

        if( $database->has( 'event', [ 'AND' => [ 'event_start' => $start, 'event_title' => $title, 'event_status[!]' => 'rejected', 'event_id[!]' => (int) ( $o['id'] ?? 0 ) ] ] ) ):

          $errors['form'][] = 'That event looks like it\'s already listed (or waiting to be approved).';

        endif;

      } catch( \Throwable $e ) { }

    endif;

    $values = [
      'event_title' => $title, 'event_start_date' => $sd, 'event_start_time' => $all_day ? '' : $st, 'event_end_date' => trim( (string) ( $post['event_end_date'] ?? '' ) ),
      'event_end_time' => $all_day ? '' : trim( (string) ( $post['event_end_time'] ?? '' ) ), 'event_all_day' => $all_day ? 1 : 0, 'city_id' => $city_id, 'category_id' => $category_id,
      'event_venue' => $venue, 'event_address' => $address, 'event_cost' => $cost, 'event_link' => $link, 'event_description' => $description,
      'event_contact_name' => $contact_name, 'event_contact_email' => $contact_email,
    ];

    $clean = [
      'event_title' => $title, 'event_description' => $description === '' ? null : $description, 'event_start' => $start, 'event_end' => $end,
      'event_all_day' => $all_day ? 1 : 0, 'event_venue' => $venue === '' ? null : $venue, 'event_address' => $address === '' ? null : $address,
      'city_id' => $city_id === '' ? null : (int) $city_id, 'category_id' => $category_id === '' ? null : (int) $category_id,
      'event_cost' => $cost === '' ? null : $cost, 'event_link' => $link === '' ? null : $link,
      'event_contact_name' => $contact_name === '' ? null : $contact_name, 'event_contact_email' => $contact_email === '' ? null : $contact_email,
    ];

    return [ $errors, $clean, $values ];

  }

  // A saved event as the form's values
  function event_form_values( array $e ) {

    $all_day = !empty( $e['event_all_day'] );
    $same_day = date( 'Y-m-d', (int) $e['event_start'] ) === date( 'Y-m-d', (int) $e['event_end'] );

    return [
      'event_title' => $e['event_title'], 'event_start_date' => date( 'Y-m-d', (int) $e['event_start'] ), 'event_start_time' => $all_day ? '' : date( 'H:i', (int) $e['event_start'] ),
      'event_end_date' => $all_day && $same_day ? '' : date( 'Y-m-d', (int) $e['event_end'] ), 'event_end_time' => $all_day ? '' : date( 'H:i', (int) $e['event_end'] ), 'event_all_day' => $all_day ? 1 : 0,
      'city_id' => (string) ( $e['city_id'] ?? '' ), 'category_id' => (string) ( $e['category_id'] ?? '' ), 'event_venue' => (string) ( $e['event_venue'] ?? '' ),
      'event_address' => (string) ( $e['event_address'] ?? '' ), 'event_cost' => (string) ( $e['event_cost'] ?? '' ), 'event_link' => (string) ( $e['event_link'] ?? '' ),
      'event_description' => (string) ( $e['event_description'] ?? '' ), 'event_contact_name' => (string) ( $e['event_contact_name'] ?? '' ), 'event_contact_email' => (string) ( $e['event_contact_email'] ?? '' ),
      'event_status' => $e['event_status'],
    ];

  }

  // ===========================================================================
  // Telling the person who sent it
  // ===========================================================================

  // Called after an event's status may have changed; emails the sender only when it has just become published
  function event_notify_published( int $event_id, ?string $old_status ) {

    global $database;

    try {

      $e = $database->get( 'event', [ 'event_id', 'event_title', 'event_slug', 'event_status', 'event_contact_email', 'user_id' ], [ 'event_id' => $event_id ] );

      if( !$e || $e['event_status'] !== 'published' || $old_status === 'published' ) return false;

      $path = '/events/' . $e['event_slug'] . '/';
      $headline = 'Your event "' . $e['event_title'] . '" has been approved and is now in the guide.';

      // A member is told at their account address, if they haven't turned emails off. Never fall back to the contact
      // address for them: that is the same inbox, and they said no.
      if( !empty( $e['user_id'] ) ) return notify_member( (int) $e['user_id'], 'Your event is live', $headline, $path );

      $to = (string) ( $e['event_contact_email'] ?? '' );

      if( !notify_members_on( ) || !filter_var( $to, FILTER_VALIDATE_EMAIL ) ) return false;

      if( function_exists( 'rate_allow' ) && !rate_allow( 'notify_event', 'all', 60, 3600 ) ) return false;

      mail_send( $to, 'Your event is live on ' . site_display_name( ), $headline . "\n\n" . notify_link( $path ) . "\n\nThanks for sending it in.\n" );

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // ===========================================================================
  // Calendar file and search-engine data
  // ===========================================================================

  function event_ics_text( string $s ) {

    return str_replace( [ '\\', ';', ',', "\r\n", "\n", "\r" ], [ '\\\\', '\;', '\\,', '\\n', '\\n', '\\n' ], $s );

  }

  // Lines over 75 bytes are folded onto the next line starting with a space, never in the middle of a character
  function event_ics_fold( string $line ) {

    $out = '';

    while( strlen( $line ) > 73 ):

      $part = mb_strcut( $line, 0, 73, 'UTF-8' );
      $out .= $part . "\r\n ";
      $line = substr( $line, strlen( $part ) );

    endwhile;

    return $out . $line;

  }

  function event_ics( array $e ) {

    $host = (string) parse_url( site_base_url( ), PHP_URL_HOST ) ?: 'localhost';
    $url = site_base_url( ) . '/events/' . $e['event_slug'] . '/';
    $location = implode( ', ', array_filter( [ $e['event_venue'] ?? '', $e['event_address'] ?? '', $e['city_name'] ?? '' ] ) );
    $all_day = !empty( $e['event_all_day'] );

    $lines = [
      'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . site_display_name( ) . '//Events//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
      'UID:event-' . (int) $e['event_id'] . '@' . $host,
      'DTSTAMP:' . gmdate( 'Ymd\THis\Z', (int) ( $e['event_updated'] ?: time( ) ) ),
      $all_day ? 'DTSTART;VALUE=DATE:' . date( 'Ymd', (int) $e['event_start'] ) : 'DTSTART:' . gmdate( 'Ymd\THis\Z', (int) $e['event_start'] ),
      $all_day ? 'DTEND;VALUE=DATE:' . date( 'Ymd', (int) $e['event_end'] + 1 ) : 'DTEND:' . gmdate( 'Ymd\THis\Z', (int) $e['event_end'] ),
      'SUMMARY:' . event_ics_text( $e['event_title'] ),
    ];

    if( $location !== '' ): $lines[] = 'LOCATION:' . event_ics_text( $location ); endif;

    $lines[] = 'DESCRIPTION:' . event_ics_text( trim( (string) ( $e['event_description'] ?? '' ) . "\n\n" . $url ) );
    $lines[] = 'URL:' . $url;
    $lines[] = 'STATUS:' . ( $e['event_status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED' );
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return implode( "\r\n", array_map( 'event_ics_fold', $lines ) ) . "\r\n";

  }

  // schema.org Event data for the event page. Safe to print raw inside a script tag: the < > & ' " characters are escaped.
  function event_jsonld( array $e ) {

    $all_day = !empty( $e['event_all_day'] );

    $ld = [
      '@context' => 'https://schema.org', '@type' => 'Event', 'name' => $e['event_title'],
      'startDate' => $all_day ? date( 'Y-m-d', (int) $e['event_start'] ) : date( 'c', (int) $e['event_start'] ),
      'endDate' => $all_day ? date( 'Y-m-d', (int) $e['event_end'] ) : date( 'c', (int) $e['event_end'] ),
      'eventStatus' => $e['event_status'] === 'cancelled' ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
      'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
      'url' => site_base_url( ) . '/events/' . $e['event_slug'] . '/',
    ];

    if( !empty( $e['event_venue'] ) || !empty( $e['city_name'] ) ):

      $ld['location'] = [ '@type' => 'Place', 'name' => $e['event_venue'] ?: $e['city_name'], 'address' => array_filter( [ '@type' => 'PostalAddress', 'streetAddress' => $e['event_address'] ?? null, 'addressLocality' => $e['city_name'] ?? null, 'addressCountry' => 'NZ' ] ) ];

    endif;

    if( !empty( $e['event_description'] ) ): $ld['description'] = mb_substr( preg_replace( '/\s+/', ' ', $e['event_description'] ), 0, 300 ); endif;

    return json_encode( $ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );

  }

  // ===========================================================================
  // Public pages
  // ===========================================================================

  schema_guard( '/events.*', 'events', false );

  function event_missing_page( ) {

    global $template;

    http_response_code( 404 );

    echo $template->render( 'gaynz/event-missing.twig' );

  }

  // Pages that link to the public form only do so when it's switched on (modules/gaynz/events-submit.php defines this)
  function event_submit_enabled( ) {

    return function_exists( 'event_form_render' );

  }

  $router->mount( '/events', function( ) use ( $router ) {

    // What's on
    $router->get( '/', function( ) {

      global $template;

      $f = [
        'q' => mb_substr( trim( (string) ( $_GET['q'] ?? '' ) ), 0, 80 ),
        'city' => preg_match( '/^[a-z0-9-]{1,80}$/', (string) ( $_GET['city'] ?? '' ) ) ? $_GET['city'] : '',
        'category' => preg_match( '/^[a-z0-9-]{1,80}$/', (string) ( $_GET['category'] ?? '' ) ) ? $_GET['category'] : '',
        'when' => in_array( $_GET['when'] ?? '', [ 'today', 'weekend', 'week', 'month' ], true ) ? $_GET['when'] : '',
      ];

      [ $events, $total, $pager ] = event_list( $f, max( 1, (int) ( $_GET['page'] ?? 1 ) ), event_limits( )['per_page'] );

      // Grouped by the day each one starts
      $today = date( 'Y-m-d' );
      $tomorrow = date( 'Y-m-d', strtotime( 'tomorrow' ) );
      $days = [ ];

      foreach( $events as $e ):

        $key = date( 'Y-m-d', max( (int) $e['event_start'], time( ) ) );
        $label = $key === $today ? 'Today' : ( $key === $tomorrow ? 'Tomorrow' : date( 'l j F', strtotime( $key ) ) );

        $days[$key]['label'] = $label;
        $days[$key]['events'][] = $e;

      endforeach;

      echo $template->render( 'gaynz/events.twig', [ 'days' => array_values( $days ), 'total' => $total, 'pager' => $pager, 'f' => $f, 'filters' => !empty( array_filter( $f ) ), 'options' => event_filter_options( ), 'submit' => event_submit_enabled( ) ] );

    });

    // An event. Every slug has its date in it (event_slug_make), so these patterns can't take /events/submit for a slug
    $router->get( '/([a-z0-9-]*\d\d\d\d-\d\d-\d\d[a-z0-9-]*)', function( $slug ) {

      global $database, $template;

      $e = $database->get( 'event', event_join( ), event_columns( ), [ 'event.event_slug' => $slug ] );

      if( !$e || ( !in_array( $e['event_status'], [ 'published', 'cancelled' ], true ) && !event_is_staff( ) ) ):

        event_missing_page( );

        return;

      endif;

      $e = event_present( $e );
      $live = in_array( $e['event_status'], [ 'published', 'cancelled' ], true );

      echo $template->render( 'gaynz/event.twig', [ 'e' => $e, 'jsonld' => $live ? event_jsonld( $e ) : null, 'staff' => event_is_staff( ) ] );

    });

    // Add it to a calendar
    $router->get( '/([a-z0-9-]*\d\d\d\d-\d\d-\d\d[a-z0-9-]*)/calendar\.ics', function( $slug ) {

      global $database;

      $e = $database->get( 'event', event_join( ), event_columns( ), [ 'event.event_slug' => $slug, 'event.event_status' => [ 'published', 'cancelled' ] ] );

      if( !$e ):

        event_missing_page( );

        return;

      endif;

      header( 'Content-Type: text/calendar; charset=utf-8' );
      header( 'Content-Disposition: attachment; filename="' . $e['event_slug'] . '.ics"' );

      echo event_ics( $e );

    });

  });

?>
