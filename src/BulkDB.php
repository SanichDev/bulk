<?php

declare(strict_types=1);

namespace PDOBulk\Db;

abstract class BulkDB
{

    private $pdo;

    protected $table;

    protected $ifields = [];
    protected $cfields = [];
    protected $ufields = [];
    protected $efields = [];
    protected $rfields = [];
    protected $style = [];

    protected $fstyle = '';
    protected $sstyle = '';

    protected $inumFields;
    protected $cnumFields;
    protected $enumFields;
    protected $rnumFields;

    private $operationsPerQuery = 0;
    private $preparedStatement;

    private $ibuffer = [];

    private $ibufferSize = 0;

    private $totalOperations = 0;

    private $affectedRows = 0;

    public function __construct(\PDO $pdo, int $operationsPerQuery, string $table, array $ifields = [], array $cfields = [], array $efields = [], array $rfields = [], array $style = [])
    {

	if ($operationsPerQuery < 1) {
	    throw new \InvalidArgumentException('The number of operations per query must be 1 or more');
	}

	$table = $this->addQuotes($table);

	foreach ($ifields as $i => $value) {
	    $ifields[$i] = $this->addQuotes($value);
	}
	foreach ($cfields as $i => $value) {
	    $cfields[$i] = $this->addQuotes($value);
	}
	foreach ($rfields as $i => $value) {
	    $rfields[$i] = $this->addQuotes($value);
	}

	$inumFields = count($ifields);
	$cnumFields = count($cfields);
	$enumFields = count($efields);
	$rnumFields = count($rfields);

	if ($inumFields === 0) {
	    throw new \InvalidArgumentException('The field list is empty');
	}

	$this->pdo     = $pdo;
	$this->table   = $table;
	$this->ifields = $ifields;

	$this->inumFields = $inumFields;

	if ($cnumFields >= 1) {
	    $this->cfields = $cfields;
	}

	if ($enumFields >= 1) {

		$regpat = '/[+\-*\/|]/';
		$delims = '+-*\/|';

	    if ($this instanceof PSLInsUpd) {

		$iname = 'EXCLUDED.';
		$ename = '';

	    } elseif ($this instanceof MSLInsUpd) {

		$iname = 'new.';
		$ename = '';

	    } else {

		throw new \InvalidArgumentException('Class not supported');

	    }

	    $ufields = [];

			foreach ($efields as $efield) {

				if (preg_match($regpat, $efield)) {

					$earray = preg_split('/([' . preg_quote($delims, '/') . '])/', $efield, -1, PREG_SPLIT_DELIM_CAPTURE);

					// Basic validation: expect at least left operand, operator and right operand
					if (count($earray) < 3 || !isset($earray[0]) || !isset($earray[1]) || !isset($earray[2])) {
						throw new \InvalidArgumentException('Invalid format for efields element: ' . $efield);
					}

					$efs = $this->addQuotes($earray[0]);
					$ese = $this->addQuotes($earray[2]);

					$eop = $earray[1];

					if ($eop === '+') {

						$fill = $efs . ' = ' . $iname . $efs . $ename . ' + ' . $table . '.' . $ese;
						$ufields[] = $fill;
						continue;

					} elseif ($eop === '-') {

						$fill = $efs . ' = ' . $iname . $efs . $ename . ' - ' . $table . '.' . $ese;
						$ufields[] = $fill;
						continue;

					} elseif ($eop === '*') {

						$fill = $efs . ' = ' . $iname . $efs . $ename . ' * ' . $table . '.' . $ese;
						$ufields[] = $fill;
						continue;

					} elseif ($eop === '/') {

						$fill = $efs . ' = ' . $iname . $efs . $ename . ' / ' . $table . '.' . $ese;
						$ufields[] = $fill;
						continue;

					} elseif ($eop === '|') {

						// for concatenation expect structure like: left | right | delimiter
						if (count($earray) < 5 || !isset($earray[4]) || $earray[4] === '') {
							throw new \InvalidArgumentException('The concatenation delimiter can not be empty and must be present for operator | in: ' . $efield);
						}

						$edl = $earray[4];
						$edl = str_replace("'", "''", $edl);
						$fill = $efs . ' = CONCAT_WS(\'' . $edl . '\', ' . $iname . $efs . $ename . ', ' . $table . '.' . $ese . ')';
						$ufields[] = $fill;
						continue;

					} else {

						throw new \InvalidArgumentException('Mode not supported: ' . $eop);

					}

				}

				$fill = $this->addQuotes($efield) . " = {$iname}" . $this->addQuotes($efield) . "{$ename}";
				$ufields[] = $fill;

			}

	    $this->ufields = $ufields;

	}

	if ($rnumFields >= 1) {
		$this->rfields = $rfields;
	}

	if (!empty($style)) {

		$regpat = '/[|]/';
		$delims = '|';


			foreach ($style as $setting) {

				if (preg_match($regpat, $setting)) {

					$sarray = preg_split('/([' . preg_quote($delims, '/') . '])/', $setting);

		    if (!empty($sarray[0])) $this->fstyle = $sarray[0];
		    if (!empty($sarray[1])) $this->sstyle = $sarray[1];

		} else {

		    $this->fstyle = $style[0];

		}

	    }

	}

	$this->operationsPerQuery = $operationsPerQuery;

	$query = $this->getQuery($operationsPerQuery);
	$this->preparedStatement = $this->pdo->prepare($query);

    }

	/**
	 * Add values to the internal buffer. When the buffer reaches
	 * operationsPerQuery the batch is executed.
	 *
	 * @param mixed ...$ivalues
	 * @return array|bool array when RETURNING result exists, true on successful write without RETURNING, false if not flushed yet
	 * @throws \InvalidArgumentException on invalid values count
	 * @throws \PDOException on database execution errors (will rethrow)
	 */
	public function queue(...$ivalues): array|bool
	{

	$icount = count($ivalues);

	if ($icount !== $this->inumFields) {
	    throw new \InvalidArgumentException(sprintf('The number of values (%u) does not match the field count (%u).', $icount, $this->inumFields));
	}

	foreach ($ivalues as $ivalue) {
	    $this->ibuffer[] = $ivalue;
	}

	$this->ibufferSize++;
	$this->totalOperations++;

		if ($this->ibufferSize !== $this->operationsPerQuery) {
			return false;
		}

		$statement = $this->preparedStatement;

		// Preserve current batch size for rollback on error
		$batchSize = $this->ibufferSize;

		try {
			$statement->execute($this->ibuffer);

			$result = null;

			if ((!empty($this->fstyle)) && (empty($this->sstyle))) {
				$result = $statement->fetchAll(constant($this->fstyle));
			} elseif ((!empty($this->fstyle)) && (!empty($this->sstyle))) {
				$result = $statement->fetchAll(constant($this->fstyle)|constant($this->sstyle));
			}

			$this->affectedRows += $statement->rowCount();

			$this->ibuffer = [];
			$this->ibufferSize = 0;

			if (!empty($result)) {
				return $result;
			} else {
				return true;
			}

		} catch (\Throwable $e) {
			// Rollback counters related to this failed batch
			$this->totalOperations -= $batchSize;
			if ($this->totalOperations < 0) $this->totalOperations = 0;
			$this->ibuffer = [];
			$this->ibufferSize = 0;
			throw $e;
		}

    }

	/**
	 * Same as queue but accepts an array of values for a single record.
	 *
	 * @param array $ivalues
	 * @return array|bool
	 * @throws \InvalidArgumentException
	 * @throws \PDOException
	 */
	public function queuearray(array $ivalues = []): array|bool
	{

	$icount = count($ivalues);

	if ($icount !== $this->inumFields) {
	    throw new \InvalidArgumentException(sprintf('The number of values (%u) does not match the field count (%u).', $icount, $this->inumFields));
	}

	foreach ($ivalues as $ivalue) {
	    $this->ibuffer[] = $ivalue;
	}

	$this->ibufferSize++;
	$this->totalOperations++;

		if ($this->ibufferSize !== $this->operationsPerQuery) {
			return false;
		}

		$statement = $this->preparedStatement;
		$batchSize = $this->ibufferSize;

		try {
			$statement->execute($this->ibuffer);

			$result = null;

			if ((!empty($this->fstyle)) && (empty($this->sstyle))) {
				$result = $statement->fetchAll(constant($this->fstyle));
			} elseif ((!empty($this->fstyle)) && (!empty($this->sstyle))) {
				$result = $statement->fetchAll(constant($this->fstyle)|constant($this->sstyle));
			}

			$this->affectedRows += $statement->rowCount();

			$this->ibuffer = [];
			$this->ibufferSize = 0;

			if (!empty($result)) {
				return $result;
			} else {
				return true;
			}

		} catch (\Throwable $e) {
			$this->totalOperations -= $batchSize;
			if ($this->totalOperations < 0) $this->totalOperations = 0;
			$this->ibuffer = [];
			$this->ibufferSize = 0;
			throw $e;
		}

    }

    public function flush(): ?array
    {

		if ($this->ibufferSize === 0) {
			return null;
		}

		$query = $this->getQuery($this->ibufferSize);
		$statement = $this->pdo->prepare($query);

		$batchSize = $this->ibufferSize;

		try {
			$statement->execute($this->ibuffer);

			$result = null;

			if ((!empty($this->fstyle)) && (empty($this->sstyle))) {
				$result = $statement->fetchAll(constant($this->fstyle));
			} elseif ((!empty($this->fstyle)) && (!empty($this->sstyle))) {
				$result = $statement->fetchAll(constant($this->fstyle)|constant($this->sstyle));
			}

			$this->affectedRows += $statement->rowCount();

			$this->ibuffer = [];
			$this->ibufferSize = 0;

			if (!empty($result)) {
				return $result;
			}

			return null;

		} catch (\Throwable $e) {
			// Rollback totalOperations for this failed batch
			$this->totalOperations -= $batchSize;
			if ($this->totalOperations < 0) $this->totalOperations = 0;
			$this->ibuffer = [];
			$this->ibufferSize = 0;
			throw $e;
		}

    }

    public function reset() : void
    {

	$this->affectedRows = 0;
	$this->totalOperations = 0;

    }

    public function resetbuf() : void
    {

	$this->ibuffer = [];
	$this->ibufferSize = 0;
    }

    public function resetall() : void
    {

	$this->ibuffer = [];
	$this->ibufferSize = 0;
	$this->affectedRows = 0;
	$this->totalOperations = 0;

    }

    public function getTotalOperations() : int
    {

	return $this->totalOperations;

    }

    public function getFlushedOperations() : int
    {

	return $this->totalOperations - $this->ibufferSize;

    }

    public function getPendingOperations() : int
    {

	return $this->ibufferSize;

    }

    public function getAffectedRows() : int
    {

	return $this->affectedRows;

    }

	/**
	 * Рассчитать максимально безопасное количество операций за один bulk-запрос
	 * исходя из ограничения PDO на число параметров (65535).
	 * Возвращает floor(65535 / $columns).
	 *
	 * @param int $columns Количество колонок/параметров в одной записи
	 * @return int Рекомендуемое максимальное значение operationsPerQuery
	 * @throws \InvalidArgumentException если $columns < 1
	 */
	public static function recommendedOperations(int $columns): int
	{
		if ($columns < 1) {
			throw new \InvalidArgumentException('Columns must be 1 or greater');
		}

		// PDO limit for bound parameters per statement
		$pdoLimit = 65535;

		return intdiv($pdoLimit, $columns);
	}

    protected function addQuotes(string $field): string
    {

		// Special suffix :IS_RAW allows passing raw SQL expressions.
		// WARNING: raw expressions are inserted without quoting and MUST be trusted/static.
		if (str_contains($field, ':IS_RAW')) {
			return str_replace(':IS_RAW', '', $field);
		}

		$q = $this->getQuoteChar();
		$escaped = str_replace($q, $q . $q, $field);

		return $q . $escaped . $q;

    }

    abstract protected function getQuoteChar(): string;

    abstract protected function getQuery(int $numRecords) : string;

}
