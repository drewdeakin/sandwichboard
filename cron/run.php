<?php

  // Command line runner for scheduled jobs. Run from cron on the server, once per schedule:
  //
  //   php /path/to/cron/run.php daily
  //   php /path/to/cron/run.php list
  //
  // It uses the config.json next to it, so each site's copy runs that site's jobs.

  if( PHP_SAPI !== 'cli' ): http_response_code( 404 ); exit; endif;

  date_default_timezone_set( 'Pacific/Auckland' );

  error_reporting( E_ALL );

  require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

  $config = new \Noodlehaus\Config( dirname( __DIR__, 1 ) . '/config.json' );

  $database = new \Medoo\Medoo([
    'type' => 'mysql',
    'host' => $config->get( 'mysql.host' ),
    'database' => $config->get( 'mysql.database' ),
    'username' => $config->get( 'mysql.username' ),
    'password' => $config->get( 'mysql.password' ),
    'port' => $config->get( 'mysql.port' ) ?? null,
    'charset' => 'utf8',
    'error' => PDO::ERRMODE_EXCEPTION,
  ]);

  require_once dirname( __DIR__, 1 ) . '/lib/site.php';
  require_once dirname( __DIR__, 1 ) . '/lib/cron.php';

  cron_load( $config->get( 'site.modules' ) ?? [ ] );

  exit( cron_main( $argv ) );

?>
