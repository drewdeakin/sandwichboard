<?php

  // Sandwichboard's scheduled jobs. Loaded by cron/run.php, and by modules/sandwichboard.php for the web fallback.
  // The Recombee sync goes here too, as its own cron_register() call.

  require_once dirname( __DIR__, 2 ) . '/lib/cron.php';
  require_once __DIR__ . '/ratings.php';

  cron_register( 'place-ratings', [
    'label' => 'Recalculate place star ratings from published reviews',
    'schedule' => 'daily',
    'run' => function( ) {

      $result = place_ratings_recalculate( );

      return 'places=' . $result['places'] . ' reviews=' . $result['reviews'];

    },
  ] );

?>
