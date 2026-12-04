<?php

  // The session cookie: not readable by scripts, not sent on cross-site requests, HTTPS-only on HTTPS
  session_set_cookie_params( [ 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== 'off' ] );

  session_start( );

  date_default_timezone_set( 'Pacific/Auckland' );

  ini_set( 'display_errors', '1' );
  ini_set( 'display_startup_errors', '1' );
  error_reporting( E_ALL );

  $sitemap = [ 'help' => [
    'title' => 'Help',
      'children' => [
        [ 'title' => 'Terms and Conditions', 'url' => '/help/terms-and-conditions/', 'priority' => 0.1, 'freq' => 'yearly' ],
        [ 'title' => 'Privacy Policy', 'url' => '/help/privacy-policy/', 'priority' => 0.1, 'freq' => 'yearly' ],
        [ 'title' => 'Cookie Policy', 'url' => '/help/cookie-policy/', 'priority' => 0.1, 'freq' => 'yearly' ],
      ],
    ],
  ];

  // Composer

  require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

  // Config

  $config = new \Noodlehaus\Config( dirname( __DIR__, 1 ) . '/config.json' );

  // Database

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

  // Template

  $loader = new \Twig\Loader\FilesystemLoader( dirname( __DIR__, 1 ) . '/templates/' );

  $template = new \Twig\Environment( $loader, [
  	'debug' => true,
  	'cache' => dirname( __DIR__, 1 ) . '/cache',
  	'auto_reload' => true,
  ]);

  $template->addGlobal( 'site', $config->get( 'site' ) );

  // Router

  $router = new \Bramus\Router\Router( );

  // Visitor IP, CSRF, rate limits and safe cookies

  require dirname( __DIR__, 1 ) . '/lib/security.php';

  // Helpers, database checks and email that every site shares
  // (Each module also requires what it uses, once, so load order never matters)

  require_once dirname( __DIR__, 1 ) . '/lib/site.php';
  require_once dirname( __DIR__, 1 ) . '/lib/schema.php';
  require_once dirname( __DIR__, 1 ) . '/lib/notify.php';
  require_once dirname( __DIR__, 1 ) . '/lib/maintenance.php';

  $router->set404( function( ) {

    header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

  });

  // Functions

  function generate_key( $length = 10 ) {

  	$characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
  	$charactersLength = strlen( $characters);
  	$string = '';

  	for( $i = 0; $i < $length; $i++ ):

  		$string .= $characters[random_int( 0, $charactersLength - 1 )];

  	endfor;

  	return $string;

  }

  /* Notifications */

  function flash_set( string $type, string $message ): void {

    $_SESSION['flash'] = [ 'type' => $type, 'message' => $message ];

  }

  /* User */

  function user( ) {

    global $database;

    $user_key = $_COOKIE['user_key'] ?? null;
    $session_key = $_COOKIE['session_key'] ?? null;

    if( $database->has( 'session', [
      "[>]user" => "user_id"
    ], [
      "user_key" => $user_key,
      "session_key" => $session_key,
      "session_created[>=]" => time( ) - 86400 * 1,
    ] ) ):

    // Keep the cookies fresh
    auth_cookie( 'user_key', $user_key, time( ) + 21600 );
    auth_cookie( 'session_key', $session_key, time( ) + 21600 );

    $user = $database->get( 'user', [ "user_id(id)" ], [ "user_key" => $user_key ] );

    // Update user last active
    $database->update( 'user', [ "user_updated" => time( ) ], [ "user_id" => $user["id"] ] );

    return [ "key" => md5( $user_key ) ];

    else:

      return false;

    endif;

  }

  function user_role( ) {

  	global $database;

  	$user_key = $_COOKIE['user_key'] ?? null;
  	$session_key = $_COOKIE['session_key'] ?? null;

  	if(  $database->has( 'session', [
      "[>]user" => "user_id"
    ], [
      "user_key" => $user_key,
      "session_key" => $session_key
    ] ) ):

		$session = $database->get( 'session', [ "user_id" ], [ "session_key" => $session_key ] );

		$user = $database->get( 'user', [ "role_id" ], [ "user_id" => $session["user_id"] ] );

		return $user["role_id"];

  	else:

  		return false;

  	endif;

  }

  function current_user_id( ) {

    global $database;

    $session_key = $_COOKIE['session_key'] ?? null;

    $session = $database->get( 'session', [ "user_id" ], [ "session_key" => $session_key ] );

    return $session["user_id"] ?? null;

  }

  // Core + Modules

  function section_options( array $section ) {

    global $database;

    $options = [];

    foreach( $section['fields'] as $name => $field ):

      if( ( $field['type'] ?? null ) === 'relation' ):

        $options[$name] = $database->select( $field['source_table'], [
          $field['value_column'],
          $field['label_column'],
        ], $field['where'] ?? [] );

      endif;

    endforeach;

    return $options;

  }

  function section_validator( array $section, array $post ) {

    $validator = new \Valitron\Validator( $post );

    $labels = [];

    foreach( $section['fields'] as $name => $field ):

      $labels[$name] = $field['label'];

      foreach( $field['rules'] ?? [] as $rule ):

        if( is_array( $rule ) ):

          $rule_name = array_shift( $rule );

          $validator->rule( $rule_name, $name, ...$rule );

        else:

          $validator->rule( $rule, $name );

        endif;

      endforeach;

      if( ( $field['type'] ?? null ) === 'relation' ):

        $validator->rule(function( $field_name, $value ) use ( $field ) {

          global $database;

          if( $value === null || $value === '' ) return true; // 'required' rule catches empty

          return $database->has( $field['source_table'], array_merge( [ $field['value_column'] => $value ], $field['where'] ?? [] ) );

        }, $name )->message( "{$field['label']} is not valid." );

      endif;

      if( isset( $field['validate'] ) ):

        $validator->rule( $field['validate'], $name )->message( $field['validate_message'] ?? "{$field['label']} is invalid." );

      endif;

    endforeach;

    $validator->labels( $labels );

    return $validator;

  }

  function section_row( array $section, array $post ) {

    $generator = new \Ausi\SlugGenerator\SlugGenerator;

    $row = [];

    foreach( $section['fields'] as $name => $field ):

      $row[$name] = $post[$name] ?? null;

      if( isset( $field['slug_into'] ) ):

        $row[ $field['slug_into'] ] = $generator->generate( $post[$name] ?? '', [ 'ignoreChars' => "'" ] );

      endif;

    endforeach;

    if( isset( $section['derive'] ) ):

      $row = array_merge( $row, $section['derive']( $post ) );

    endif;

    return $row;

  }

  function register_section( $router, array $section ) {

    $router->mount( "/admin/{$section['slug']}", function( ) use ( $router, $section ) {

      // List

      $router->get( '/', function( ) use ( $section ) {

        if( !user( ) || user_role( ) > $section['min_role'] ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        global $database, $template;

        $columns = $section['columns'] ?? '*';

        // Search — only fields the definition explicitly lists via 'search'

        $search = trim( $_GET['q'] ?? '' );

        $where = [];

        if( $search !== '' && !empty( $section['search'] ) ):

          $or = [];

          foreach( $section['search'] as $search_field ):

            $or[ $search_field . '[~]' ] = $search;

          endforeach;

          $where['OR'] = $or;

        endif;

        // Total + page count, computed before ORDER/LIMIT are added to $where

        $total = isset( $section['joins'] ) ? $database->count( $section['table'], $section['joins'], '*', $where ) : $database->count( $section['table'], $where );

        $per_page = 25;
        $total_pages = max( 1, (int) ceil( $total / $per_page ) );
        $page = max( 1, min( $total_pages, (int) ( $_GET['page'] ?? 1 ) ) );

        // Sort — whitelisted against list_columns, never $_GET passed straight through.
        // 'sort_key' lets a joined display column (e.g. City's region_name) order by
        // something different from its display key, if that's ever needed — falls
        // back to the same key when not set.

        $sortable = [];

        foreach( $section['list_columns'] as $column ):

          if( !empty( $column['sortable'] ) ):

            $sortable[ $column['key'] ] = $column['sort_key'] ?? $column['key'];

          endif;

        endforeach;

        $sort = $_GET['sort'] ?? null;
        $dir = strtolower( $_GET['dir'] ?? 'asc' ) === 'desc' ? 'DESC' : 'ASC';

        if( $sort && isset( $sortable[$sort] ) ):

          $where['ORDER'] = [ $sortable[$sort] => $dir ];

        endif;

        $where['LIMIT'] = [ ( $page - 1 ) * $per_page, $per_page ];

        $data = isset( $section['joins'] ) ? $database->select( $section['table'], $section['joins'], $columns, $where ) : $database->select( $section['table'], $columns, $where );

        $pagination = [ 'page' => $page, 'total_pages' => $total_pages, 'total' => $total ];
        $sort_state = [ 'sort' => $sort, 'dir' => strtolower( $dir ), 'q' => $search ];

        echo $template->render( 'admin/section/homepage.twig', compact( 'section', 'data', 'pagination', 'sort_state' ) );

      });

      // Add

      $router->get( '/add', function( ) use ( $section ) {

        if( !user( ) || user_role( ) > $section['min_role'] ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        global $template;

        $form['value'] = [];
        $options = section_options( $section );

        echo $template->render( 'admin/section/edit.twig', compact( 'section', 'form', 'options' ) );

      });

      $router->post( '/add', function( ) use ( $section ) {

        if( !user( ) || user_role( ) > $section['min_role'] ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        global $database, $template;

        $validator = section_validator( $section, $_POST );

        if( $validator->validate( ) ):

          $row = section_row( $section, $_POST );

          if( isset( $section['timestamps']['created'] ) ):
            $row[ $section['timestamps']['created'] ] = time( );
          endif;

          if( isset( $section['timestamps']['updated'] ) ):
            $row[ $section['timestamps']['updated'] ] = time( );
          endif;

          $database->insert( $section['table'], $row );

          $id = $database->id( );

          flash_set( 'success', "{$section['label']} has been created" );

          header( "Location: /admin/{$section['slug']}/$id/edit" );

        else:

          $form['value'] = $_POST;
          $form['error'] = $validator->errors( );
          $options = section_options( $section );

          echo $template->render( 'admin/section/edit.twig', compact( 'section', 'form', 'options' ) );

        endif;

      });

      // Edit

      $router->get( '/(\d+)/edit', function( $id ) use ( $section ) {

        if( !user( ) || user_role( ) > $section['min_role'] ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        global $database, $template;

        $toast = $_SESSION['flash'] ?? [];
        unset( $_SESSION['flash'] );

        $item = $database->get( $section['table'], '*', [ $section['primary_key'] => $id ] );

        if( !$item ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        $form['value'] = $item;
        $options = section_options( $section );

        echo $template->render( 'admin/section/edit.twig', compact( 'section', 'item', 'form', 'options', 'toast' ) );

      });

      $router->post( '/(\d+)/edit', function( $id ) use ( $section ) {

        if( !user( ) || user_role( ) > $section['min_role'] ):

          header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

          return;

        endif;

        global $database, $template;

        $validator = section_validator( $section, $_POST );

        if( $validator->validate( ) ):

          $row = section_row( $section, $_POST );

          if( isset( $section['timestamps']['updated'] ) ):
            $row[ $section['timestamps']['updated'] ] = time( );
          endif;

          $database->update( $section['table'], $row, [ $section['primary_key'] => $id ] );

          flash_set( 'success', "{$section['label']} has been updated" );

          header( "Location: /admin/{$section['slug']}/$id/edit" );

        else:

          $item = $database->get( $section['table'], '*', [ $section['primary_key'] => $id ] );

          $form['value'] = $_POST;
          $form['error'] = $validator->errors( );
          $options = section_options( $section );

          echo $template->render( 'admin/section/edit.twig', compact( 'section', 'item', 'form', 'options' ) );

        endif;

      });

    });

  }

  foreach( glob( dirname( __DIR__, 1 ) . '/core/*.php' ) as $section_file ) {

    $section = require $section_file;

    register_section( $router, $section );

    if( isset( $section['dashboard'] ) ):

      $manage[ $section['slug'] ] = array_merge( $section['dashboard'], [
        'label' => $section['label'],
        'href'  => "/admin/{$section['slug']}/",
      ]);

    endif;

  }

  // Maintenance mode: visitors see "back soon", signed-in admins carry on (lib/maintenance.php)
  maintenance_gate( );

  foreach( $config->get( 'site.modules' ) ?? [] as $module_name ) {

    $module_file = dirname( __DIR__, 1 ) . "/modules/$module_name.php";

    if( file_exists( $module_file ) ):

      require_once $module_file;

    endif;

  }

  // Manage > Setup goes last on the dashboard, after whatever the modules added
  if( isset( $manage['setup'] ) ):

    $setup_tile = $manage['setup'];

    unset( $manage['setup'] );

    $manage['setup'] = $setup_tile;

  endif;

  // Account

  function reset_request_ip( ) {

    return client_ip( );

  }

  function account_log( ?int $user_id, string $action ) {

    global $database;

    $database->insert( 'account_log', [
      "user_id" => $user_id,
      "account_log_action" => $action,
      "account_log_ip" => reset_request_ip( ),
      "account_log_created" => time( ),
    ]);

  }

  $router->mount( '/account', function( ) use ( $router ) {

    $router->get( '/', function( ) {

  		global $database, $template;

  		if( !user( ) ):

  			header( 'Location: /login/' );

  		else:

  			$user_key = $_COOKIE['user_key'] ?? null;

  			$account = $database->get( 'user', [ "user_email(email)" ], [ "user_key" => $user_key ] );

  			echo $template->render( 'user/account.twig', [
  				"account" => $account,
  			]);

  		endif;

  	});

    $router->post( '/email', function( ) {

  		global $database, $template;

  		if( !user( ) ):

  			header( 'Location: /login/' );

  			return;

  		endif;

  		$user_key = $_COOKIE['user_key'] ?? null;
  		$current = $database->get( 'user', [ "user_id(id)", "user_email(email)" ], [ "user_key" => $user_key ] );

  		$validator = new Valitron\Validator( $_POST );

  		$validator->rule( "required", [ "user_email", "user_password" ] );
  		$validator->rule( "email", "user_email" );

  		$validator->rule(function ( $field, $value, $params, $fields ) use ( $current ) {

  				global $database;

  				if( $value === $current["email"] ) return true;

  				return !$database->has( 'user', [ "user_email" => $value ] );

  			}, "user_email" )->message( 'An account with that email address already exists.' );

  		$validator->labels([
  			"user_email" => "Email Address",
  			"user_password" => "Current Password",
  		]);

  		if( $validator->validate( ) ):

  			$stored = $database->get( 'user', [ "user_password(password)" ], [ "user_id" => $current['id'] ] );

  			if( password_verify( $_POST['user_password'], $stored["password"] ) ):

  				$database->update( 'user', [
  					"user_email" => $_POST["user_email"],
  				], [
  					"user_id" => $current['id'],
  				]);

          account_log( $current['id'], "email_updated" );

  				echo $template->render( 'user/account.twig', [
  					'account' => [ 'email' => $_POST['user_email'] ],
  					'toast' => [
              'section' => 'email',
  						'type' => 'success',
              'message' => 'Your email address has been updated.',
  					],
  				]);

  			else:

          account_log( $current['id'], 'email_update_failed' );

  				echo $template->render( 'user/account.twig', [
  					'account' => $current,
  					'toast' => [
              'section' => 'email',
  						'type' => 'error',
  						'message' => 'That password doesn\’t look right. Give it another go?',
  					],
  				]);

  			endif;

  		else:

  			echo $template->render( 'user/account.twig', [
  				'account' => $current,
  				'form' => [
  					'error' => $validator->errors( ),
  				],
  			]);

  		endif;

  	});

    $router->post( '/password', function( ) {

  		global $database, $template;

  		if( !user( ) ):

  			header( 'Location: /login/' );

  			return;

  		endif;

  		$user_key = $_COOKIE['user_key'] ?? null;
  		$current = $database->get( 'user', [ "user_id(id)", "user_email(email)", "user_password(password)" ], [ "user_key" => $user_key ] );

  		$validator = new Valitron\Validator( $_POST );

  		$validator->rule( "required", [ "user_password_current", "user_password_new", "user_password_confirm" ] );
  		$validator->rule( "lengthMin", "user_password_new", function_exists( 'password_min_length' ) ? password_min_length( ) : 6 );
  		$validator->rule( "equals", "user_password_confirm", "user_password_new" );

  		$validator->labels([
  			"user_password_current" => "Current Password",
  			"user_password_new" => "New Password",
  			"user_password_confirm" => "Confirm New Password",
  		]);

  		if( $validator->validate( ) && password_verify( $_POST["user_password_current"], $current['password'] ) ):

  			$database->update( 'user', [
  				"user_password" => password_hash( $_POST["user_password_new"], PASSWORD_DEFAULT ),
  			], [
  				"user_id" => $current['id'],
  			]);

        account_log( $current['id'], "password_updated" );

        // Anyone else signed in to this account (another device, or someone who found the old password) is signed out
        $database->delete( 'session', [ 'user_id' => $current['id'], 'session_key[!]' => (string) ( $_COOKIE['session_key'] ?? '' ) ] );

  			echo $template->render( 'user/account.twig', [
  				"account" => $current,
  				"toast" => [
            "section" => "password",
  					"type" => "success",
            "message" => "Your password has been updated.",
  				],
  			]);

  		else:

        account_log( $current['id'], "password_update_failed" );

  			echo $template->render( 'user/account.twig', [
  				"account" => $current,
  				"toast" => [
            "section" => "password",
  					"type" => "error",
  					"message" => "Please check your current password and try again.",
  				],
  				"form" => [
  					"error" => $validator->errors( ),
  				],
  			]);

  		endif;

  	});

    $router->post( '/delete', function( ) {

  		global $database, $template;

  		if( !user( ) ):

  			header( 'Location: /login/' );

  			return;

  		endif;

  		$user_key = $_COOKIE['user_key'] ?? null;
  		$current = $database->get( 'user', [ 'user_id(id)', 'user_email(email)', 'user_password(password)' ], [ 'user_key' => $user_key ] );

  		$validator = new Valitron\Validator( $_POST );

  		$validator->rule( 'required', 'user_password_delete' );

  		$validator->labels([
  			'user_password_delete' => 'Current Password',
  		]);

  		if( $validator->validate( ) && password_verify( $_POST['user_password_delete'], $current['password'] ) ):

        account_log( $current['id'], "account_deleted" );

  			$deleted = [
  				'user_email' => null,
  				'user_password' => password_hash( bin2hex( random_bytes( 32 ) ), PASSWORD_DEFAULT ),
  				'user_key' => generate_key( ),
  				'user_reset_key' => null,
  				'user_reset_expires' => null,
  				'user_deleted' => time( ),
  			];

  			// A module can clear its own columns too (e.g. Sandwichboard's username)
  			if( function_exists( 'account_delete_fields' ) ):

  				$deleted = array_merge( $deleted, account_delete_fields( ) );

  			endif;

  			$database->update( 'user', $deleted, [
  				'user_id' => $current['id'],
  			]);

  			// Adjust "session" / "user_id" below to match your actual session table + column names
  			$database->delete( 'session', [ 'user_id' => $current['id'] ] );

  			auth_cookie( 'user_key', '', time( ) - 3600, true );
  			auth_cookie( 'session_key', '', time( ) - 3600, true );

  			header( 'Location: /' );

  		else:

        account_log( $current['id'], 'account_delete_failed' );

  			echo $template->render( 'user/account.twig', [
  				'account' => $current,
  				'toast' => [
            'section' => 'delete',
  					'type' => 'error',
  					'message' => 'That password doesn\’t look right. Give it another go?',
  				],
  				'form' => [
  					'error' => $validator->errors( ),
  				],
  			]);

  		endif;

  	});

  });

  // Admin

  $router->mount( '/admin', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      if( user( ) && user_role( ) <= 2 ):

        global $template, $manage;

        $resolved = [];

        foreach( $manage as $key => $tile ):

          $resolved[$key] = $tile;
          $resolved[$key]['count'] = is_callable( $tile['count'] ) ? $tile['count']( ) : $tile['count'];

        endforeach;

        echo $template->render( 'admin/homepage.twig', [ 'manage' => $resolved ] );

      else:

        header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

      endif;

    });

  });

  // Help

  $router->mount( '/help', function( ) use ( $router ) {

    $router->get( '/([a-z0-9_-]+)', function( $help_slug ) {

      global $database, $template;

      $help = $database->get( 'help', [ 'help_name', 'help_page' ], [ 'help_slug' => $help_slug ]);

      if( !$help ):

        header( $_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found' );

        return;

      endif;

      $Parsedown = new Parsedown();

      $help['help_page'] = $Parsedown->text( $help['help_page'] );

      echo $template->render( 'help/page.twig', compact( 'help' ) );

    });

    $router->get( '/', function( ) {

      global $database, $template;

      $faqs = $database->select( 'category', '*', [ 'category_type' => 'faq' ] );

      foreach( $faqs as $key => $value ):

        $questions = $database->select( 'faq_question', '*', [ 'category_id' => $value['category_id'] ] );

        foreach( $questions as $question_key => $question_value ):

          $Parsedown = new Parsedown();

          $questions[$question_key]['faq_answer'] = $Parsedown->text( $question_value['faq_answer'] );

        endforeach;

        $faqs[$key]['questions'] = $questions;

      endforeach;

      echo $template->render( 'help/homepage.twig', compact( 'faqs' ) );

    });

  });

  // Login

  $router->mount( '/login', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      if( user( ) ):

        header( 'Location: /account/' );

      else:

        global $template;

        echo $template->render( 'user/login.twig' );

      endif;

    });

    $router->post( '/', function ( ) {

  		global $database;
  		global $template;

  		if( user( ) ):

   			header( 'Location: /account/' );

  		else:

   			// Too many wrong passwords from this address, or against this account, in the last 15 minutes
   			$login_ip = client_ip( );
   			$login_email_key = rate_key( (string) ( $_POST['user_email'] ?? '' ) );

   			if( rate_limited( 'login_ip', $login_ip, 20, 900 ) || rate_limited( 'login_email', $login_email_key, 8, 900 ) ):

  				rate_limit_reject( );

  				unset( $_POST['user_password'] );

  				echo $template->render( 'user/login.twig', [
   					'form' => [ 'value' => $_POST ],
   					'toast' => [ 'type' => 'warning', 'message' => 'Too many attempts. Please wait a few minutes and try again.' ],
  				]);

  				return;

   			endif;

   			$validator = new Valitron\Validator( $_POST);

   			$validator->rule( 'required', [ 'user_email', 'user_password' ] );

   			$validator->rule( 'email', 'user_email' );

   			$validator->labels([
  				'user_email' => 'Email Address',
  				'user_password' => 'Password',
   			]);

   			if( $validator->validate( ) ):

  				if( $database->has( 'user', [ 'user_email' => $_POST['user_email'] ] ) ):

   					$user = $database->get( 'user', [ 'user_id(id)', 'user_password(password)' ], [ 'user_email' => $_POST['user_email'] ] );

   					if( password_verify( $_POST['user_password'], $user['password'] ) ):

  						$user = $database->get( 'user', [ 'user_id(id)', 'user_key(key)' ], [ 'user_email' => $_POST['user_email'] ] );

  						$session_key = generate_key( );

  						// A new PHP session id on login, so one set before logging in can't be reused
  						if( session_status( ) === PHP_SESSION_ACTIVE && !headers_sent( ) ): session_regenerate_id( true ); endif;

  						auth_cookie( 'user_key', $user['key'], time( ) + 21600 );
  						auth_cookie( 'session_key', $session_key, time( ) + 21600 );

  						$database->insert( 'session', [
   							'user_id' => $user['id'],
   							'session_key' => $session_key,
   							'session_created' => time( ),
  						]);

  						header( 'Location: /' );

   					else:

  						rate_record( 'login_ip', $login_ip );
  						rate_record( 'login_email', $login_email_key );

  						unset( $_POST['user_password'] );

  						echo $template->render( 'user/login.twig', [
   							'form' => [
  								'value' => $_POST,
   							],
   							'toast' => [
  								'type' => 'warning',
  								'message' => 'Oops! That email or password doesn\'t look right. Give it another go?',
                  'actions' => [
                    [
                      'href' => '/password/forgot/',
                      'label' => 'Forgotten your password?'
                    ]
                  ]
   							],
  						]);

   					endif;

  				else:

   					rate_record( 'login_ip', $login_ip );
   					rate_record( 'login_email', $login_email_key );

   					// Same time and same words as a wrong password, so this page can't be used to find out who has an account
   					password_verify( (string) $_POST['user_password'], '$2y$10$' . str_repeat( 'a', 53 ) );

   					unset( $_POST['user_password'] );

   					echo $template->render( 'user/login.twig', [
  						'form' => [
   					  'value' => $_POST,
  						],
  						'toast' => [
   							'type' => 'warning',
   							'message' => 'Oops! That email or password doesn\'t look right. Give it another go?',
                'actions' => [
                  [
                    'href' => '/password/forgot/',
                    'label' => 'Forgotten your password?'
                  ]
                ]
  						],
   					]);

  				endif;

   			else:

  				unset( $_POST['user_password'] );

  				echo $template->render( 'user/login.twig', [
   					'form' => [
  						'error' => $validator->errors( ),
  						'value' => $_POST,
   					],
  				]);

   			endif;

  		endif;

   	});

  });

  // Logout

  function perform_logout( ) {

  	global $database;

  	if( user( ) ):

  		$user_key = $_COOKIE['user_key'] ?? null;
  		$session_key = $_COOKIE['session_key'] ?? null;

  		$user = $database->get( 'user', [ 'user_id(id)' ], [ 'user_key' => $user_key ] );

  		if( $database->has( 'session', [ 'user_id' => $user['id'], 'session_key' => $session_key ] ) ):

  			$database->delete( 'session', [ 'user_id' => $user['id'], 'session_key' => $session_key ] );

  		endif;

  		auth_cookie( 'user_key', '', time( ) - 600, true );
  		auth_cookie( 'session_key', '', time( ) - 600, true );

  	endif;

  	header( 'Location: /' );

  }

  // A link or page on another site mustn't be able to log someone out: a cross-site request gets a confirmation
  // button instead. Ordinary links on this site (and browsers that don't say where a request came from) log out at once.
  $router->get( '/logout', function ( ) {

  	if( ( $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '' ) === 'cross-site' && user( ) ):

  		echo '<!doctype html><meta charset="utf-8"><title>Log out</title><form method="post" action="/logout">' . csrf_field( ) . '<p>Log out?</p><button type="submit">Log out</button> <a href="/">Cancel</a></form>';

  		return;

  	endif;

  	perform_logout( );

  });

  $router->post( '/logout', function ( ) {

  	perform_logout( );

  });

  // Password

  $router->mount( '/password', function( ) use ( $router ) {

    // Forgot

    $router->mount( '/forgot', function( ) use ( $router ) {

      $router->get( '/', function( ) {

      });

      $router->post( '/', function( ) {

      });

    });

    // Reset

    $router->mount( '/reset', function( ) use ( $router ) {

      $router->get( '/', function( ) {

      });

    });

  });

  // Register

  $router->mount( '/register', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      if( user( ) ):

        header( 'Location: /account/' );

      else:

        global $template;

        echo $template->render( 'user/register.twig' );

      endif;

    });

    $router->post( '/', function ( ) {

      if( user( ) ):

        header( 'Location: /account/' );

      else:

    		global $config, $database, $template;

    		// Sign-up attempts per address, always on
    		if( function_exists( 'rate_allow' ) && !rate_allow( 'register_ip', client_ip( ), 20, 3600 ) ):

    			echo $template->render( 'user/register.twig', [ 'toast' => [ 'type' => 'error', 'message' => 'Too many attempts from this address. Please try again later.' ] ] );

    			return;

    		endif;

    		if( empty( $_POST['user_name'] ) ):

    			$_POST['user_name'] = '';

    		endif;

    		if( empty( $_POST['user_email'] ) ):

    			$_POST['user_email'] = '';

    		endif;

    		$validator = new Valitron\Validator( $_POST );

    		$validator->rule( 'required', [ 'user_email', 'user_password' ] );

    		$validator->rule( 'email', 'user_email' );

    		// Does email address already exist?

    		$validator->rule(function ( $field, $value, $params, $fields ) {

    				global $database;

    				if( $database->has( 'user', [ 'user_email' => $_POST['user_email'] ] ) ):

    					return false;

    				else:

    					return true;

    				endif;

    			}, 'user_email' )->message( 'An account with that email address exists. Would you like to <a href=\'/login/\'>log in</a>?' );

    		$validator->rule( 'lengthMin', 'user_password', password_min_length( ) );

    		$validator->rule( 'lengthMax', 'user_password', 72 );

    		$validator->labels([
    			'user_email' => 'Email Address',
    			'user_password' => 'Password',
    		]);

    		// Sites with usernames (modules/members.php) ask for one at sign-up
    		$username = null;
    		$username_error = null;

    		if( function_exists( 'username_validate' ) && function_exists( 'site_has_feature' ) && site_has_feature( 'usernames' ) ):

    			$username_input = trim( (string) ( $_POST['user_username'] ?? '' ) );

    			if( $username_input === '' ):

    				$username_error = 'Choose a username.';

    			else:

    				[ $username_error, $username ] = username_validate( $username_input, 0 );

    			endif;

    		endif;

    		$valid = $validator->validate( );
    		$errors = $validator->errors( );

    		if( $username_error ): $errors['user_username'] = [ $username_error ]; $valid = false; endif;

    		if( $valid ):

    			$user_key = generate_key( );

    			try {

    				$database->insert( 'user', [
    					'user_key' => $user_key,
    					'user_email' => $_POST['user_email'],
    					'user_password' => password_hash( $_POST['user_password'], PASSWORD_DEFAULT, ),
    					'user_created' => time( ),
    					'user_updated' => time( ),
    				] + ( $username !== null ? [ 'user_username' => $username ] : [ ] ) );

    			} catch( \Throwable $e ) {

    				// Two people racing for the same email address or username
    				echo $template->render( 'user/register.twig', [
    					'form' => [ 'error' => [ 'user_email' => [ 'That email address or username was just taken. Please check and try again.' ] ], 'value' => $_POST ],
    				]);

    				return;

    			}

    			$user_id = $database->id( );

    			account_log( (int) $user_id, 'account_registered' );

    			$session_key = generate_key( );

    			auth_cookie( 'user_key', $user_key, time( ) + 21600 );
    			auth_cookie( 'session_key', $session_key, time( ) + 21600 );

    			$database->insert( 'session', [
    				'user_id' => $user_id,
    				'session_key' => $session_key,
    				'session_created' => time( ),
    			]);

    			header( 'Location: /' );

    		else:

    			echo $template->render( 'user/register.twig', [
    				'form' => [
    					'error' => $errors,
    					'value' => $_POST,
    				],
    			]);

    		endif;

      endif;

  	});

  });

  // Sitemap

  $router->get( '/sitemap', function( ) {

    global $sitemap, $template;

    echo $template->render( 'sitemap.twig', compact( 'sitemap' ) );

  });

  $router->run( );

?>
