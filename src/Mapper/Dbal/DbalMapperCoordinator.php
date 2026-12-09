<?php declare(strict_types = 1);

namespace Nextras\Orm\Mapper\Dbal;


use Nextras\Dbal\IConnection;
use Nextras\Orm\Exception\InvalidStateException;


class DbalMapperCoordinator
{
	/** Transaction nesting level opened by {@see beginTransaction()}, null if no transaction is active. */
	private int|null $transactionLevel = null;


	public function __construct(
		private readonly IConnection $connection,
	)
	{
	}


	public function beginTransaction(): void
	{
		if ($this->transactionLevel === null) {
			$this->connection->beginTransaction();
			$this->transactionLevel = $this->connection->getTransactionNestedIndex();
		}
	}


	public function flush(): void
	{
		if ($this->transactionLevel !== null) {
			$this->assertTransactionLevel('flush');
			$this->connection->commitTransaction();
			$this->transactionLevel = null;
		}
	}


	public function rollback(): void
	{
		if ($this->transactionLevel !== null) {
			$this->assertTransactionLevel('roll back');
			$this->connection->rollbackTransaction();
			$this->transactionLevel = null;
		}
	}


	/**
	 * Returns the transaction nesting level opened by persisting, null if Orm has no transaction open.
	 */
	public function getTransactionLevel(): int|null
	{
		return $this->transactionLevel;
	}


	/**
	 * Forgets the transaction of Orm without touching the connection. Use it when the connection has already rolled
	 * it back, e.g. after {@see IConnection::transactional()} unwound a failed flush or after a reconnect; otherwise
	 * every following flush() would throw because the connection is no longer at the level opened by persisting.
	 */
	public function reset(): void
	{
		$this->transactionLevel = null;
	}


	/**
	 * Committing or rolling back always closes the innermost transaction level; it must be the one opened here,
	 * otherwise a transaction of someone else (e.g. IConnection::transactional()) would be closed instead.
	 */
	private function assertTransactionLevel(string $action): void
	{
		$currentLevel = $this->connection->getTransactionNestedIndex();
		if ($currentLevel === $this->transactionLevel) {
			return;
		}

		throw new InvalidStateException(
			"Cannot $action: the transaction was started by persisting at nesting level $this->transactionLevel, "
			. "but the connection is at level $currentLevel. "
			. ($currentLevel > $this->transactionLevel
				? 'A nested transaction was opened after persisting (e.g. by transactional()); '
					. 'flush before opening it, or persist inside it.'
				: 'The transaction was already committed or rolled back outside of Orm.'),
		);
	}
}
