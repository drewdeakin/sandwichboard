<?php

  // Applies database updates with the site closed for maintenance. Command line only. See docs/UPDATING.md.
  //
  //   php bin/update.php close                           (before git pull, so no one sees new code on the old database)
  //   php bin/update.php                                 (after git pull: backup, apply updates, stay closed)
  //   php bin/update.php open                            (once you've tested)
  //   php bin/update.php status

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

  require_once dirname( __DIR__, 1 ) . '/lib/maintenance.php';
  require_once dirname( __DIR__, 1 ) . '/lib/migrate.php';

  exit( update_main( $argv, (array) ( $config->get( 'site.modules' ) ?? [ ] ), $config ) );

?>
