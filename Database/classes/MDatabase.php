<?php namespace EC\Database;
defined( '_ESPADA' ) or die( NO_ACCESS);

use E, EC;
use EC\Config\CConfig;
use EC\Log\HLog;
use Exception;

class MDatabase extends E\Module {

    static public $MinLogTimeSpan = null;
    static public $MaxInsertRows = 50000;
    // static public $MaxInsertRows_InTransaction = 100000;


    static public function SetMinLogTimeSpan(float $minLogTimeSpan) : void {
        self::$MinLogTimeSpan = $minLogTimeSpan;
    }


	private $prefix = null;

	private $mysqli = null;
	private $useTransactions = true;

	private $transaction_Autocommit = true;

	private $lastQuery = null;

	public function __construct(E\Site $site, $prefix = 'default') {
		parent::__construct($site);

		$this->prefix = $prefix;
	}

	/* Escapes */
	public function escapeArray_Int($array) {
		$database_arr_vals = [];
		foreach ($array as $arr_val)
			$database_arr_vals[] = $this->escapeInt($arr_val);
		return '(' . implode(',', $database_arr_vals) . ')';
	}

	public function escapeArray_String($array) {
		$database_arr_vals = [];
		foreach ($array as $arr_val)
			$database_arr_vals[] = $this->escapeString($arr_val);
		return '(' . implode(',', $database_arr_vals) . ')';
	}

	public function escapeBool($value) {
		if ($value === null)
			return 'NULL';

		if ((bool)$value)
			return '1';

		return '0';
	}

	public function escapeTime_Date($time) {
		if ($time === null)
			return 'NULL';

		return '\'' . gmdate('Y-m-d', (0 + $time)) . '\'';
	}

	// public function escapeDateMillis($time)
	// {
	// 	if ($time === null)
	// 		return 'null';
	//
	// 	return '\'' . gmdate('Y-m-d', $time / 1000) . '\'';
	// }

	public function escapeTime_DateTime($time) {
		if ($time === null)
			return 'NULL';

		return '\'' . gmdate('Y-m-d H:i:s', (0 + (int)$time)) . '\'';
	}

	public function escapeFloat($value) {
		if ($value === null)
			return 'NULL';

		return (string)((float)$value);
	}

	public function escapeInt($value) {
		if ($value === null)
			return 'NULL';

        return (string)((int)$value);
    }
    
    public function escapeLong($value) {
        if ($value === null)
			return 'NULL';

        return (string)(round((int)$value));
    }

	public function escapeString($value) {
		if ($value === null)
			return 'NULL';

		return '\'' . $this->mysqli->escape_string((string)$value) . '\'';
	}

	/* Gets */
	public function getAffectedRows() {
		return $this->mysqli->affected_rows;
	}

	public function getError() {
		return $this->mysqli->error;
	}

	public function getErrorNumber() {
		return $this->mysqli->errno;
	}

	public function getLastInsertedId() {
		return $this->mysqli->insert_id;
	}

	public function getLastQuery() {
		return $this->lastQuery;
    }
    
    public function isConnected() {
        return $this->mysqli !== null;
    }

	public function requireNoTransaction() {
		if (!$this->transaction_IsAutocommit())
			throw new \Exception('Transaction detected. Required no transaction.');
	}

	public function requireTransaction() {
		if ($this->transaction_IsAutocommit())
			throw new \Exception('No transaction detected. Required transaction.');
	}

	/* Transaction */
	public function transaction_IsAutocommit() {
		return $this->transaction_Autocommit;
	}

	public function transaction_Commit() {
		return $this->mysqli->commit();
	}

    /**
     * @phpstan-impure
     * @param bool $commit 
     * @throws Exception 
     */
	public function transaction_Finish(bool $commit): void {
        if ($this->transaction_Autocommit)
            throw new Exception("No active transaction.");

		$result = true;

		if ($commit)
			$result = $this->transaction_Commit();
		else
			$result = $this->transaction_Rollback();

		$this->mysqli->autocommit(true);
		$this->transaction_Autocommit = true;

        if (!$result)
		    throw new Exception("Cannot commit.");
	}

	public function transaction_Rollback() {
		return $this->mysqli->rollback();
	}

	public function transaction_Start() {
		if (!$this->useTransactions)
			throw new Exception('Transactions not supported.');

        if (!$this->transaction_Autocommit)
            throw new Exception("Transaction already in progress.");

		$this->mysqli->autocommit(false);
		$this->transaction_Autocommit = false;
	}

	/* Unescapes */
	public function unescapeBool($bool) {
		if ($bool === null)
			return null;

		return $bool == 0 ? false : true;
	}

	public function unescapeFloat($value) {
		if ($value === null)
			return null;

		return (float)$value;
	}

	public function unescapeTime_Date($date) {
		if ($date === null)
			return null;

		return (int)strtotime($date . ' UTC');
	}

	// public function unescapeTimeDateMillis($date)
	// {
	// 	if ($date == null)
	// 		return null;
	//
	// 	return strtotime($date . ' UTC') * 1000;
	// }

	public function unescapeTime_DateTime($date_time) {
		if ($date_time === null)
            return null;

        try {
            /* Fail safe ? */
            if ($date_time === '0000-00-00 00:00:00')
                $date_time = '1970-01-01 00:00:00';

		    return strtotime($date_time . ' UTC');
        } catch (\Exception $e) {
            return strtotime('1970-01-01 00:00:00 UTC');
        }
	}

	public function unescapeInt($value) {
		if ($value === null)
			return null;

		return (int)$value;
    }
    
    public function unescapeLong($value) {
		if ($value === null)
			return null;

		return (int)$value;
	}

	public function unescapeString($value) {
		if ($value === null)
			return null;

		return $value . '';
	}

	/* Query */
	public function query_Select($query, $noAssoc = false) {
		$this->requirePreInitialize();

		$this->lastQuery = $query;

        $timeFrom = time();

        try {
            if ($result = $this->mysqli->query($query)) {
                $assoc = [];

                $assoc = $result->fetch_all($noAssoc ? MYSQLI_NUM : MYSQLI_ASSOC);

                // if ($noAssoc) {
                //     while ($row = $result->fetch_row())
                //         $assoc[] = $row;
                // } else {
                //     while ($row = $result->fetch_assoc())
                //         $assoc[] = $row;
                // }

                $result->close();

                if (self::$MinLogTimeSpan !== null) {
                    $timeSpan = time() - $timeFrom;
                    if ($timeSpan >= self::$MinLogTimeSpan) {
                        $minLogTimeSpan = self::$MinLogTimeSpan;
                        self::$MinLogTimeSpan = null;
                        HLog::Add($this, null, 'Database Query Time Span', 
                                [ 'timeSpan' => $timeSpan, 'query' => $query ]);
                        self::$MinLogTimeSpan = $minLogTimeSpan;
                    }
                }

                return $assoc;
            }
        } catch (\Exception $e) {
            throw new \Exception('Database error: ' . $query . ' # ' .
				    $e);             
        }

		throw new \Exception('Database error: ' . $query . ' # ' .
				$this->mysqli->error);
	}

	public function query_Execute(string $query): void {
		$this->requirePreInitialize();

		$this->lastQuery = $query;

        $timeFrom = time();

        try {
            if ($result = $this->mysqli->query($query)) {
                if (self::$MinLogTimeSpan !== null) {
                    $timeSpan = time() - $timeFrom;
                    if ($timeSpan >= self::$MinLogTimeSpan) {
                        $minLogTimeSpan = self::$MinLogTimeSpan;
                        self::$MinLogTimeSpan = null;
                        HLog::Add($this, null, 'Database Query Time Span', 
                                [ 'timeSpan' => $timeSpan, 'query' => $query ]);
                        self::$MinLogTimeSpan = $minLogTimeSpan;
                    }
                }

                if ($result === true)
                    return;

                throw new \Exception('Database error: ' . $query . 
                        " -> Cannot execute query: " . $this->getError());    
            }
        } catch (\Exception $e) {
            throw new \Exception('Database error: ' . $query . ' -> ' .
                    $e->getMessage());    
        }

		throw new \Exception('Database error: ' . $query . ' -> ' .
				$this->mysqli->error);

		// return false;
	}

	public function quote($name) {
		$this->requirePreInitialize();

		$name_array = explode('.', $name);

		$q_name_array = [];
		foreach ($name_array as $name_part) {
			if ($name_part === '*')
				$q_name_array[] = $name_part;
			else {
                $q_name_array[] = '`' .
						$this->mysqli->real_escape_string($name_part) . '`';
            }
		}

		return implode('.', $q_name_array);
	}

	/* Initialization */
	protected function _preInitialize(\E\Site $site): void {
		$this->connect();
	}

	protected function _deinitialize(): void {
		$this->disconnect();
	}

	public function connect() {
		if ($this->mysqli !== null)
			throw new \Exception('`disconnect` from database before calling `connect`.');

		$config = new CConfig('Database');

		$host = 	$config->getRequired("{$this->prefix}_Host");
		$user = 	$config->getRequired("{$this->prefix}_User");
		$password = $config->getRequired("{$this->prefix}_Password");
		$name = 	$config->getRequired("{$this->prefix}_Name");

		$port = $config->get("{$this->prefix}_Port", 3306);
		$charset_encoding = $config->get("{$this->prefix}_CharsetEncoding", 'utf8mb4');
		$this->useTransactions = $config->get("{$this->prefix}_UseTransactions", true);

		$this->mysqli = new \mysqli($host, $user, $password, $name, $port);

		if ($this->mysqli->connect_errno)
			throw new \Exception('Cannot connect to MySQL database.');

		$this->mysqli->set_charset($charset_encoding);
		$this->mysqli->query('SET NAMES ' . str_replace('-', '', $charset_encoding));
	}

	public function disconnect() {
        if ($this->mysqli === null)
            return;

        if (!$this->transaction_IsAutocommit())
		    $this->transaction_Finish(false);
		$this->mysqli->close();
		$this->mysqli = null;
	}
}
