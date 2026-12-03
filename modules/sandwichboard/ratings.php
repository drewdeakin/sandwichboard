<?php

  // Place star ratings: pure functions over the database, so the nightly job (cron/run.php) and the admin
  // "Recalculate" button can both use them without loading the site's routes.

  require_once dirname( __DIR__, 2 ) . '/lib/site.php';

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
