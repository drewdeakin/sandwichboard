<?php

  /**
  * Sandwichboard's email notifications: telling a member their review, tip or photo is live. The sending, the staff
  * email and the Account setting are in lib/notify.php.
  */

  require_once dirname( __DIR__, 2 ) . '/lib/notify.php';

  notify_waiting_source( 'reviews', 'place_review', 'review_status', '/admin/reviews/' );
  notify_waiting_source( 'photos', 'place_image', 'image_status', '/admin/photos/' );

  // Called after a review or tip's status may have changed; sends only when it has just become published

  function notify_review_published( int $review_id, ?string $old_status ) {

    global $database;

    try {

      $review = $database->get( 'place_review', [ 'review_id', 'user_id', 'place_id', 'review_type', 'review_status' ], [ 'review_id' => $review_id ] );

      if( !$review || $review['review_status'] !== 'published' || $old_status === 'published' || empty( $review['user_id'] ) ) return false;

      $place = $database->get( 'place', [ 'place_name' ], [ 'place_id' => $review['place_id'] ] );
      $kind = $review['review_type'] === 'tip' ? 'tip' : 'review';
      $name = $place['place_name'] ?? 'the place';
      $path = function_exists( 'review_place_path' ) ? review_place_path( (int) $review['place_id'] ) : null;

      return notify_member( (int) $review['user_id'], 'Your ' . $kind . ' of ' . $name . ' is live', 'Your ' . $kind . ' of ' . $name . ' has been approved and is now on the site. Thanks for sharing it!', $path );

    } catch( \Throwable $e ) {

      return false;

    }

  }


  function notify_photo_published( int $image_id, ?string $old_status ) {

    global $database;

    try {

      $image = $database->get( 'place_image', [ 'image_id', 'image_user_id', 'place_id', 'image_status' ], [ 'image_id' => $image_id ] );

      if( !$image || $image['image_status'] !== 'published' || $old_status === 'published' || empty( $image['image_user_id'] ) ) return false;

      $place = $database->get( 'place', [ 'place_name' ], [ 'place_id' => $image['place_id'] ] );
      $name = $place['place_name'] ?? 'the place';
      $path = function_exists( 'review_place_path' ) ? review_place_path( (int) $image['place_id'] ) : null;

      return notify_member( (int) $image['image_user_id'], 'Your photo of ' . $name . ' is live', 'Your photo of ' . $name . ' has been approved and is now on the place\'s page. Thanks for sharing it!', $path );

    } catch( \Throwable $e ) {

      return false;

    }

  }


?>
