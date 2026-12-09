SELECT
  "authors".*
FROM
  "public"."authors" AS "authors"
  LEFT JOIN "books" AS "books_any" ON (
    "authors"."id" = "books_any"."author_id"
  )
WHERE
  "books_any"."title" IN ('Book 1', 'Book 2', 'Book 3')
GROUP BY
  "authors"."id"
ORDER BY
  "authors"."id" ASC;
