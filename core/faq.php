<?php

// Reuses the shared `category` table for grouping (category_type =
// 'faq', same table Events uses with category_type = 'event'). The
// 'where' on category_id below is what keeps the dropdown — and the
// server-side validation — scoped to FAQ categories only, never
// Event's. No slug: FAQ questions don't get their own public URL,
// they only ever appear inline in a category-grouped list.
//
// Needs modules/category.php's table to already have rows with
// category_type = 'faq' before this is useful — see the SQL script
// for example seed data if none exist yet.

return [
  'slug' => 'faq',
  'table' => 'faq_question',
  'primary_key' => 'faq_question_id',
  'label' => 'FAQ',
  'min_role' => 2,
  'dashboard' => [
    'icon' => '<svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#1f1f1f"><path d="M589.5-372.5Q602-385 602-402t-12.5-29.5Q577-444 560-444t-29.5 12.5Q518-419 518-402t12.5 29.5Q543-360 560-360t29.5-12.5ZM530-488h60q0-29 6-42.5t28-35.5q30-30 40-48.5t10-43.5q0-45-31.5-73.5T560-760q-41 0-71.5 23T446-676l54 22q9-25 24.5-37.5T560-704q24 0 39 13.5t15 36.5q0 14-8 26.5T578-596q-33 29-40.5 45.5T530-488ZM320-240q-33 0-56.5-23.5T240-320v-480q0-33 23.5-56.5T320-880h480q33 0 56.5 23.5T880-800v480q0 33-23.5 56.5T800-240H320Zm0-80h480v-480H320v480ZM160-80q-33 0-56.5-23.5T80-160v-560h80v560h560v80H160Zm160-720v480-480Z"/></svg>',
    'count' => function( ) { global $database; return $database->count( 'faq_question' ); },
    'stat' => 'questions',
  ],
  'joins' => [ '[>]category' => 'category_id' ],
  'columns' => [ 'faq_question_id', 'faq_question', 'category.category_name' ],
  'search' => [ 'faq_question', 'category_name' ],
  'list_columns' => [
    [ 'label' => 'Question', 'key' => 'faq_question', 'sortable' => true ],
    [ 'label' => 'Category', 'key' => 'category_name', 'sortable' => true ],
  ],
  'timestamps' => [ 'created' => 'faq_created', 'updated' => 'faq_updated' ],
  'fields' => [
    'category_id' => [
      'label' => 'Category',
      'type'  => 'relation',
      'source_table' => 'category',
      'value_column' => 'category_id',
      'label_column' => 'category_name',
      'where' => [ 'category_type' => 'faq' ],
      'rules' => [ 'required' ],
    ],
    'faq_question' => [
      'label' => 'Question',
      'type' => 'text',
      'rules' => [ 'required' ],
    ],
    'faq_answer' => [
      'label' => 'Answer',
      'type' => 'textarea',
      'rules' => [ 'required' ],
    ],
  ],
];
