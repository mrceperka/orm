SELECT "authors".* FROM "public"."authors" AS "authors" WHERE "authors"."id" = 1;
START TRANSACTION;
UPDATE "public"."authors" SET "born_on" = '2000-01-02'::date WHERE "id" = 1;
COMMIT;
SELECT "authors".* FROM "public"."authors" AS "authors" ORDER BY "authors"."id" ASC;
SELECT "authors".* FROM "public"."authors" AS "authors" WHERE "authors"."id" = 1;
