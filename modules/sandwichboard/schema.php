<?php

  /**
  * Sandwichboard's database checks: the features that only exist on this site. The checking itself, the
  * Manage > Setup page and the shared features (forum, email preferences, rate limits) are in lib/schema.php
  * and the modules that own them.
  */

  require_once dirname( __DIR__, 2 ) . '/lib/schema.php';

  schema_register( 'invites', [ 'label' => 'Invites and waitlist', 'sql' => 'sql/part-8c2.sql', 'needs' => [ 'waitlist' => [ ], 'invite' => [ ], 'user' => [ 'user_invited_by', 'user_invite_id', 'user_invite_extra' ] ] ] );
  schema_register( 'points', [ 'label' => 'Points', 'sql' => 'sql/part-9a.sql', 'needs' => [ 'points_ledger' => [ ] ] ] );
  schema_register( 'rewards', [ 'label' => 'Badges and monthly draw', 'sql' => 'sql/part-9b.sql', 'needs' => [ 'points_ledger' => [ ], 'user_badge' => [ ], 'draw' => [ ] ] ] );
  schema_register( 'photos', [ 'label' => 'Member photos', 'sql' => 'sql/part-8d.sql', 'needs' => [ 'place_image' => [ 'image_user_id' ] ] ] );

?>
