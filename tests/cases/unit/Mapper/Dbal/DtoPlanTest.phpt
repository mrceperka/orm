<?php declare(strict_types = 1);

/**
 * @testCase
 */

namespace NextrasTests\Orm\Mapper\Dbal;


use DateTimeImmutable;
use Mockery;
use Nextras\Orm\Entity\Entity;
use Nextras\Orm\Entity\ImmutableValuePropertyWrapper;
use Nextras\Orm\Entity\IProperty;
use Nextras\Orm\Entity\Reflection\EntityMetadata;
use Nextras\Orm\Entity\Reflection\MetadataParser;
use Nextras\Orm\Entity\Reflection\PropertyMetadata;
use Nextras\Orm\Exception\InvalidArgumentException;
use Nextras\Orm\Exception\InvalidStateException;
use Nextras\Orm\Exception\NullValueException;
use Nextras\Orm\Mapper\Dbal\Conventions\IConventions;
use Nextras\Orm\Mapper\Dbal\DtoPlan;
use NextrasTests\Orm\TestCase;
use Tester\Assert;

require_once __DIR__ . '/../../../../bootstrap.php';


final class UpperCaseWrapper extends ImmutableValuePropertyWrapper
{
	public function convertToRawValue($value)
	{
		return is_string($value) ? strtolower($value) : $value;
	}


	public function convertFromRawValue($value)
	{
		return is_string($value) ? strtoupper($value) : $value;
	}
}


final class StatefulWrapper implements IProperty
{
	private mixed $value = null;


	public function __construct(PropertyMetadata $propertyMetadata)
	{
	}


	public function convertToRawValue($value)
	{
		return $value;
	}


	public function setRawValue($value): void
	{
		$this->value = $value;
	}


	public function getRawValue()
	{
		return $this->value;
	}
}


/**
 * @property int|null $id {primary}
 * @property string $name
 * @property int $quantity
 * @property float $price
 * @property bool $isActive
 * @property string|null $note
 * @property string $code {wrapper \NextrasTests\Orm\Mapper\Dbal\UpperCaseWrapper}
 * @property mixed $state {wrapper \NextrasTests\Orm\Mapper\Dbal\StatefulWrapper}
 * @property DateTimeImmutable $createdAt
 * @property DateTimeImmutable|null $updatedAt
 * @property-read int $computed {virtual}
 */
final class DtoPlanEntity extends Entity
{
}


final class ScalarRow
{
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly int $quantity,
		public readonly float $price,
		public readonly bool $isActive,
		public readonly string|null $note,
	)
	{
	}
}


final class CodeRow
{
	public function __construct(
		public readonly string $code,
	)
	{
	}
}


final class DateRow
{
	public function __construct(
		public readonly DateTimeImmutable $createdAt,
		public readonly DateTimeImmutable|null $updatedAt,
	)
	{
	}
}


final class NullableNameRow
{
	public function __construct(
		public readonly string|null $name,
	)
	{
	}
}


final class ExtraColumnRow
{
	public function __construct(
		public readonly int $id,
		public readonly int $itemCount,
	)
	{
	}
}


final class ComputedRow
{
	public function __construct(
		public readonly int $computed,
	)
	{
	}
}


final class StateRow
{
	public function __construct(
		public readonly mixed $state,
	)
	{
	}
}


class DtoPlanTest extends TestCase
{
	public function testScalarsAreCoercedAsByTheEntity(): void
	{
		$row = $this->create(ScalarRow::class, [
			'id' => '5',
			'name' => 42,
			'quantity' => '7',
			'price' => '1.5',
			'isActive' => '1',
			'note' => null,
		]);

		Assert::equal(new ScalarRow(5, '42', 7, 1.5, true, null), $row);
	}


	public function testMissingNullableValueIsNull(): void
	{
		$row = $this->create(ScalarRow::class, ['id' => 1, 'name' => 'a', 'quantity' => 1, 'price' => 1.0, 'isActive' => false]);

		Assert::null($row->note);
	}


	public function testNullInNonNullableProperty(): void
	{
		foreach ([['name' => null], []] as $data) {
			Assert::exception(
				fn() => $this->create(NullableNameRow::class, $data),
				NullValueException::class,
				'Property NextrasTests\Orm\Mapper\Dbal\DtoPlanEntity::$name is not nullable.',
			);
		}
	}


	public function testInvalidValue(): void
	{
		Assert::exception(
			fn() => $this->create(ScalarRow::class, ['id' => 1, 'name' => 'a', 'quantity' => 1, 'price' => 1.0, 'isActive' => 'abc']),
			InvalidStateException::class,
			"Value of type 'string' is not valid for property NextrasTests\\Orm\\Mapper\\Dbal\\DtoPlanEntity::\$isActive.",
		);
	}


	public function testImmutableValueWrappers(): void
	{
		Assert::same('ABC', $this->create(CodeRow::class, ['code' => 'abc'])->code);

		$row = $this->create(DateRow::class, ['createdAt' => '2021-01-02 03:04:05', 'updatedAt' => null]);
		Assert::same('2021-01-02 03:04:05', $row->createdAt->format('Y-m-d H:i:s'));
		Assert::null($row->updatedAt);
	}


	public function testExtraColumns(): void
	{
		Assert::equal(new ExtraColumnRow(1, 3), $this->create(ExtraColumnRow::class, ['id' => 1, 'itemCount' => 3]));
		Assert::exception(
			fn() => $this->create(ExtraColumnRow::class, ['id' => 1]),
			InvalidArgumentException::class,
			'Parameter $itemCount of NextrasTests\Orm\Mapper\Dbal\ExtraColumnRow matches no property of NextrasTests\Orm\Mapper\Dbal\DtoPlanEntity nor a selected column.',
		);
	}


	public function testCustomConventionsConvertTheWholeRow(): void
	{
		$conventions = Mockery::mock(IConventions::class);
		$conventions->shouldReceive('convertStorageToEntity')
			->once()
			->with(['code_column' => 'abc'])
			->andReturn(['code' => 'abc']);

		$plan = new DtoPlan(CodeRow::class, $this->getMetadata(), $conventions);

		Assert::same('ABC', $plan->create(['code_column' => 'abc'])->code);
	}


	public function testUnsupportedProperties(): void
	{
		foreach ([ComputedRow::class => 'computed', StateRow::class => 'state'] as $className => $property) {
			Assert::exception(
				fn() => new DtoPlan($className, $this->getMetadata()),
				InvalidArgumentException::class,
				"Parameter \$$property of $className cannot be fetched: only stored scalar, %A%, NextrasTests\\Orm\\Mapper\\Dbal\\DtoPlanEntity::\$$property is not one of them.",
			);
		}
	}


	/**
	 * @template T of object
	 * @param class-string<T> $className
	 * @param array<string, mixed> $data
	 * @return T
	 */
	private function create(string $className, array $data): object
	{
		return (new DtoPlan($className, $this->getMetadata()))->create($data);
	}


	private function getMetadata(): EntityMetadata
	{
		$dependencies = [];
		return (new MetadataParser([]))->parseMetadata(DtoPlanEntity::class, $dependencies);
	}
}


$test = new DtoPlanTest();
$test->run();
