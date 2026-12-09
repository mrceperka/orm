<?php declare(strict_types = 1);

namespace Nextras\Orm\Mapper\Dbal;


use Closure;
use Nextras\Orm\Entity\ImmutableValuePropertyWrapper;
use Nextras\Orm\Entity\Reflection\EntityMetadata;
use Nextras\Orm\Entity\Reflection\PropertyMetadata;
use Nextras\Orm\Entity\Reflection\PropertyRelationshipMetadata as Relationship;
use Nextras\Orm\Exception\InvalidArgumentException;
use Nextras\Orm\Exception\InvalidStateException;
use Nextras\Orm\Exception\NullValueException;
use Nextras\Orm\Mapper\Dbal\Conventions\Conventions;
use Nextras\Orm\Mapper\Dbal\Conventions\IConventions;
use ReflectionClass;
use ReflectionMethod;
use function array_key_exists;
use function get_debug_type;
use function is_subclass_of;


/**
 * Creates DTOs from rows converted to the entity format, without creating entities.
 * @internal Used by DbalCollection::fetchAs().
 * @template T of object
 */
final class DtoPlan
{
	/** @var list<Closure(array<string, mixed>): mixed> */
	private array $steps = [];

	/** Converts the whole storage row to the entity format; null if the steps read the storage row directly. */
	private IConventions|null $rowConventions = null;


	/**
	 * @param IConventions|null $conventions Conventions converting storage rows; null if rows are already in the
	 *                                       entity format.
	 */
	public function __construct(
		/** @var class-string<T> */
		private readonly string $className,
		EntityMetadata $metadata,
		IConventions|null $conventions = null,
	)
	{
		$parameters = (new ReflectionClass($className))->getConstructor()?->getParameters() ?? [];
		$columns = $conventions !== null ? self::getColumns($parameters, $metadata, $conventions) : null;
		if ($columns === null) {
			$this->rowConventions = $conventions;
		}

		foreach ($parameters as $parameter) {
			$name = $parameter->name;
			$this->steps[] = $metadata->hasProperty($name)
				? $this->createPropertyStep($metadata->getProperty($name), ...($columns[$name] ?? [$name, null]))
				: $this->createColumnStep($name, $metadata->className);
		}
	}


	/**
	 * @param array<string, mixed> $row Storage row, or a row in the entity format if no conventions were given.
	 * @return T
	 */
	public function create(array $row): object
	{
		if ($this->rowConventions !== null) {
			$row = $this->rowConventions->convertStorageToEntity($row);
		}
		$args = [];
		foreach ($this->steps as $step) {
			$args[] = $step($row);
		}
		return new ($this->className)(...$args);
	}


	/**
	 * Maps the parameters to their storage columns and converters, so that only these columns are converted. Returns
	 * null when the whole row has to be converted instead: for custom conversions, extra columns or ambiguous names.
	 * @param list<\ReflectionParameter> $parameters
	 * @return array<string, array{string, callable|null}>|null
	 */
	private static function getColumns(array $parameters, EntityMetadata $metadata, IConventions $conventions): array|null
	{
		if (
			!$conventions instanceof Conventions
			|| (new ReflectionMethod($conventions, 'convertStorageToEntity'))->getDeclaringClass()->name !== Conventions::class
		) {
			return null;
		}

		$columns = [];
		foreach ($parameters as $parameter) {
			$name = $parameter->name;
			if (!$metadata->hasProperty($name)) {
				return null;
			}
			$storageKey = $conventions->convertEntityToStorageKey($name);
			if ($conventions->convertStorageToEntityKey($storageKey) !== $name) {
				return null;
			}
			$columns[$name] = [$storageKey, $conventions->getStorageToEntityConverter($storageKey)];
		}
		return $columns;
	}


	/**
	 * A parameter that is not an entity property is filled from a custom selected column of the same (converted) name.
	 * @return Closure(array<string, mixed>): mixed
	 */
	private function createColumnStep(string $name, string $entityClassName): Closure
	{
		$className = $this->className;
		return static function (array $data) use ($name, $className, $entityClassName): mixed {
			if (!array_key_exists($name, $data)) {
				throw new InvalidArgumentException(
					"Parameter \$$name of $className matches no property of $entityClassName nor a selected column.",
				);
			}
			return $data[$name];
		};
	}


	/**
	 * @return Closure(array<string, mixed>): mixed
	 */
	private function createPropertyStep(PropertyMetadata $property, string $key, callable|null $converter): Closure
	{
		$relationship = $property->relationship;
		$isForeignKey = $relationship !== null && (
			$relationship->type === Relationship::MANY_HAS_ONE
			|| ($relationship->type === Relationship::ONE_HAS_ONE && $relationship->isMain)
		);
		$isStoredValue = $relationship === null && !$property->isVirtual && (
			$property->wrapper === null || is_subclass_of($property->wrapper, ImmutableValuePropertyWrapper::class)
		);
		if ($property->hasPropertyHooks || $property->hasGetter !== null || (!$isForeignKey && !$isStoredValue)) {
			throw new InvalidArgumentException(
				"Parameter \${$property->name} of {$this->className} cannot be fetched: only stored scalar, date-time "
				. 'and enum properties without a getter, and m:1 or owning 1:1 relationships (as the foreign key) are '
				. "supported, {$property->containerClassname}::\${$property->name} is not one of them.",
			);
		}

		$name = $property->name;
		$isNullable = $property->isNullable;
		$wrapper = $property->wrapper !== null && !$isForeignKey ? $property->getWrapperPrototype() : null;
		assert($wrapper === null || $wrapper instanceof ImmutableValuePropertyWrapper);

		return static function (array $data) use ($property, $name, $key, $converter, $isNullable, $isForeignKey, $wrapper): mixed {
			$value = $data[$key] ?? null;
			if ($converter !== null && array_key_exists($key, $data)) {
				$value = $converter($value, $name);
			}
			if ($value === null) {
				if (!$isNullable) {
					throw new NullValueException($property);
				}
				return null;
			}

			if ($isForeignKey) {
				return $value; // the entity keeps the stored foreign key as is
			} elseif ($wrapper !== null) {
				return $wrapper->convertFromRawValue($value);
			} elseif (!$property->isValid($value)) {
				$type = get_debug_type($value);
				throw new InvalidStateException(
					"Value of type '$type' is not valid for property {$property->containerClassname}::\$$name.",
				);
			}
			return $value;
		};
	}
}
