<?php

// `city` has no created/updated columns either. `columns` is the raw
// SQL select list (needs the join to reach region_name); `list_columns`
// is what the table actually renders — Medoo drops the table prefix
// on joined columns, so the key here is 'region_name', not
// 'region.region_name'.

return [
  'slug'        => 'city',
  'table'       => 'city',
  'primary_key' => 'city_id',
  'label'       => 'City',
  'min_role'    => 2,
  'dashboard' => [
    'icon'  => '<svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#1f1f1f"><path d="M120-120v-560h240v-80l120-120 120 120v240h240v400H120Zm80-80h80v-80h-80v80Zm0-160h80v-80h-80v80Zm0-160h80v-80h-80v80Zm240 320h80v-80h-80v80Zm0-160h80v-80h-80v80Zm0-160h80v-80h-80v80Zm0-160h80v-80h-80v80Zm240 480h80v-80h-80v80Zm0-160h80v-80h-80v80Z"/></svg>',
    'count' => function( ) { global $database; return $database->count( 'city' ); },
    'stat'  => 'cities',
  ],
  'joins'       => [ '[>]region' => 'region_id' ],
  'columns'     => [ 'city_id', 'city_name', 'city_slug', 'region.region_name' ],
  'search' => [ 'city_name', 'region_name' ],
  'list_columns' => [
    [ 'label' => 'Name',   'key' => 'city_name', 'sortable' => true ],
    [ 'label' => 'Region', 'key' => 'region_name', 'sortable' => true ],
  ],
  'fields' => [
    'region_id' => [
      'label'         => 'Region',
      'type'          => 'relation',
      'source_table'  => 'region',
      'value_column'  => 'region_id',
      'label_column'  => 'region_name',
      'rules'         => [ 'required' ],
    ],
    'city_name' => [
      'label' => 'Name',
      'type'  => 'text',
      'rules' => [ 'required' ],
      'slug_into' => 'city_slug',
    ],
  ],
];
