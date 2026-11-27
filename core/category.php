<?php

// Shared across modules — Events uses category_type = 'event',
// FAQ will use 'faq'. This page manages ALL types in one flat list;
// anything that references categories for a specific type (like the
// FAQ Question relation dropdown) filters with a 'where' clause of
// its own — see core/faq-question.php once that's built.

return [
  'slug'        => 'category',
  'table'       => 'category',
  'primary_key' => 'category_id',
  'label'       => 'Category',
  'min_role'    => 2,
  'dashboard' => [
    'icon'  => '
    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#1f1f1f"><path d="M320-320h480v-400H320v400Zm0 80q-33 0-56.5-23.5T240-320v-480q0-33 23.5-56.5T320-880h480q33 0 56.5 23.5T880-800v480q0 33-23.5 56.5T800-240H320ZM160-80q-33 0-56.5-23.5T80-160v-560h80v560h560v80H160Zm160-720v480-480Z"/></svg>',
    'count' => function( ) { global $database; return $database->count( 'category' ); },
    'stat'  => 'categories',
  ],
  'list_columns' => [
    [ 'label' => 'Name', 'key' => 'category_name', 'sortable' => true ],
    [ 'label' => 'Type', 'key' => 'category_type' ],
  ],
  'search' => [ 'category_name' ],
  'fields' => [
    'category_name' => [
      'label' => 'Name',
      'type'  => 'text',
      'rules' => [ 'required' ],
      'slug_into' => 'category_slug',
    ],
    'category_type' => [
      'label' => 'Type',
      'type'  => 'text',
      'rules' => [ 'required' ],
    ],
    'category_description' => [
      'label' => 'Description',
      'type'  => 'textarea',
      'rules' => [ 'required' ],
    ],
  ],
];
