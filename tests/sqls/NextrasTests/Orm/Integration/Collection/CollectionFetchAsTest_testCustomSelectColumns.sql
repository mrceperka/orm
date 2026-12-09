SELECT "authors".*, (SELECT COUNT(*) FROM books WHERE books.author_id = authors.id) AS book_count FROM "public"."authors" AS "authors" ORDER BY "authors"."id" ASC;
