<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../databases.ini
 */

namespace NextrasTests\Orm\Integration\Mapper;


use Nextras\Dbal\Utils\DateTimeImmutable;
use Nextras\Orm\Mapper\Dbal\DbalMapper;
use NextrasTests\Orm\Author;
use NextrasTests\Orm\Book;
use NextrasTests\Orm\DataTestCase;
use NextrasTests\Orm\Helper;
use NextrasTests\Orm\Publisher;
use Tester\Assert;
use Tester\Environment;

require_once __DIR__ . '/../../../bootstrap.php';


class ConventionsTest extends DataTestCase
{
	public function testTimezoneDetection(): void
	{
		date_default_timezone_set('Europe/Prague'); // mut be different from UTC

		$bookA = new Book();
		$bookA->title = 'B';
		$bookA->author = new Author();
		$bookA->author->name = 'A';
		$bookA->publisher = new Publisher();
		$bookA->publisher->name = 'P';
		$bookA->publishedAt = new DateTimeImmutable('2015-09-09 10:10:10');

		Assert::same('2015-09-09T10:10:10+02:00', $bookA->publishedAt->format('c'));

		$this->orm->books->persistAndFlush($bookA);
		$id = $bookA->getPersistedId();
		$this->orm->clear();

		$bookB = $this->orm->books->getByIdChecked($id);
		Assert::same('2015-09-09T10:10:10+02:00', $bookB->publishedAt->format('c'));
	}


	public function testConvertStorageToEntity(): void
	{
		if ($this->section === Helper::SECTION_ARRAY) Environment::skip('Test is only for Dbal mapper.');

		$booksMapper = $this->orm->books->getMapper();
		Assert::type(DbalMapper::class, $booksMapper);
		$books = $booksMapper->getConventions();
		$row = [
			'id' => 1,
			'title' => 'Book',
			'author_id' => 2,
			'price' => 100,
			'price_currency' => 'CZK',
			'orig_price_cents' => null,
			'orig_price_currency' => null,
		];
		$expected = [
			'id' => 1,
			'title' => 'Book',
			'author' => 2,
			'price' => ['cents' => 100, 'currency' => 'CZK'],
			'origPrice' => ['cents' => null, 'currency' => null],
		];
		Assert::same($expected, $books->convertStorageToEntity($row));
		Assert::same($expected, $books->convertStorageToEntity($row)); // reused plan

		// another column set (e.g. a different select) and back
		Assert::same(['title' => 'X', 'id' => 3], $books->convertStorageToEntity(['title' => 'X', 'id' => 3]));
		Assert::same($expected, $books->convertStorageToEntity($row));

		// an embeddable keeps the position of its first column
		Assert::same(
			['price' => ['cents' => 5, 'currency' => 'EUR'], 'id' => 4],
			$books->convertStorageToEntity(['price' => 5, 'price_currency' => 'EUR', 'id' => 4]),
		);

		// colliding entity keys fall back to the generic conversion, the last column wins
		Assert::same(['id' => 5, 'author' => 2], $books->convertStorageToEntity(['id' => 5, 'author' => 1, 'author_id' => 2]));
		Assert::same($expected, $books->convertStorageToEntity($row));

		// deeper nesting falls back to the generic conversion
		$books->setMapping('meta->a->b', 'deep');
		Assert::same(
			['id' => 6, 'meta' => ['a' => ['b' => 7]]],
			$books->convertStorageToEntity(['id' => 6, 'deep' => 7]),
		);
		$books->setMapping('deep', 'deep');
		Assert::same(['id' => 6, 'deep' => 7], $books->convertStorageToEntity(['id' => 6, 'deep' => 7]));

		// a mapping change after a conversion applies to the next rows
		$books->setMapping('name', 'title', fn($value, $key) => "$key:$value");
		Assert::same(
			[
				'id' => 1,
				'name' => 'name:Book',
				'author' => 2,
				'price' => ['cents' => 100, 'currency' => 'CZK'],
				'origPrice' => ['cents' => null, 'currency' => null],
			],
			$books->convertStorageToEntity($row),
		);
		$books->setMapping('title', 'title');

		$tagsMapper = $this->orm->tags->getMapper();
		Assert::type(DbalMapper::class, $tagsMapper);
		$tags = $tagsMapper->getConventions();
		Assert::same(['id' => 1, 'isGlobal' => true], $tags->convertStorageToEntity(['id' => 1, 'is_global' => 'y']));
		Assert::same(['id' => 2, 'isGlobal' => false], $tags->convertStorageToEntity(['id' => 2, 'is_global' => 'n']));
	}
}


$test = new ConventionsTest();
$test->run();
