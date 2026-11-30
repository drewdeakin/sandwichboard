<?php

  /**
  * Part 8c-2: registration modes, waitlist, invites, Postmark email.
  *
  * Loaded from the end of modules/sandwichboard.php, so it only exists on Sandwichboard.
  * Its /register routes are registered before the core ones in index.php and win (first match).
  *
  * config.json (all optional):
  *   "registration": { "mode": "invite", "invites_per_member": 3, "invite_days": 14, "min_account_days": 7, "password_min": 8 },
  *   "postmark": { "token": "...", "from": "Sandwichboard <hello@sandwichboard.co.nz>", "stream": "outbound" },
  *   "site": { "url": "https://sandwichboard.co.nz", "name": "Sandwichboard" }
  */

  // ===========================================================================
  // Settings
  // ===========================================================================

  function reg_setting( string $key, $default = null ) {

    global $config;

    try {

      $value = ( isset( $config ) && is_object( $config ) ) ? $config->get( $key ) : null;

    } catch( \Throwable $e ) {

      $value = null;

    }

    return $value ?? $default;

  }

  // open: anyone can sign up. invite: needs a code. closed: nobody (not even with a code).
  function registration_mode( ) {

    $mode = (string) reg_setting( 'registration.mode', 'invite' );

    return in_array( $mode, [ 'open', 'invite', 'closed' ], true ) ? $mode : 'invite';

  }

  function invite_settings( ) {

    return [
      'per_member' => max( 0, (int) reg_setting( 'registration.invites_per_member', 3 ) ),
      'days' => max( 1, (int) reg_setting( 'registration.invite_days', 14 ) ),
      'min_account_days' => max( 0, (int) reg_setting( 'registration.min_account_days', 7 ) ),
      'per_day' => 10, // invites a member can create in 24 hours, so cancel-and-resend can't be used to spam
    ];

  }

  // Used by index.php's change-password route as well as registration
  function password_min_length( ) {

    return max( 6, (int) reg_setting( 'registration.password_min', 8 ) );

  }

  function site_base_url( ) {

    $url = reg_setting( 'site.url' );

    if( is_string( $url ) && preg_match( '#^https?://[a-z0-9.-]+(:\d+)?$#i', rtrim( $url, '/' ) ) ):

      return rtrim( $url, '/' );

    endif;

    $host = (string) ( $_SERVER['HTTP_HOST'] ?? '' );

    if( !preg_match( '/^[a-z0-9.-]+(:\d+)?$/i', $host ) ): return ''; endif;

    return ( ( $_SERVER['HTTPS'] ?? '' ) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://' ) . $host;

  }

  function site_display_name( ) {

    return (string) reg_setting( 'site.name', 'Sandwichboard' );

  }

  // ===========================================================================
  // Email (Postmark)
  // ===========================================================================

  /**
  * Sends one email through Postmark. Returns [ bool $ok, string $error ].
  * Tests can set $GLOBALS['mail_transport'] to a callable( $to, $subject, $text, $html ) instead.
  */
  function mail_send( string $to, string $subject, string $text, string $html = '' ) {

    if( isset( $GLOBALS['mail_transport'] ) && is_callable( $GLOBALS['mail_transport'] ) ):

      return call_user_func( $GLOBALS['mail_transport'], $to, $subject, $text, $html );

    endif;

    $token = (string) reg_setting( 'postmark.token', '' );
    $from = (string) reg_setting( 'postmark.from', '' );

    if( $token === '' || $from === '' ): return [ false, 'Email isn\'t set up yet.' ]; endif;

    if( !function_exists( 'curl_init' ) ): return [ false, 'curl isn\'t available.' ]; endif;

    $body = [ 'From' => $from, 'To' => $to, 'Subject' => $subject, 'TextBody' => $text, 'MessageStream' => (string) reg_setting( 'postmark.stream', 'outbound' ) ];

    if( $html !== '' ): $body['HtmlBody'] = $html; endif;

    $ch = curl_init( 'https://api.postmarkapp.com/email' );

    curl_setopt_array( $ch, [
      CURLOPT_POST => true,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 8,
      CURLOPT_CONNECTTIMEOUT => 4,
      CURLOPT_HTTPHEADER => [ 'Accept: application/json', 'Content-Type: application/json', 'X-Postmark-Server-Token: ' . $token ],
      CURLOPT_POSTFIELDS => json_encode( $body ),
    ] );

    $response = curl_exec( $ch );
    $status = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    $err = curl_error( $ch );

    curl_close( $ch );

    if( $response === false ): return [ false, $err ?: 'Couldn\'t reach the email service.' ]; endif;

    $data = json_decode( (string) $response, true );

    if( $status === 200 && is_array( $data ) && (int) ( $data['ErrorCode'] ?? 1 ) === 0 ): return [ true, '' ]; endif;

    return [ false, is_array( $data ) && !empty( $data['Message'] ) ? (string) $data['Message'] : 'The email service refused it.' ];

  }

  function invite_email( string $to, string $link, int $days, ?string $inviter ) {

    $site = site_display_name( );

    $who = $inviter ? $inviter . ' has invited you' : 'You\'ve been invited';

    $text = "$who to join $site.\n\nCreate your account here:\n$link\n\nThis invite works once and expires in $days days. If you weren't expecting it, you can ignore this email.\n";

    $html = '<p>' . htmlspecialchars( $who, ENT_QUOTES ) . ' to join ' . htmlspecialchars( $site, ENT_QUOTES ) . '.</p>'
      . '<p><a href="' . htmlspecialchars( $link, ENT_QUOTES ) . '">Create your account</a></p>'
      . '<p>This invite works once and expires in ' . $days . ' days. If you weren\'t expecting it, you can ignore this email.</p>';

    return mail_send( $to, $inviter ? "$inviter invited you to $site" : "Your invite to $site", $text, $html );

  }

  // ===========================================================================
  // Invite codes
  // ===========================================================================

  // 16 characters from an alphabet without look-alikes (no 0/O, 1/I/L): about 80 bits.
  function invite_code_new( ) {

    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $code = '';

    for( $i = 0; $i < 16; $i++ ): $code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ]; endfor;

    return implode( '-', str_split( $code, 4 ) );

  }

  function invite_code_clean( string $code ) {

    return substr( preg_replace( '/[^A-Z0-9]/', '', strtoupper( $code ) ), 0, 32 );

  }

  // Only a hash of the code is stored, so a code can be shown once and never looked up again.
  function invite_code_hash( string $code ) {

    return hash( 'sha256', invite_code_clean( $code ) );

  }

  function invite_link( string $code ) {

    return site_base_url( ) . '/register/?invite=' . rawurlencode( $code );

  }

  function invite_state( array $row ) {

    if( $row['invite_status'] === 'used' ): return 'used'; endif;
    if( $row['invite_status'] === 'revoked' ): return 'revoked'; endif;
    if( (int) $row['invite_expires'] <= time( ) ): return 'expired'; endif;

    return 'active';

  }

  /**
  * Creates an invite. $inviter is the member's user id, or null for one made by an admin
  * (those don't use anyone's allowance). Returns [ 'id' => , 'code' => , 'expires' => ].
  */
  function invite_create( ?int $inviter, ?string $email, ?int $waitlist_id = null ) {

    global $database;

    $code = invite_code_new( );
    $now = time( );
    $expires = $now + invite_settings( )['days'] * 86400;

    $database->insert( 'invite', [
      'invite_hash' => invite_code_hash( $code ),
      'invite_user_id' => $inviter,
      'invite_email' => $email,
      'invite_status' => 'active',
      'invite_created' => $now,
      'invite_expires' => $expires,
      'invite_waitlist_id' => $waitlist_id,
    ] );

    return [ 'id' => (int) $database->id( ), 'code' => $code, 'expires' => $expires ];

  }

  // The invite row for a code (with 'state'), or null if there's no such code.
  function invite_find( string $code ) {

    global $database;

    $clean = invite_code_clean( $code );

    if( strlen( $clean ) !== 16 ): return null; endif;

    $row = $database->get( 'invite', '*', [ 'invite_hash' => hash( 'sha256', $clean ) ] );

    if( !$row ): return null; endif;

    $row['state'] = invite_state( $row );

    return $row;

  }

  function invite_problem( ?array $invite ) {

    if( !$invite ): return 'That invite code doesn\'t look right. Check it and try again.'; endif;
    if( $invite['state'] === 'used' ): return 'That invite has already been used.'; endif;
    if( $invite['state'] === 'revoked' ): return 'That invite was cancelled. Ask for a new one.'; endif;
    if( $invite['state'] === 'expired' ): return 'That invite has expired. Ask for a new one.'; endif;

    return null;

  }

  // ===========================================================================
  // Member allowance
  // ===========================================================================

  function invite_allowance( int $user_id ) {

    global $database;

    $extra = 0;

    try { $extra = (int) $database->get( 'user', 'user_invite_extra', [ 'user_id' => $user_id ] ); } catch( \Throwable $e ) { }

    return invite_settings( )['per_member'] + max( 0, $extra );

  }

  // Invites that are used, or still waiting and unexpired. Expired, unused and cancelled ones come back.
  function invite_consumed( int $user_id ) {

    global $database;

    return (int) $database->count( 'invite', [ 'invite_user_id' => $user_id, 'invite_status' => 'used' ] )
      + (int) $database->count( 'invite', [ 'invite_user_id' => $user_id, 'invite_status' => 'active', 'invite_expires[>]' => time( ) ] );

  }

  // [ bool $ok, string $reason, int $days_left ]
  function invite_eligibility( array $account ) {

    $min = invite_settings( )['min_account_days'];
    $age_days = (int) floor( ( time( ) - (int) $account['created'] ) / 86400 );

    if( empty( $account['username'] ) ):

      return [ false, 'Choose a username first, then you can invite people.', 0 ];

    endif;

    if( $age_days < $min ):

      $left = $min - $age_days;

      return [ false, 'You can invite people once your account is ' . $min . ' days old. ' . $left . ' day' . ( $left === 1 ? '' : 's' ) . ' to go.', $left ];

    endif;

    return [ true, '', 0 ];

  }

  // What the "Invite people" section of the account page needs. Null (section hidden) if the
  // invite table isn't there yet, so the account page keeps working before the SQL is run.
  function invite_panel( ) {

    try {

      return invite_panel_build( );

    } catch( \Throwable $e ) {

      return null;

    }

  }

  function invite_panel_build( ) {

    global $database;

    $account = review_account( );

    if( !$account ): return null; endif;

    $notice = $_SESSION['invite_notice'] ?? null;
    $reveal = $_SESSION['invite_reveal'] ?? null;
    unset( $_SESSION['invite_notice'], $_SESSION['invite_reveal'] );

    [ $ok, $reason, $days_left ] = invite_eligibility( $account );

    $settings = invite_settings( );
    $allowance = invite_allowance( $account['id'] );
    $consumed = invite_consumed( $account['id'] );

    $items = [];

    try {

      $rows = $database->select( 'invite', [ '[>]user' => [ 'invite_used_by' => 'user_id' ] ], [ 'invite.invite_id', 'invite.invite_email', 'invite.invite_status', 'invite.invite_created', 'invite.invite_expires', 'invite.invite_used_at', 'user.user_username(joined_name)' ], [ 'invite.invite_user_id' => $account['id'], 'ORDER' => [ 'invite.invite_created' => 'DESC', 'invite.invite_id' => 'DESC' ], 'LIMIT' => 20 ] ) ?: [];

    } catch( \Throwable $e ) {

      $rows = [];

    }

    foreach( $rows as $r ):

      $state = invite_state( $r );

      $items[] = [
        'id' => (int) $r['invite_id'],
        'who' => $r['invite_email'] ?: 'Shared link',
        'state' => $state,
        'label' => [ 'active' => 'Waiting', 'used' => 'Joined', 'expired' => 'Expired', 'revoked' => 'Cancelled' ][$state],
        'note' => [
          'active' => 'Sent ' . date( 'j M', (int) $r['invite_created'] ) . ', expires ' . date( 'j M', (int) $r['invite_expires'] ),
          'used' => 'Joined ' . date( 'j M', (int) $r['invite_used_at'] ) . ( $r['joined_name'] ? ' as ' . $r['joined_name'] : '' ),
          'expired' => 'Expired ' . date( 'j M', (int) $r['invite_expires'] ) . ', returned to you',
          'revoked' => 'Cancelled, returned to you',
        ][$state],
        'can_cancel' => $state === 'active',
      ];

    endforeach;

    return [
      'eligible' => $ok,
      'reason' => $reason,
      'days_left' => $days_left,
      'allowance' => $allowance,
      'left' => max( 0, $allowance - $consumed ),
      'days' => $settings['days'],
      'items' => $items,
      'csrf' => review_csrf( ),
      'notice' => $notice,
      'reveal' => $reveal,
    ];

  }

  // ===========================================================================
  // Member routes: send, share and cancel invites
  // ===========================================================================

  function invite_back( string $type, string $message, ?array $reveal = null ) {

    $_SESSION['invite_notice'] = [ 'type' => $type, 'message' => $message ];

    if( $reveal ): $_SESSION['invite_reveal'] = $reveal; endif;

    header( 'Location: /account/#invites' );

  }

  $router->post( '/account/invites', function( ) {

    global $database;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    if( !review_csrf_ok( ) ): invite_back( 'error', 'Your session expired. Please try again.' ); return; endif;

    [ $ok, $reason ] = invite_eligibility( $account );

    if( !$ok ): invite_back( 'error', $reason ); return; endif;

    $settings = invite_settings( );

    if( invite_allowance( $account['id'] ) - invite_consumed( $account['id'] ) <= 0 ):

      invite_back( 'error', 'You\'ve used all your invites.' );

      return;

    endif;

    if( (int) $database->count( 'invite', [ 'invite_user_id' => $account['id'], 'invite_created[>]' => time( ) - 86400 ] ) >= $settings['per_day'] ):

      invite_back( 'error', 'You\'ve created a lot of invites today. Try again tomorrow.' );

      return;

    endif;

    $by_email = ( $_POST['invite_action'] ?? '' ) === 'email';
    $email = null;

    if( $by_email ):

      $email = strtolower( trim( (string) ( $_POST['invite_email'] ?? '' ) ) );

      if( $email === '' || strlen( $email ) > 190 || !filter_var( $email, FILTER_VALIDATE_EMAIL ) ):

        invite_back( 'error', 'Enter a valid email address.' );

        return;

      endif;

      // Don't say which: either way nothing is sent and no invite is used
      if( $database->has( 'user', [ 'user_email' => $email ] ) || invite_waiting_for( $email ) ):

        invite_back( 'error', 'We couldn\'t invite that address. They may already be a member or have an invite waiting.' );

        return;

      endif;

    endif;

    $invite = invite_create( $account['id'], $email );

    // Two requests at once could both pass the check above: the later one gives its invite back
    if( invite_consumed( $account['id'] ) > invite_allowance( $account['id'] ) ):

      $database->delete( 'invite', [ 'invite_id' => $invite['id'] ] );

      invite_back( 'error', 'You\'ve used all your invites.' );

      return;

    endif;

    $link = invite_link( $invite['code'] );

    if( $by_email ):

      [ $sent ] = invite_email( $email, $link, $settings['days'], $account['username'] );

      if( $sent ):

        invite_back( 'success', 'Invite sent to ' . $email . '.' );

      else:

        invite_back( 'warning', 'We couldn\'t send the email, so the invite is ready to share yourself.', [ 'link' => $link, 'days' => $settings['days'] ] );

      endif;

    else:

      invite_back( 'success', 'Your invite link is ready.', [ 'link' => $link, 'days' => $settings['days'] ] );

    endif;

  });

  $router->post( '/account/invites/(\d+)/cancel', function( $id ) {

    global $database;

    $account = review_account( );

    if( !$account ): header( 'Location: /login/' ); return; endif;

    if( !review_csrf_ok( ) ): invite_back( 'error', 'Your session expired. Please try again.' ); return; endif;

    $row = $database->get( 'invite', '*', [ 'invite_id' => (int) $id, 'invite_user_id' => $account['id'] ] );

    if( $row && invite_state( $row ) === 'active' ):

      $database->update( 'invite', [ 'invite_status' => 'revoked' ], [ 'invite_id' => (int) $id, 'invite_status' => 'active' ] );

      invite_back( 'success', 'Invite cancelled. It\'s back in your allowance.' );

    else:

      invite_back( 'error', 'That invite can\'t be cancelled.' );

    endif;

  });

  // An unused, unexpired invite already addressed to this email
  function invite_waiting_for( string $email ) {

    global $database;

    return $database->has( 'invite', [ 'invite_email' => strtolower( $email ), 'invite_status' => 'active', 'invite_expires[>]' => time( ) ] );

  }

  // ===========================================================================
  // Registration (replaces the core /register routes on this site)
  // ===========================================================================

  // 10 characters, same alphabet as the core generate_key(), but from random_int()
  function sb_key( ) {

    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $out = '';

    for( $i = 0; $i < 10; $i++ ): $out .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ]; endfor;

    return $out;

  }

  function register_render( array $form = [], array $toast = [], array $registration = [ ] ) {

    global $template;

    $registration += [ 'mode' => registration_mode( ), 'password_min' => password_min_length( ), 'invite_code' => '' ];

    echo $template->render( 'user/register.twig', [
      'form' => $form,
      'toast' => $toast,
      'registration' => $registration,
      'csrf' => review_csrf( ),
    ] );

  }

  $router->get( '/register', function( ) {

    if( user( ) ): header( 'Location: /account/' ); return; endif;

    $code = trim( (string) ( $_GET['invite'] ?? '' ) );
    $form = [];
    $toast = [];
    $registration = [ 'invite_code' => $code ];

    if( $code !== '' && registration_mode( ) !== 'closed' ):

      $invite = invite_find( $code );
      $problem = invite_problem( $invite );

      if( $problem ):

        $toast = [ 'type' => 'error', 'message' => $problem ];

      else:

        $registration['invite_ok'] = true;
        $form['value'] = [ 'user_email' => (string) ( $invite['invite_email'] ?? '' ) ];
        $toast = [ 'type' => 'success', 'message' => 'Your invite is good to go. Create your account below.' ];

      endif;

    endif;

    register_render( $form, $toast, $registration );

  });

  $router->post( '/register', function( ) {

    global $database;

    if( user( ) ): header( 'Location: /account/' ); return; endif;

    $mode = registration_mode( );

    if( $mode === 'closed' ): register_render( [ ], [ ] ); return; endif;

    // Every attempt counts, which also stops anyone guessing invite codes
    if( function_exists( 'rate_allow' ) && !rate_allow( 'register_ip', client_ip( ), 20, 3600 ) ):

      rate_limit_reject( );

      register_render( [ ], [ 'type' => 'error', 'message' => 'Too many attempts from this address. Please try again later.' ], [ 'invite_code' => trim( (string) ( $_POST['invite_code'] ?? '' ) ) ] );

      return;

    endif;

    $email = trim( (string) ( $_POST['user_email'] ?? '' ) );
    $name = trim( (string) ( $_POST['user_username'] ?? '' ) );
    $password = (string) ( $_POST['user_password'] ?? '' );
    $code = trim( (string) ( $_POST['invite_code'] ?? '' ) );

    $values = [ 'user_email' => $email, 'user_username' => $name ];
    $registration = [ 'invite_code' => $code ];

    if( !review_csrf_ok( ) ):

      register_render( [ 'value' => $values ], [ 'type' => 'error', 'message' => 'Your session expired. Please try again.' ], $registration );

      return;

    endif;

    $errors = [];

    if( $email === '' || strlen( $email ) > 190 || !filter_var( $email, FILTER_VALIDATE_EMAIL ) ):

      $errors['user_email'][] = 'Enter a valid email address.';

    elseif( $database->has( 'user', [ 'user_email' => $email ] ) ):

      $errors['user_email'][] = 'An account with that email address exists. Would you like to <a href=\'/login/\'>log in</a>?';

    endif;

    if( $name === '' ):

      $errors['user_username'][] = 'Choose a username.';

    else:

      [ $name_error, $name_clean ] = username_validate( $name, 0 );

      if( $name_error ): $errors['user_username'][] = $name_error; else: $name = $name_clean; endif;

    endif;

    $min = password_min_length( );

    if( mb_strlen( $password ) < $min ):

      $errors['user_password'][] = 'Use at least ' . $min . ' characters.';

    elseif( strlen( $password ) > 72 ):

      $errors['user_password'][] = 'Keep your password to 72 characters or fewer.';

    endif;

    $invite = null;

    if( $mode === 'invite' || $code !== '' ):

      if( $code === '' ):

        $errors['invite_code'][] = 'Enter your invite code.';

      else:

        $invite = invite_find( $code );
        $problem = invite_problem( $invite );

        if( $problem ): $errors['invite_code'][] = $problem; $invite = null; endif;

      endif;

    endif;

    if( $errors ):

      register_render( [ 'error' => $errors, 'value' => $values ], [ ], $registration );

      return;

    endif;

    $user_id = 0;
    $user_key = sb_key( );
    $done = false;

    try {

      // action() doesn't hand back what the callback returned, so $done says whether it got to the end
      $database->action( function( $db ) use ( $email, $name, $password, $invite, $user_key, &$user_id, &$done ) {

        $now = time( );

        $db->insert( 'user', [
          'user_key' => $user_key,
          'user_email' => $email,
          'user_username' => $name,
          'user_username_changed' => 0,
          'user_password' => password_hash( $password, PASSWORD_DEFAULT ),
          'user_invited_by' => $invite ? ( $invite['invite_user_id'] ?: null ) : null,
          'user_invite_id' => $invite ? (int) $invite['invite_id'] : null,
          'user_created' => $now,
          'user_updated' => $now,
        ] );

        $user_id = (int) $db->id( );

        if( !$user_id ) return false;

        if( $invite ):

          // Single use: only one signup can flip it from active
          $claim = $db->update( 'invite', [ 'invite_status' => 'used', 'invite_used_by' => $user_id, 'invite_used_at' => $now ], [ 'invite_id' => (int) $invite['invite_id'], 'invite_status' => 'active', 'invite_expires[>]' => $now ] );

          if( !$claim || $claim->rowCount( ) !== 1 ) return false;

        endif;

        $done = true;

        return true;

      } );

    } catch( \Throwable $e ) {

      // Someone took the email or username a moment ago (unique keys)
      $done = false;
      $user_id = 0;

    }

    if( !$done ):

      register_render( [ 'value' => $values, 'error' => [ 'user_username' => [ 'That email address, username or invite was just taken. Please check and try again.' ] ] ], [ ], $registration );

      return;

    endif;

    // Waitlist: mark this person as joined
    try {

      if( $invite && !empty( $invite['invite_waitlist_id'] ) ): $database->update( 'waitlist', [ 'waitlist_status' => 'joined' ], [ 'waitlist_id' => (int) $invite['invite_waitlist_id'] ] ); endif;

      $database->update( 'waitlist', [ 'waitlist_status' => 'joined' ], [ 'waitlist_email' => strtolower( $email ) ] );

    } catch( \Throwable $e ) { }

    $session_key = sb_key( );

    $database->insert( 'session', [ 'user_id' => $user_id, 'session_key' => $session_key, 'session_created' => time( ) ] );

    if( !headers_sent( ) && session_status( ) === PHP_SESSION_ACTIVE ): session_regenerate_id( true ); endif;

    $cookie = [ 'expires' => time( ) + 21600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== 'off' ];

    setcookie( 'user_key', $user_key, $cookie );
    setcookie( 'session_key', $session_key, $cookie );

    if( function_exists( 'account_log' ) ):

      account_log( $user_id, 'account_registered' );

      if( $invite ): account_log( $user_id, 'invite_used' ); endif;

    endif;

    if( $invite && function_exists( 'points_award_invite' ) ): points_award_invite( $invite ); endif;

    header( 'Location: /' );

  });

  // ===========================================================================
  // Waitlist
  // ===========================================================================

  function waitlist_statuses( ) {

    return [ 'waiting' => 'Waiting', 'invited' => 'Invited', 'joined' => 'Joined', 'declined' => 'Declined' ];

  }

  function waitlist_render( array $form = [ ], bool $done = false ) {

    global $template;

    echo $template->render( 'sandwichboard/waitlist.twig', [ 'form' => $form, 'done' => $done, 'csrf' => review_csrf( ), 'mode' => registration_mode( ) ] );

  }

  $router->get( '/waitlist', function( ) {

    if( user( ) ): header( 'Location: /account/' ); return; endif;

    if( registration_mode( ) === 'open' ): header( 'Location: /register/' ); return; endif;

    waitlist_render( );

  });

  $router->post( '/waitlist', function( ) {

    global $database;

    if( user( ) ): header( 'Location: /account/' ); return; endif;

    if( registration_mode( ) === 'open' ): header( 'Location: /register/' ); return; endif;

    $email = strtolower( trim( (string) ( $_POST['waitlist_email'] ?? '' ) ) );
    $note = trim( (string) ( $_POST['waitlist_note'] ?? '' ) );
    $value = [ 'waitlist_email' => $email, 'waitlist_note' => $note ];

    if( !review_csrf_ok( ) ):

      waitlist_render( [ 'value' => $value, 'error' => [ 'form' => [ 'Your session expired. Please try again.' ] ] ] );

      return;

    endif;

    // Bots fill in the hidden field: look like it worked
    if( trim( (string) ( $_POST['website'] ?? '' ) ) !== '' ): waitlist_render( [ ], true ); return; endif;

    $errors = [];

    if( $email === '' || strlen( $email ) > 190 || !filter_var( $email, FILTER_VALIDATE_EMAIL ) ): $errors['waitlist_email'][] = 'Enter a valid email address.'; endif;

    if( mb_strlen( $note ) > 200 ): $errors['waitlist_note'][] = 'Keep this to 200 characters or fewer.'; endif;

    if( $errors ): waitlist_render( [ 'value' => $value, 'error' => $errors ] ); return; endif;

    $ip = function_exists( 'client_ip' ) ? client_ip( ) : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );

    if( $ip !== '' && (int) $database->count( 'waitlist', [ 'waitlist_ip' => $ip, 'waitlist_created[>]' => time( ) - 3600 ] ) >= 5 ):

      waitlist_render( [ 'value' => $value, 'error' => [ 'form' => [ 'That\'s a lot of sign-ups from one place. Please try again later.' ] ] ] );

      return;

    endif;

    // Same answer whether the address is new, already waiting, or already a member
    if( !$database->has( 'waitlist', [ 'waitlist_email' => $email ] ) && !$database->has( 'user', [ 'user_email' => $email ] ) ):

      try {

        $database->insert( 'waitlist', [ 'waitlist_email' => $email, 'waitlist_note' => $note === '' ? null : $note, 'waitlist_status' => 'waiting', 'waitlist_ip' => $ip, 'waitlist_created' => time( ) ] );

      } catch( \Throwable $e ) { }

    endif;

    waitlist_render( [ ], true );

  });

  // ===========================================================================
  // Admin: waitlist and invites
  // ===========================================================================

  $manage['waitlist'] = [
    'label' => 'Waitlist',
    'href' => '/admin/waitlist/',
    'icon' => '',
    'count' => function( ) { global $database; try { return $database->count( 'waitlist', [ 'waitlist_status' => 'waiting' ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'waiting',
  ];

  $manage['invites'] = [
    'label' => 'Invites',
    'href' => '/admin/invites/',
    'icon' => '',
    'count' => function( ) { global $database; try { return $database->count( 'invite', [ 'invite_status' => 'active', 'invite_expires[>]' => time( ) ] ); } catch( \Throwable $e ) { return 0; } },
    'stat' => 'waiting to be used',
  ];

  $router->before( 'GET|POST', '/admin/waitlist.*', $place_guard );
  $router->before( 'GET|POST', '/admin/invites.*', $place_guard );

  schema_guard( '/admin/waitlist.*', 'invites', true );
  schema_guard( '/admin/invites.*', 'invites', true );

  function admin_back( string $default, string $type, string $message ) {

    flash_set( $type, $message );

    $to = (string) ( $_POST['return'] ?? '' );

    header( 'Location: ' . ( preg_match( '#^/admin/(waitlist|invites)/(\?[A-Za-z0-9=&%_.-]*)?$#', $to ) ? $to : $default ) );

  }

  function admin_pager( int $total, int $page, int $per, string $path, array $params ) {

    $pages = max( 1, (int) ceil( $total / $per ) );
    $page = max( 1, min( $pages, $page ) );
    $url = function( int $n ) use ( $path, $params ) { return $path . '?' . http_build_query( array_filter( $params + [ 'page' => $n ], fn( $v ) => $v !== '' && $v !== null && $v !== 1 || false ) ); };

    return [ 'page' => $page, 'total_pages' => $pages, 'total' => $total, 'offset' => ( $page - 1 ) * $per, 'prev' => $page > 1 ? $url( $page - 1 ) : null, 'next' => $page < $pages ? $url( $page + 1 ) : null ];

  }

  $router->mount( '/admin/waitlist', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [ ];
      unset( $_SESSION['flash'] );

      $statuses = waitlist_statuses( );
      $status = isset( $statuses[ $_GET['status'] ?? '' ] ) ? $_GET['status'] : 'waiting';
      $q = trim( (string) ( $_GET['q'] ?? '' ) );

      $where = [ 'waitlist_status' => $status ];

      if( $q !== '' ): $where['waitlist_email[~]'] = $q; endif;

      $counts = [ ];
      $total = 0;
      $data = [ ];
      $missing_table = false;
      $pagination = [ 'page' => 1, 'total_pages' => 1, 'total' => 0, 'prev' => null, 'next' => null ];

      try {

        foreach( $statuses as $s => $label ): $counts[$s] = (int) $database->count( 'waitlist', [ 'waitlist_status' => $s ] ); endforeach;

        $total = (int) $database->count( 'waitlist', $where );
        $pagination = admin_pager( $total, (int) ( $_GET['page'] ?? 1 ), 50, '/admin/waitlist/', [ 'status' => $status, 'q' => $q ] );

        $data = $database->select( 'waitlist', '*', $where + [ 'ORDER' => $status === 'waiting' ? [ 'waitlist_created' => 'ASC', 'waitlist_id' => 'ASC' ] : [ 'waitlist_created' => 'DESC', 'waitlist_id' => 'DESC' ], 'LIMIT' => [ $pagination['offset'], 50 ] ] ) ?: [ ];

      } catch( \Throwable $e ) {

        $missing_table = true;

      }

      echo $template->render( 'admin/waitlist/homepage.twig', [ 'data' => $data, 'statuses' => $statuses, 'status' => $status, 'q' => $q, 'counts' => $counts, 'pagination' => $pagination, 'toast' => $toast, 'missing_table' => $missing_table, 'csrf' => review_csrf( ), 'return' => $_SERVER['REQUEST_URI'] ?? '/admin/waitlist/', 'email_ready' => (string) reg_setting( 'postmark.token', '' ) !== '' ] );

    });

    $router->post( '/action', function( ) {

      global $database;

      if( !review_csrf_ok( ) ): admin_back( '/admin/waitlist/', 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $ids = array_slice( array_values( array_unique( array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? [ ] ) ) ) ) ), 0, 50 );
      $op = (string) ( $_POST['op'] ?? '' );

      if( !$ids ): admin_back( '/admin/waitlist/', 'error', 'Tick at least one person first.' ); return; endif;

      $rows = $database->select( 'waitlist', '*', [ 'waitlist_id' => $ids ] ) ?: [ ];

      if( $op === 'approve' ):

        $sent = 0;
        $failed = [ ];
        $days = invite_settings( )['days'];

        foreach( $rows as $row ):

          if( $row['waitlist_status'] === 'joined' ) continue;

          // Replace any earlier invite for this person
          $database->update( 'invite', [ 'invite_status' => 'revoked' ], [ 'invite_waitlist_id' => (int) $row['waitlist_id'], 'invite_status' => 'active' ] );

          $invite = invite_create( null, $row['waitlist_email'], (int) $row['waitlist_id'] );

          $link = invite_link( $invite['code'] );
          $site = site_display_name( );

          [ $ok, $error ] = mail_send(
            $row['waitlist_email'],
            'Your spot on ' . $site . ' is ready',
            "Thanks for waiting. Your spot on $site is ready.\n\nCreate your account here:\n$link\n\nThis invite works once and expires in $days days.\n",
            '<p>Thanks for waiting. Your spot on ' . htmlspecialchars( $site, ENT_QUOTES ) . ' is ready.</p><p><a href="' . htmlspecialchars( $link, ENT_QUOTES ) . '">Create your account</a></p><p>This invite works once and expires in ' . $days . ' days.</p>'
          );

          if( $ok ):

            $database->update( 'waitlist', [ 'waitlist_status' => 'invited', 'waitlist_invited' => time( ) ], [ 'waitlist_id' => (int) $row['waitlist_id'] ] );

            $sent++;

          else:

            // Nobody has the link, so don't leave a live invite behind
            $database->update( 'invite', [ 'invite_status' => 'revoked' ], [ 'invite_id' => $invite['id'] ] );

            $failed[] = $row['waitlist_email'] . ' (' . $error . ')';

          endif;

        endforeach;

        $message = $sent . ' invite' . ( $sent === 1 ? '' : 's' ) . ' sent.';

        if( $failed ): $message .= ' Couldn\'t email: ' . implode( ', ', $failed ) . '. They are still waiting; you can make a link by hand on the Invites page.'; endif;

        admin_back( '/admin/waitlist/', $failed ? 'error' : 'success', $message );

      elseif( $op === 'decline' ):

        $database->update( 'waitlist', [ 'waitlist_status' => 'declined' ], [ 'waitlist_id' => $ids, 'waitlist_status[!]' => 'joined' ] );

        admin_back( '/admin/waitlist/', 'success', 'Marked as declined.' );

      elseif( $op === 'delete' ):

        $database->delete( 'waitlist', [ 'waitlist_id' => $ids ] );

        admin_back( '/admin/waitlist/', 'success', 'Removed.' );

      else:

        admin_back( '/admin/waitlist/', 'error', 'Choose what to do with them.' );

      endif;

    });

  });

  $router->mount( '/admin/invites', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $toast = $_SESSION['flash'] ?? [ ];
      $reveal = $_SESSION['admin_invite_reveal'] ?? null;
      unset( $_SESSION['flash'], $_SESSION['admin_invite_reveal'] );

      $labels = [ 'active' => 'Waiting', 'used' => 'Used', 'expired' => 'Expired', 'revoked' => 'Cancelled' ];
      $filter = isset( $labels[ $_GET['status'] ?? '' ] ) ? $_GET['status'] : '';

      $where = [ ];

      if( $filter === 'active' ): $where += [ 'invite.invite_status' => 'active', 'invite.invite_expires[>]' => time( ) ];
      elseif( $filter === 'expired' ): $where += [ 'invite.invite_status' => 'active', 'invite.invite_expires[<=]' => time( ) ];
      elseif( $filter ): $where['invite.invite_status'] = $filter;
      endif;

      $join = [ '[>]user(inviter)' => [ 'invite_user_id' => 'user_id' ], '[>]user(joined)' => [ 'invite_used_by' => 'user_id' ] ];

      $data = [ ];
      $missing_table = false;
      $pagination = [ 'page' => 1, 'total_pages' => 1, 'total' => 0, 'prev' => null, 'next' => null ];

      try {

        $total = (int) $database->count( 'invite', $join, 'invite.invite_id', $where );
        $pagination = admin_pager( $total, (int) ( $_GET['page'] ?? 1 ), 50, '/admin/invites/', [ 'status' => $filter ] );

        $rows = $database->select( 'invite', $join, [ 'invite.invite_id', 'invite.invite_user_id', 'invite.invite_email', 'invite.invite_status', 'invite.invite_created', 'invite.invite_expires', 'invite.invite_used_at', 'inviter.user_username(inviter_name)', 'joined.user_username(joined_name)' ], $where + [ 'ORDER' => [ 'invite.invite_created' => 'DESC', 'invite.invite_id' => 'DESC' ], 'LIMIT' => [ $pagination['offset'], 50 ] ] ) ?: [ ];

        foreach( $rows as $r ):

          $state = invite_state( $r );

          $data[] = $r + [ 'state' => $state, 'label' => $labels[$state], 'by' => $r['invite_user_id'] ? ( $r['inviter_name'] ?: 'Former member' ) : 'Admin' ];

        endforeach;

      } catch( \Throwable $e ) {

        $missing_table = true;

      }

      echo $template->render( 'admin/invites/homepage.twig', [ 'data' => $data, 'labels' => $labels, 'filter' => $filter, 'pagination' => $pagination, 'toast' => $toast, 'reveal' => $reveal, 'missing_table' => $missing_table, 'csrf' => review_csrf( ), 'return' => $_SERVER['REQUEST_URI'] ?? '/admin/invites/', 'days' => invite_settings( )['days'], 'per_member' => invite_settings( )['per_member'] ] );

    });

    // An invite from the site itself: uses nobody's allowance
    $router->post( '/create', function( ) {

      global $database;

      if( !review_csrf_ok( ) ): admin_back( '/admin/invites/', 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $email = strtolower( trim( (string) ( $_POST['invite_email'] ?? '' ) ) );

      if( $email !== '' && ( strlen( $email ) > 190 || !filter_var( $email, FILTER_VALIDATE_EMAIL ) ) ): admin_back( '/admin/invites/', 'error', 'That email address isn\'t valid.' ); return; endif;

      $invite = invite_create( null, $email === '' ? null : $email );
      $link = invite_link( $invite['code'] );
      $days = invite_settings( )['days'];

      if( $email !== '' ):

        [ $ok, $error ] = invite_email( $email, $link, $days, null );

        if( $ok ): admin_back( '/admin/invites/', 'success', 'Invite sent to ' . $email . '.' ); return; endif;

        $_SESSION['admin_invite_reveal'] = [ 'link' => $link, 'days' => $days ];

        admin_back( '/admin/invites/', 'error', 'The email couldn\'t be sent (' . $error . '). The link is below.' );

        return;

      endif;

      $_SESSION['admin_invite_reveal'] = [ 'link' => $link, 'days' => $days ];

      admin_back( '/admin/invites/', 'success', 'Invite link created.' );

    });

    $router->post( '/(\d+)/revoke', function( $id ) {

      global $database;

      if( !review_csrf_ok( ) ): admin_back( '/admin/invites/', 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $database->update( 'invite', [ 'invite_status' => 'revoked' ], [ 'invite_id' => (int) $id, 'invite_status' => 'active' ] );

      admin_back( '/admin/invites/', 'success', 'Invite cancelled.' );

    });

    // More invites for one member (on top of the usual allowance)
    $router->post( '/grant', function( ) {

      global $database;

      if( !review_csrf_ok( ) ): admin_back( '/admin/invites/', 'error', 'Your session expired. Nothing was changed.' ); return; endif;

      $name = trim( (string) ( $_POST['username'] ?? '' ) );
      $amount = (int) ( $_POST['amount'] ?? 0 );

      if( $name === '' || $amount < 1 || $amount > 50 ): admin_back( '/admin/invites/', 'error', 'Enter a username and a number from 1 to 50.' ); return; endif;

      $user = $database->get( 'user', [ 'user_id', 'user_username', 'user_invite_extra' ], [ 'user_username' => $name, 'user_deleted' => null ] );

      if( !$user ): admin_back( '/admin/invites/', 'error', 'No member is called ' . $name . '.' ); return; endif;

      $database->update( 'user', [ 'user_invite_extra' => (int) $user['user_invite_extra'] + $amount ], [ 'user_id' => $user['user_id'] ] );

      admin_back( '/admin/invites/', 'success', $user['user_username'] . ' can now send ' . ( (int) $user['user_invite_extra'] + $amount ) . ' extra invite' . ( ( (int) $user['user_invite_extra'] + $amount ) === 1 ? '' : 's' ) . ' beyond the usual ' . invite_settings( )['per_member'] . '.' );

    });

  });

  // ===========================================================================
  // Twig
  // ===========================================================================

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addGlobal' ) ):

    $template->addGlobal( 'password_min', password_min_length( ) );

  endif;

  if( isset( $template ) && is_object( $template ) && method_exists( $template, 'addFunction' ) ):

    $template->addFunction( new \Twig\TwigFunction( 'invite_panel', function( ) { return invite_panel( ); } ) );

  endif;
