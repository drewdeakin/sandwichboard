<?php

  /**
  * Part 8d: photos submitted by members.
  *
  * Loaded from the end of modules/sandwichboard.php. Needs sql/part-8d.sql (the image_user_id column).
  *
  * A member adds a photo from a place's page. It is re-encoded exactly like an admin upload (so metadata such as
  * GPS is stripped), saved as Pending with the member's username as the credit, and shows publicly once an admin
  * approves it in /admin/photos/ or in the place's gallery. Approved photos earn points.
  */

  function photo_submit_limits( ) {

    return [ 'per_day' => 5, 'pending_max' => 10, 'per_place' => 3, 'caption_max' => 120 ];

  }

  // Is the image_user_id column there yet?
  function photo_ready( ) {

    global $database;

    try {

      $database->has( 'place_image', [ 'image_user_id' => 0 ] );

      return true;

    } catch( \Throwable $e ) {

      return false;

    }

  }

  // Everything the place page needs to show the form, or null when photos can't be submitted yet
  function photo_form_state( int $place_id ) {

    global $database;

    if( !photo_ready( ) ) return null;

    $account = review_account( );
    $bounced = $_SESSION['photo_form'] ?? null;
    $notice = $_SESSION['photo_notice'] ?? null;

    unset( $_SESSION['photo_form'], $_SESSION['photo_notice'] );

    $types = place_image_kinds( );

    return [
      'account' => (bool) $account,
      'username' => $account['username'] ?? null,
      'csrf' => $account ? review_csrf( ) : '',
      'kinds' => $types,
      'value' => $bounced['value'] ?? [ 'photo_kind' => 'food' ],
      'error' => $bounced['error'] ?? [ ],
      'notice' => $notice,
      'limits' => photo_submit_limits( ),
      'max_mb' => place_image_limits( )['max_mb'],
    ];

  }

  function photo_fail( string $path, array $value, string $field, string $message ) {

    $_SESSION['photo_form'] = [ 'value' => $value, 'error' => [ $field => [ $message ] ] ];

    header( 'Location: ' . $path . '#add-photo' );

  }

  $router->post( '/place/(\d+)/photo', function( $place_id ) {

    global $database;

    $place_id = (int) $place_id;
    $path = review_place_path( $place_id );

    if( !$path ): header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' ); return; endif;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    // Over post_max_size PHP throws the whole request away, so no fields arrive (not even the CSRF token)
    if( empty( $_POST ) && empty( $_FILES ) && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0 ):

      photo_fail( $path, [ ], 'photo', 'That photo is bigger than this server allows. Please choose a smaller one.' );

      return;

    endif;

    if( !review_csrf_ok( ) ):

      $_SESSION['photo_notice'] = [ 'type' => 'error', 'message' => 'Your session expired, so that wasn\'t sent. Please try again.' ];
      header( 'Location: ' . $path . '#add-photo' );

      return;

    endif;

    if( !$account['username'] ): photo_fail( $path, [ ], 'form', 'Choose a username first: it\'s the name shown as the photo credit.' ); return; endif;

    if( !photo_ready( ) ): photo_fail( $path, [ ], 'form', 'Photos can\'t be added yet.' ); return; endif;

    $limits = photo_submit_limits( );
    $image_limits = place_image_limits( );
    $kind = (string) ( $_POST['photo_kind'] ?? '' );
    $caption = trim( preg_replace( '/\s+/', ' ', (string) ( $_POST['photo_caption'] ?? '' ) ) );
    $value = [ 'photo_kind' => isset( place_image_kinds( )[$kind] ) ? $kind : 'food', 'photo_caption' => $caption ];

    if( !isset( place_image_kinds( )[$kind] ) ): photo_fail( $path, $value, 'photo_kind', 'Choose what the photo shows.' ); return; endif;

    if( mb_strlen( $caption ) > $limits['caption_max'] ): photo_fail( $path, $value, 'photo_caption', 'Keep the caption to ' . $limits['caption_max'] . ' characters or fewer.' ); return; endif;

    if( empty( $_POST['photo_rights'] ) ): photo_fail( $path, $value, 'photo_rights', 'Please confirm the photo is yours to share.' ); return; endif;

    // Limits: per day, waiting for approval, and per place
    $uid = $account['id'];

    if( (int) $database->count( 'place_image', [ 'image_user_id' => $uid, 'image_created[>]' => time( ) - 86400 ] ) >= $limits['per_day'] ):

      photo_fail( $path, $value, 'form', 'You\'ve added the most photos we allow in a day. Please come back tomorrow.' );

      return;

    endif;

    if( (int) $database->count( 'place_image', [ 'image_user_id' => $uid, 'image_status' => 'pending' ] ) >= $limits['pending_max'] ):

      photo_fail( $path, $value, 'form', 'You have ' . $limits['pending_max'] . ' photos waiting for approval already. Please wait for those to be checked first.' );

      return;

    endif;

    if( (int) $database->count( 'place_image', [ 'image_user_id' => $uid, 'place_id' => $place_id, 'image_status' => [ 'pending', 'published' ] ] ) >= $limits['per_place'] ):

      photo_fail( $path, $value, 'form', 'You can add up to ' . $limits['per_place'] . ' photos for one place.' );

      return;

    endif;

    if( (int) $database->count( 'place_image', [ 'place_id' => $place_id ] ) >= $image_limits['max_images'] ):

      photo_fail( $path, $value, 'form', 'This place already has all the photos it can hold.' );

      return;

    endif;

    // The file
    $file = $_FILES['photo'] ?? null;
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

    if( $error === UPLOAD_ERR_NO_FILE ): photo_fail( $path, $value, 'photo', 'Choose a photo to upload.' ); return; endif;

    if( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ): photo_fail( $path, $value, 'photo', 'That photo is bigger than this server allows. Please choose a smaller one.' ); return; endif;

    if( $error !== UPLOAD_ERR_OK || !is_uploaded_file( $file['tmp_name'] ) && empty( $GLOBALS['photo_test'] ) ): photo_fail( $path, $value, 'photo', 'There was a problem receiving the photo. Please try again.' ); return; endif;

    if( $file['size'] > $image_limits['max_mb'] * 1024 * 1024 ): photo_fail( $path, $value, 'photo', 'Photos must be ' . $image_limits['max_mb'] . 'MB or smaller.' ); return; endif;

    $types = [ 'image/jpeg' => 'jpg', 'image/png' => 'png' ];

    if( function_exists( 'imagewebp' ) ): $types['image/webp'] = 'webp'; endif;

    $mime = (string) mime_content_type( $file['tmp_name'] );

    if( !isset( $types[$mime] ) ): photo_fail( $path, $value, 'photo', 'Please choose a JPG, PNG' . ( isset( $types['image/webp'] ) ? ' or WebP' : '' ) . ' photo.' ); return; endif;

    $dir = place_upload_dir( $place_id );
    $filename = bin2hex( random_bytes( 8 ) ) . '.' . $types[$mime];

    if( !is_dir( $dir . 'thumb/' ) && !@mkdir( $dir . 'thumb/', 0755, true ) ): photo_fail( $path, $value, 'form', 'The photo couldn\'t be saved. Please try again later.' ); return; endif;

    $result = place_image_process( $file['tmp_name'], $mime, $dir . $filename, $dir . 'thumb/' . $filename );

    if( is_string( $result ) ): photo_fail( $path, $value, 'photo', $result ); return; endif;

    try {

      $database->insert( 'place_image', [
        'place_id' => $place_id,
        'image_user_id' => $uid,
        'image_path' => place_upload_url( $place_id ) . $filename,
        'image_thumb' => place_upload_url( $place_id ) . 'thumb/' . $filename,
        'image_name' => mb_substr( basename( str_replace( '\\', '/', (string) $file['name'] ) ), 0, 255 ),
        'image_size' => (int) filesize( $dir . $filename ),
        'image_width' => $result[0],
        'image_height' => $result[1],
        'image_kind' => $kind,
        'image_caption' => $caption,
        'image_credit' => $account['username'],
        'image_cover' => 0,
        'image_sort' => (int) $database->max( 'place_image', 'image_sort', [ 'place_id' => $place_id ] ) + 1,
        'image_status' => 'pending',
        'image_created' => time( ),
      ] );

      $_SESSION['photo_notice'] = [ 'type' => 'success', 'message' => 'Thanks! Your photo will appear once it has been approved.' ];

      if( function_exists( 'notify_admin_waiting' ) ): notify_admin_waiting( 'A new photo' ); endif;

    } catch( \Throwable $e ) {

      @unlink( $dir . $filename );
      @unlink( $dir . 'thumb/' . $filename );

      photo_fail( $path, $value, 'form', 'The photo couldn\'t be saved. Please try again later.' );

      return;

    }

    header( 'Location: ' . $path . '#add-photo' );

  });

  // ===========================================================================
  // A member's own photos
  // ===========================================================================

  function photo_my_list( int $user_id ) {

    global $database;

    try {

      $rows = $database->select( 'place_image', [ '[>]place' => 'place_id', '[>]suburb' => [ 'place.suburb_id' => 'suburb_id' ], '[>]city' => [ 'place.city_id' => 'city_id' ] ], [ 'place_image.image_id', 'place_image.image_thumb', 'place_image.image_path', 'place_image.image_kind', 'place_image.image_caption', 'place_image.image_status', 'place_image.image_created', 'place.place_name', 'place.place_slug', 'suburb.suburb_slug', 'city.city_slug' ], [ 'place_image.image_user_id' => $user_id, 'ORDER' => [ 'place_image.image_created' => 'DESC', 'place_image.image_id' => 'DESC' ], 'LIMIT' => 100 ] ) ?: [ ];

    } catch( \Throwable $e ) {

      return [ ];

    }

    foreach( $rows as $k => $r ): $rows[$k]['url'] = '/' . implode( '/', array_filter( [ $r['city_slug'], $r['suburb_slug'], $r['place_slug'] ] ) ); endforeach;

    return $rows;

  }

  $router->post( '/account/photos/(\d+)/delete', function( $id ) {

    global $database;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    if( !review_csrf_ok( ) ):

      $_SESSION['review_notice'] = [ 'type' => 'error', 'message' => 'Your session expired, so nothing was deleted. Please try again.' ];

    else:

      $row = $database->get( 'place_image', '*', [ 'image_id' => (int) $id, 'image_user_id' => $account['id'] ] );

      if( $row ):

        $database->delete( 'place_image', [ 'image_id' => $row['image_id'] ] );

        place_image_unlink( (int) $row['place_id'], $row );

        if( function_exists( 'points_sync_image' ) ): points_sync_image( (int) $row['image_id'] ); endif;

        $_SESSION['review_notice'] = [ 'type' => 'success', 'message' => 'Photo deleted.' ];

      endif;

    endif;

    header( 'Location: /account/reviews/#photos' );

  });

  // ===========================================================================
  // Admin: photos waiting for approval
  // ===========================================================================

  $manage['photos'] = [
    'label' => 'Member photos',
    'href' => '/admin/photos/',
    'icon' => '',
    'count' => function( ) { global $database; try { return (int) $database->count( 'place_image', [ 'image_status' => 'pending' ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'waiting',
  ];

  $router->before( 'GET|POST', '/admin/photos.*', $place_guard );

  $router->mount( '/admin/photos', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [ ];
      unset( $_SESSION['flash'] );

      $missing = false;
      $rows = [ ];

      try {

        $rows = $database->select( 'place_image', [ '[>]place' => 'place_id', '[>]user' => [ 'place_image.image_user_id' => 'user_id' ] ], [ 'place_image.image_id', 'place_image.place_id', 'place_image.image_thumb', 'place_image.image_path', 'place_image.image_kind', 'place_image.image_caption', 'place_image.image_created', 'place.place_name', 'user.user_username' ], [ 'place_image.image_status' => 'pending', 'ORDER' => [ 'place_image.image_created' => 'ASC', 'place_image.image_id' => 'ASC' ], 'LIMIT' => 100 ] ) ?: [ ];

      } catch( \Throwable $e ) {

        $missing = true;

      }

      echo $template->render( 'admin/photos/homepage.twig', [ 'photos' => $rows, 'kinds' => place_image_kinds( ), 'toast' => $toast, 'missing_table' => $missing, 'csrf' => review_csrf( ) ] );

    });

    $router->post( '/(\d+)/action', function( $id ) {

      global $database;

      $back = function( string $type, string $message ) {

        flash_set( $type, $message );

        header( 'Location: /admin/photos/' );

      };

      if( !review_csrf_ok( ) ): $back( 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $row = $database->get( 'place_image', '*', [ 'image_id' => (int) $id ] );

      if( !$row ): $back( 'error', 'That photo has already gone.' ); return; endif;

      $action = (string) ( $_POST['action'] ?? '' );

      if( $action === 'publish' || $action === 'hide' ):

        $database->update( 'place_image', [ 'image_status' => $action === 'publish' ? 'published' : 'hidden' ], [ 'image_id' => $row['image_id'] ] );

      elseif( $action === 'delete' ):

        $database->delete( 'place_image', [ 'image_id' => $row['image_id'] ] );

        place_image_unlink( (int) $row['place_id'], $row );

      else:

        $back( 'error', 'That didn\'t work.' );

        return;

      endif;

      if( function_exists( 'points_sync_image' ) ): points_sync_image( (int) $row['image_id'] ); endif;

      if( $action === 'publish' && function_exists( 'notify_photo_published' ) ): notify_photo_published( (int) $row['image_id'], $row['image_status'] ); endif;

      $back( 'success', $action === 'publish' ? 'Published.' : ( $action === 'hide' ? 'Hidden.' : 'Deleted.' ) );

    });

  });

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'photo_form', function( $place_id ) { return photo_form_state( (int) $place_id ); } ) );

  endif;
