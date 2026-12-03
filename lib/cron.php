<?php

  // Scheduled jobs, shared by every site.
  // A job is a function that does one piece of upkeep. Sites register their jobs from modules/<site>/cron.php:
  //
  //   cron_register( 'place-ratings', [ 'label' => 'Recalculate star ratings', 'schedule' => 'daily', 'run' => function( ) { ... return 'places=3'; } ] );
  //
  // `schedule` is hourly, daily or weekly. `run` returns a short summary, or throws if it failed.
  // Nothing here knows about any one site; cron/run.php loads the jobs for whatever site.modules lists.

  function cron_schedules( ) {

    return [ 'hourly', 'daily', 'weekly' ];

  }

  function cron_register( string $name, array $job ) {

    $schedule = (string) ( $job['schedule'] ?? '' );

    if( !in_array( $schedule, cron_schedules( ), true ) || !is_callable( $job['run'] ?? null ) || in_array( $name, cron_schedules( ), true ) ):

      throw new \InvalidArgumentException( "Bad cron job '$name'." );

    endif;

    $GLOBALS['cron_jobs'][$name] = [ 'label' => (string) ( $job['label'] ?? $name ), 'schedule' => $schedule, 'run' => $job['run'] ];

  }

  function cron_jobs( ) {

    return $GLOBALS['cron_jobs'] ?? [ ];

  }

  /**
  * Loads modules/<name>/cron.php for each module name that has one (the same names as site.modules).
  */
  function cron_load( array $module_names ) {

    foreach( $module_names as $name ):

      if( !preg_match( '/^[a-z0-9_-]+$/i', (string) $name ) ): continue; endif;

      $file = dirname( __DIR__ ) . "/modules/$name/cron.php";

      if( file_exists( $file ) ): require_once $file; endif;

    endforeach;

  }

  /**
  * Runs one job. Returns [ ok, message ]. A failure never escapes, so one bad job can't stop the others.
  */
  function cron_run( string $name ) {

    $jobs = cron_jobs( );

    if( !isset( $jobs[$name] ) ): return [ false, 'No such job.' ]; endif;

    try {

      return [ true, (string) call_user_func( $jobs[$name]['run'] ) ];

    } catch( \Throwable $e ) {

      return [ false, get_class( $e ) . ': ' . $e->getMessage( ) ];

    }

  }

  /**
  * Command line entry point: `php cron/run.php list | hourly | daily | weekly | <job-name>`.
  * Prints one line per job and returns the exit code (0 all fine, 1 a job failed, 2 bad usage).
  */
  function cron_main( array $argv, $out = null ) {

    $out = $out ?? STDOUT;
    $what = (string) ( $argv[1] ?? '' );
    $jobs = cron_jobs( );

    if( $what === 'list' || $what === '' ):

      foreach( $jobs as $name => $job ): fwrite( $out, str_pad( $name, 20 ) . str_pad( $job['schedule'], 8 ) . $job['label'] . "\n" ); endforeach;

      if( !$jobs ): fwrite( $out, "No jobs for this site.\n" ); endif;

      return $what === '' ? 2 : 0;

    endif;

    if( in_array( $what, cron_schedules( ), true ) ):

      $names = array_keys( array_filter( $jobs, function( $job ) use ( $what ) { return $job['schedule'] === $what; } ) );

    elseif( isset( $jobs[$what] ) ):

      $names = [ $what ];

    else:

      fwrite( $out, "Unknown job or schedule '$what'. Try: list, hourly, daily, weekly or a job name.\n" );

      return 2;

    endif;

    $failed = 0;

    foreach( $names as $name ):

      [ $ok, $message ] = cron_run( $name );

      fwrite( $out, ( $ok ? '[ok] ' : '[failed] ' ) . $name . ': ' . $message . "\n" );

      if( !$ok ): $failed++; endif;

    endforeach;

    return $failed ? 1 : 0;

  }

?>
