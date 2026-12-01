-- Starter boards for Sandwichboard.co.nz. Run after sql/forum.sql.
UPDATE forum_board SET board_description = 'Anything food and eating-out related.' WHERE board_slug = 'general';

INSERT IGNORE INTO forum_board (board_slug, board_name, board_description, board_order) VALUES
  ('where-should-i-eat', 'Where should I eat?', 'Ask for recommendations: say the city, the occasion and your budget.', 2),
  ('feedback', 'About this site', 'Ideas, problems and questions about Sandwichboard.', 3);
