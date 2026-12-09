<?php declare(strict_types = 1);

/**
 * @testCase
 * @dataProvider ../../../databases.ini
 */

namespace NextrasTests\Orm\Integration\Collection;


use DateTimeImmutable;
use inc\model\book\GenreEnum;
use Nextras\Orm\Collection\DbalCollection;
use Nextras\Orm\Collection\ICollection;
use Nextras\Orm\Exception\InvalidArgumentException;
use Nextras\Orm\Exception\InvalidStateException;
use Nextras\Orm\Exception\NullValueException;
use NextrasTests\Orm\DataTestCase;
use NextrasTests\Orm\Helper;
use Tester\Assert;
use Tester\Environment;

require_once __DIR__ . '/../../../bootstrap.php';


final class FetchAsBookTitle
{
	public function __construct(
		public readonly int $id,
		public readonly string $title,
	)
	{
	}
}


final class FetchAsBookDetail
{
	public function __construct(
		public readonly int $id,
		public readonly int $author,
		public readonly int|null $translator,
		public readonly GenreEnum $genre,
		public readonly DateTimeImmutable $publishedAt,
		public readonly DateTimeImmutable|null $printedAt,
	)
	{
	}
}


final class FetchAsAuthor
{
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly DateTimeImmutable|null $bornOn,
	)
	{
	}
}


final class FetchAsTag
{
	public function __construct(
		public readonly int $id,
		public readonly bool $isGlobal,
	)
	{
	}
}


final class FetchAsAuthorAge
{
	public function __construct(
		public readonly int $age,
	)
	{
	}
}


final class FetchAsAuthorBooks
{
	public function __construct(
		public readonly mixed $books,
	)
	{
	}
}


final class FetchAsBookPreviousPart
{
	public function __construct(
		public readonly int|null $previousPart,
	)
	{
	}
}


final class FetchAsBookPrice
{
	public function __construct(
		public readonly mixed $price,
	)
	{
	}
}


final class FetchAsContent
{
	public function __construct(
		public readonly int $id,
	)
	{
	}
}


final class FetchAsBookTypo
{
	public function __construct(
		public readonly string $titel,
	)
	{
	}
}


final class FetchAsBookNextPart
{
	public function __construct(
		public readonly int $id,
		public readonly int|null $nextPart,
	)
	{
	}
}


final class FetchAsAuthorBookCount
{
	public function __construct(
		public readonly int $id,
		public readonly int $bookCount,
	)
	{
	}
}


class CollectionFetchAsTest extends DataTestCase
{
	protected function setUp()
	{
		parent::setUp();
		if ($this->section === Helper::SECTION_ARRAY) {
			Environment::skip('fetchAs() is available on DbalCollection only.');
		}
	}


	public function testScalars(): void
	{
		$collection = $this->orm->books->findAll()->orderBy('id');
		assert($collection instanceof DbalCollection);

		$rows = $collection->fetchAs(FetchAsBookTitle::class);

		Assert::equal([
			new FetchAsBookTitle(1, 'Book 1'),
			new FetchAsBookTitle(2, 'Book 2'),
			new FetchAsBookTitle(3, 'Book 3'),
			new FetchAsBookTitle(4, 'Book 4'),
		], $rows);
	}


	public function testWrappersAndForeignKeys(): void
	{
		$collection = $this->orm->books->findAll()->orderBy('id');
		assert($collection instanceof DbalCollection);
		$books = $collection->fetchAll();

		$rows = $collection->fetchAs(FetchAsBookDetail::class);

		Assert::count(4, $rows);
		foreach ($rows as $i => $row) {
			$book = $books[$i];
			Assert::same($book->id, $row->id);
			Assert::same($book->author->id, $row->author);
			Assert::same($book->translator?->id, $row->translator);
			Assert::same($book->genre, $row->genre);
			Assert::equal($book->publishedAt, $row->publishedAt);
			Assert::same($book->printedAt, $row->printedAt);
		}
		Assert::same(null, $rows[1]->translator);
		Assert::same(GenreEnum::SCIFI, $rows[0]->genre);
	}


	public function testDateWrapper(): void
	{
		$author = $this->orm->authors->getByIdChecked(1);
		$author->bornOn = '2000-01-02';
		$this->orm->persistAndFlush($author);

		$this->orm->clear();
		$rows = $this->fetchAs($this->orm->authors->findAll()->orderBy('id'), FetchAsAuthor::class);

		Assert::equal($this->orm->authors->getByIdChecked(1)->bornOn, $rows[0]->bornOn);
		Assert::same('2000-01-02', $rows[0]->bornOn?->format('Y-m-d'));
		Assert::equal('Writer 1', $rows[0]->name);
		Assert::null($rows[1]->bornOn);
	}


	public function testConventionsConverter(): void
	{
		$rows = $this->fetchAs($this->orm->tags->findAll()->orderBy('id'), FetchAsTag::class);

		Assert::equal([new FetchAsTag(1, true), new FetchAsTag(2, true), new FetchAsTag(3, false)], $rows);
	}


	public function testConverterIsNotCalledForMissingColumn(): void
	{
		$collection = $this->orm->tags->findAll()->orderBy('id');
		assert($collection instanceof DbalCollection);
		$collection->getQueryBuilder()->select('%table.id', 'tags');

		// the is_global converter would turn a missing value into false
		Assert::exception(
			fn() => $collection->fetchAs(FetchAsTag::class),
			NullValueException::class,
			'Property NextrasTests\Orm\Tag::$isGlobal is not nullable.',
		);
	}


	public function testRejectedParameters(): void
	{
		$books = $this->orm->books->findAll();
		$authors = $this->orm->authors->findAll();
		$cases = [
			[
				$authors,
				FetchAsAuthorAge::class,
				'Parameter $age of %S% cannot be fetched: only stored scalar, %A%, NextrasTests\\Orm\\Author::$age is not one of them.',
			],
			[$authors, FetchAsAuthorBooks::class, '%A%Author::$books is not one of them.'],
			[$books, FetchAsBookPreviousPart::class, '%A%Book::$previousPart is not one of them.'],
			[$books, FetchAsBookPrice::class, '%A%Book::$price is not one of them.'],
			[$this->orm->contents->findAll(), FetchAsContent::class, '%A%single table inheritance%A%'],
		];
		foreach ($cases as [$collection, $className, $message]) {
			Assert::exception(
				fn() => $this->fetchAs($collection, $className),
				InvalidArgumentException::class,
				$message,
			);
		}
	}


	public function testCustomSelectColumns(): void
	{
		$collection = $this->orm->authors->findAll()->orderBy('id');
		assert($collection instanceof DbalCollection);
		$collection->getQueryBuilder()
			->addSelect('(SELECT COUNT(*) FROM books WHERE books.author_id = authors.id) AS book_count');

		$rows = $collection->fetchAs(FetchAsAuthorBookCount::class);

		Assert::equal([new FetchAsAuthorBookCount(1, 2), new FetchAsAuthorBookCount(2, 2)], $rows);
	}


	public function testMissingExtraColumn(): void
	{
		Assert::exception(
			fn() => $this->fetchAs($this->orm->authors->findAll(), FetchAsAuthorBookCount::class),
			InvalidArgumentException::class,
			'Parameter $bookCount of %S% matches no property of NextrasTests\Orm\Author nor a selected column.',
		);
		Assert::exception(
			fn() => $this->fetchAs($this->orm->books->findAll(), FetchAsBookTypo::class),
			InvalidArgumentException::class,
			'Parameter $titel of %S% matches no property of NextrasTests\\Orm\\Book nor a selected column.',
		);
	}


	public function testFilterOverHasMany(): void
	{
		$collection = $this->orm->authors->findBy(['books->title' => ['Book 1', 'Book 2', 'Book 3']])->orderBy('id');

		$rows = $this->fetchAs($collection, FetchAsAuthor::class);

		Assert::same([1, 2], array_map(fn(FetchAsAuthor $row) => $row->id, $rows));
	}


	public function testOwningOneHasOneForeignKey(): void
	{
		$rows = $this->fetchAs($this->orm->books->findAll()->orderBy('id'), FetchAsBookNextPart::class);

		Assert::same([null, null, null, 3], array_map(fn(FetchAsBookNextPart $row) => $row->nextPart, $rows));
	}


	public function testFilterOverManyHasManyWithSameNamedGroupByColumns(): void
	{
		// grouping over the m:m join plus ordering by two same-named columns (author.name, publisher.name) makes
		// MySQL add the __nextras_fix columns to the select
		$collection = $this->orm->books->findBy([
			ICollection::OR,
			'tags->id' => 1,
			'author->name' => 'Writer 2',
			'publisher->name' => 'Nextras publisher C',
		])->orderBy('author->name')->orderBy('publisher->name');

		$rows = [];
		$queries = $this->getQueries(function () use ($collection, &$rows): void {
			$rows = $this->fetchAs($collection, FetchAsBookTitle::class);
		});
		if ($this->section === Helper::SECTION_MYSQL) {
			Assert::contains('__nextras_fix_', $queries[0] ?? '');
		}

		Assert::same([1, 4, 3], array_map(fn(FetchAsBookTitle $row) => $row->id, $rows));
	}


	public function testLimit(): void
	{
		$rows = $this->fetchAs($this->orm->books->findAll()->orderBy('id')->limitBy(2, 1), FetchAsBookTitle::class);

		Assert::equal([new FetchAsBookTitle(2, 'Book 2'), new FetchAsBookTitle(3, 'Book 3')], $rows);
	}


	public function testSingleQueryAndNoEntityEvents(): void
	{
		$collection = $this->orm->books->findAll()->orderBy('id');
		assert($collection instanceof DbalCollection);
		$fetchEvents = 0;
		$collection->subscribeOnEntityFetch(function () use (&$fetchEvents): void {
			$fetchEvents++;
		});

		$queries = $this->getQueries(function () use ($collection): void {
			$collection->fetchAs(FetchAsBookDetail::class);
		});

		Assert::count(1, $queries ?? []);
		Assert::same(0, $fetchEvents);
		// no entity was hydrated into the identity map, so getById() has to query
		$queries = $this->getQueries(function (): void {
			$_ = $this->orm->books->getByIdChecked(1);
		});
		Assert::count(1, $queries ?? []);
	}


	public function testRowsAsStored(): void
	{
		$collection = $this->orm->books->findAll()->orderBy('id');
		$book = $this->orm->books->getByIdChecked(1);
		$book->title = 'Changed in memory';

		$rows = $this->fetchAs($collection, FetchAsBookTitle::class);

		Assert::same('Book 1', $rows[0]->title);
		Assert::same('Changed in memory', $collection->fetchChecked()->title);
		Assert::count(4, $collection->fetchAll());
	}


	public function testRelationshipBoundCollection(): void
	{
		$author = $this->orm->authors->getByIdChecked(1);
		$collection = $author->books->toCollection();
		Assert::exception(
			fn() => $this->fetchAs($collection, FetchAsBookTitle::class),
			InvalidStateException::class,
			'%A%relationship%A%',
		);
	}


	/**
	 * @template T of object
	 * @param ICollection<*> $collection
	 * @param class-string<T> $className
	 * @return list<T>
	 */
	private function fetchAs(ICollection $collection, string $className): array
	{
		assert($collection instanceof DbalCollection);
		return $collection->fetchAs($className);
	}
}


$test = new CollectionFetchAsTest();
$test->run();
