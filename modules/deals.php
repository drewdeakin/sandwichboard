<?php

  $sitemap['deals'] = [
    'title' => 'Deals',
    'url' => '/deals/',
    'priority' => 4.0,
    'freq' => 'monthly',
  ];

  $router->mount( '/deals', function( ) use ( $router ) {

    $router->get( '/', function( ) {

      global $database, $template;

      $deals = $database->select( 'deals', [ 'deal_type(type)', 'deal_icon(icon)', 'deal_title(title)', 'deal_details(details)', 'deal_link(link)', 'deal_coupon(coupon)', 'deal_site(site)' ], [ 'deal_active' => '1' ] );

      echo $template->render( 'deals/homepage.twig', compact( 'deals' ) );

    });

  });

?>
