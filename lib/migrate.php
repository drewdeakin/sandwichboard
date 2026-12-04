<?php

  // Database updates. Numbered SQL files in sql/migrations/ are applied in order, once each, and recorded in the
  // `migration` table. File names are  NNNN-<scope>-<what>.sql  where <scope> is `all` or a name from site.modules,
  // so each site only runs the files that are meant for it. Used by bin/update.php.

  function migrate_dir( ) {

    return dirname( __DIR__ ) . '/sql/migrations';

  }

  /**
  * The migration files this site should have, as [ name => path ] in order. $modules is site.modules.
  */
  function migrate_files( array $modules ) {

    $scopes = array_merge( [ 'all' ], array_map( 'strval', $modules ) );
    $files = [ ];

    foreach( glob( migrate_dir( ) . '/*.sql' ) ?: [ ] as $path ):

      $name = basename( $path, '.sql' );

      if( preg_match( '/^(\d{4})-([a-z0-9_]+)-/i', $name, $m ) && in_array( $m[2], $scopes, true ) ): $files[$name] = $path; endif;

    endforeach;

    ksort( $files );

    return $files;

  }

  function migrate_table( ) {

    global $database;

    $database->pdo->exec( 'CREATE TABLE IF NOT EXISTS migration ( migration_name varchar(120) NOT NULL, migration_applied int unsigned NOT NULL, PRIMARY KEY (migration_name) )' );

  }

  function migrate_applied( ) {

    global $database;

    try {

      return $database->select( 'migration', 'migration_name' ) ?: [ ];

    } catch( \Throwable $e ) {

      return [ ];

    }

  }

  function migrate_pending( array $modules ) {

    $done = array_flip( migrate_applied( ) );

    return array_diff_key( migrate_files( $modules ), $done );

  }

  /**
  * Splits SQL into statements at semicolons, ignoring -- and # and block comments and anything inside quotes.
  */
  function migrate_split( string $sql ) {

    $statements = [ ];
    $current = '';
    $quote = '';
    $length = strlen( $sql );

    for( $i = 0; $i < $length; $i++ ):

      $c = $sql[$i];
      $next = $i + 1 < $length ? $sql[$i + 1] : '';

      if( $quote !== '' ):

        $current .= $c;

        if( $c === '\\' && $quote !== '`' && $i + 1 < $length ): $current .= $next; $i++;
        elseif( $c === $quote ): $quote = '';
        endif;

        continue;

      endif;

      if( $c === '\'' || $c === '"' || $c === '`' ): $quote = $c; $current .= $c; continue; endif;

      if( ( $c === '-' && $next === '-' && ( $i + 2 >= $length || ctype_space( $sql[$i + 2] ) ) ) || $c === '#' ):

        while( $i < $length && $sql[$i] !== "\n" ): $i++; endwhile;

        $current .= "\n";

        continue;

      endif;

      if( $c === '/' && $next === '*' ):

        $end = strpos( $sql, '*/', $i + 2 );

        $i = $end === false ? $length : $end + 1;

        $current .= ' ';

        continue;

      endif;

      if( $c === ';' ):

        if( trim( $current ) !== '' ): $statements[] = trim( $current ); endif;

        $current = '';

        continue;

      endif;

      $current .= $c;

    endfor;

    if( trim( $current ) !== '' ): $statements[] = trim( $current ); endif;

    return $statements;

  }

  /**
  * True when the error only means "that's already there" (table, column or index), so re-running is harmless.
  */
  function migrate_already_there( \Throwable $e ) {

    $code = (int) ( $e instanceof \PDOException && isset( $e->errorInfo[1] ) ? $e->errorInfo[1] : 0 );

    if( in_array( $code, [ 1050, 1060, 1061 ], true ) ): return true; endif;

    return (bool) preg_match( '/duplicate column name|already exists|duplicate key name/i', $e->getMessage( ) );

  }

  /**
  * Applies one file. Returns [ ok, lines ]: lines say what happened. Stops at the first real error and records nothing
  * for the file; the earlier statements stay applied (MySQL can't undo table changes), so files are written to be re-run.
  */
  function migrate_apply( string $name, string $path ) {

    global $database;

    $lines = [ ];
    $sql = (string) @file_get_contents( $path );

    if( $sql === '' ): return [ false, [ "Couldn't read $name." ] ]; endif;

    foreach( migrate_split( $sql ) as $n => $statement ):

      try {

        $database->pdo->exec( $statement );

      } catch( \Throwable $e ) {

        if( migrate_already_there( $e ) ):

          $lines[] = 'statement ' . ( $n + 1 ) . ' skipped, already there';

          continue;

        endif;

        $lines[] = 'statement ' . ( $n + 1 ) . ' failed: ' . $e->getMessage( );
        $lines[] = substr( preg_replace( '/\s+/', ' ', $statement ), 0, 160 );

        return [ false, $lines ];

      }

    endforeach;

    $database->insert( 'migration', [ 'migration_name' => $name, 'migration_applied' => time( ) ] );

    return [ true, $lines ];

  }

  /**
  * Dumps the database with mysqldump into backups/. Returns [ ok, message ]. Needs mysqldump on the server.
  */
  function migrate_backup( $config ) {

    $dir = dirname( __DIR__ ) . '/backups';

    if( !is_dir( $dir ) && !@mkdir( $dir, 0750, true ) ): return [ false, "Couldn't create the backups folder." ]; endif;

    $file = $dir . '/' . preg_replace( '/[^a-z0-9_-]/i', '', (string) $config->get( 'mysql.database' ) ) . '-' . date( 'Ymd-His' ) . '.sql';

    $command = [ 'mysqldump', '--single-transaction', '--routines', '-h', (string) $config->get( 'mysql.host' ), '-u', (string) $config->get( 'mysql.username' ) ];

    if( $config->get( 'mysql.port' ) ): $command[] = '-P'; $command[] = (string) $config->get( 'mysql.port' ); endif;

    $command[] = '--result-file=' . $file;
    $command[] = (string) $config->get( 'mysql.database' );

    $env = array_merge( getenv( ), [ 'MYSQL_PWD' => (string) $config->get( 'mysql.password' ) ] );

    $process = @proc_open( $command, [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $pipes, null, $env );

    if( !is_resource( $process ) ): return [ false, "mysqldump isn't available here." ]; endif;

    $error = trim( (string) stream_get_contents( $pipes[2] ) );

    fclose( $pipes[1] );
    fclose( $pipes[2] );

    $code = proc_close( $process );

    if( $code !== 0 || !is_file( $file ) || filesize( $file ) < 100 ):

      @unlink( $file );

      return [ false, 'The backup failed' . ( $error !== '' ? ': ' . $error : '.' ) ];

    endif;

    return [ true, $file ];

  }

  /**
  * Command line entry point for bin/update.php. Returns the exit code.
  *   (nothing)       back up, close the site, apply pending updates, leave the site closed for testing
  *   --skip-backup   same, without the mysqldump step (take your own backup first)
  *   close | open    switch maintenance mode
  *   status          show maintenance mode and pending updates
  */
  function update_main( array $argv, array $modules, $config, $out = null ) {

    $out = $out ?? STDOUT;
    $say = function( string $line ) use ( $out ) { fwrite( $out, $line . "\n" ); };
    $command = (string) ( $argv[1] ?? 'run' );
    $skip_backup = in_array( '--skip-backup', $argv, true );

    if( $command === '--skip-backup' ): $command = 'run'; endif;

    if( $command === 'close' || $command === 'open' ):

      if( !maintenance_set( $command === 'close' ) ): $say( "Couldn't change the maintenance flag. Is the cache folder writable?" ); return 1; endif;

      $say( $command === 'close' ? 'The site is closed. Visitors see the "back soon" page; admins can still sign in.' : 'The site is open.' );

      return 0;

    endif;

    try {

      migrate_table( );

    } catch( \Throwable $e ) {

      $say( "Couldn't reach the database: " . $e->getMessage( ) );

      return 1;

    }

    $pending = migrate_pending( $modules );

    if( $command === 'status' ):

      $say( 'Maintenance mode: ' . ( maintenance_active( ) ? 'ON' : 'off' ) );
      $say( $pending ? 'Updates waiting: ' . implode( ', ', array_keys( $pending ) ) : 'No updates waiting.' );

      return 0;

    endif;

    if( $command !== 'run' ): $say( "Unknown command '$command'. Use: (nothing), --skip-backup, close, open or status." ); return 2; endif;

    $was_closed = maintenance_active( );

    if( !$pending ):

      $say( 'No updates waiting.' . ( $was_closed ? ' The site is still closed: run "php bin/update.php open" when you have tested it.' : '' ) );

      return 0;

    endif;

    $say( count( $pending ) . ' update' . ( count( $pending ) === 1 ? '' : 's' ) . ' waiting: ' . implode( ', ', array_keys( $pending ) ) );

    if( !maintenance_set( true ) ): $say( "Couldn't close the site, so nothing was changed. Is the cache folder writable?" ); return 1; endif;

    if( !$skip_backup ):

      [ $ok, $message ] = migrate_backup( $config );

      if( !$ok ):

        if( !$was_closed ): maintenance_set( false ); endif;

        $say( $message . ' Nothing was changed. Take a backup yourself (cPanel), then run again with --skip-backup.' );

        return 1;

      endif;

      $say( 'Backup saved: ' . $message );

    endif;

    foreach( $pending as $name => $path ):

      [ $ok, $lines ] = migrate_apply( $name, $path );

      foreach( $lines as $line ): $say( '  ' . $line ); endforeach;

      if( !$ok ):

        $say( "[failed] $name" );
        $say( 'Stopped. The site is still closed. Fix the problem and run this again: files already applied are skipped, and this one is safe to re-run.' );

        return 1;

      endif;

      $say( "[ok] $name" );

    endforeach;

    $say( 'All updates applied. The site is still closed to visitors.' );
    $say( 'Sign in as an admin, check Manage > Setup and test the site, then run "php bin/update.php open" (or use the button on Manage > Setup).' );

    return 0;

  }

?>
