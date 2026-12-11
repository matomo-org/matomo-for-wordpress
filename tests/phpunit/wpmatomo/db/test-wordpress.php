<?php
/**
 * @package matomo
 */

use Piwik\Common;
use Piwik\Db\Adapter\WordPress;

class DbWordPressTest extends MatomoAnalytics_SharedFixture_TestCase {

	/**
	 * @var WordPress
	 */
	private $db;

	public function setUp(): void {
		global $wpdb;

		$this->overwrite_wpdb = false;

		parent::setUp();

		$wpdb->show_errors( false );

		$this->db = new WordPress(
			array(
				'enable_ssl'     => false,
				'options'        => array(),
				'driver_options' => array(),
				'dbname'         => 'foo',
				'username'       => ' ',
				'password'       => ' ',
			)
		);
		$this->insert_many_values();
	}

	public function test_listTables() {
		// we needed to overwrite this method as Zend uses by default getConnection() which we don't support.
		$tables = $this->db->listTables();
		$this->assertTrue( is_array( $tables ) );
	}

	public function test_describeTable() {
		$tables = $this->db->listTables();
		// we needed to overwrite this method as Zend uses by default getConnection() which we don't support.
		$tables = $this->db->describeTable( $tables[0] );
		$this->assertTrue( is_array( $tables ) );
		$this->assertNotEmpty( $tables );
	}

	public function test_query_triggers_error_when_wrong_sql() {
		$this->expectException( '\Zend_Db_Statement_Exception' );
		$this->expectExceptionMessage( "foobarbaz' doesn't exist" );
		$this->db->query( 'select * from foobarbaz' );
	}

	public function test_query_handles_null_values() {
		$table = Common::prefixTable( 'log_action' );
		$this->db->query(
			'INSERT INTO ' . $table . ' (name, hash, type, url_prefix) VALUES (?,CRC32(?),?,?)',
			array( 'myname', 'myname', 2, null )
		);

		$all = $this->db->fetchAll( 'select * from ' . $table );

		$this->assertSame(
			array(
				array(
					'idaction'   => '1',
					'name'       => 'myname',
					'hash'       => '2383257219',
					'type'       => '2',
					'url_prefix' => null,
				),
			),
			$all
		);
	}

	public function test_query_detects_error_code() {
		try {
			$this->db->query(
				'SELECT * from foobarbaz;'
			);
			$this->fail( 'Expected exception not thrown' );
		} catch ( Zend_Db_Exception $e ) {
			$this->assertStringContainsString( '[1146]', $e->getMessage() );
			$this->assertTrue( $this->db->isErrNo( $e, 1146 ) );
			$this->assertFalse( $this->db->isErrNo( $e, 1145 ) );
			$this->assertFalse( $this->db->isErrNo( $e, 1147 ) );
		}

		// make sure when there are two errors on same connection the correct error code is used...
		try {
			$table = Common::prefixTable( 'user' );
			$this->db->query(
				'SELECT bar from ' . $table
			);
			$this->fail( 'Expected exception not thrown 2' );
		} catch ( Zend_Db_Exception $e ) {
			$this->assertStringContainsString( '[1054]', $e->getMessage() );
			$this->assertTrue( $this->db->isErrNo( $e, 1054 ) );
		}
	}

	public function test_query_can_execute_select_queries() {
		$table = Common::prefixTable( 'user' );
		// scoped to a single row: installing also creates Matomo's own anonymous user
		$result = $this->db->query( ' select * from ' . $table . ' where login = ?', [ 'admin' ] );
		$first  = $result->fetch();
		$this->assertEquals( 'admin', $first['login'] );

		// calling it again will no longer find a result
		$this->assertEquals( array(), $result->fetch() );
	}

	public function test_query_can_execute_select_queries_with_comments() {
		$table  = Common::prefixTable( 'user' );
		$result = $this->db->query( ' /* trigger = CronArchive */ select * from ' . $table . ' where login = ?', [ 'admin' ] );

		$first = $result->fetch();
		$this->assertEquals( 'admin', $first['login'] );

		// calling it again will no longer find a result
		$this->assertEquals( array(), $result->fetch() );
	}

	public function test_query_finds_multiple_results() {
		$table  = Common::prefixTable( 'access' );
		$result = $this->db->query( 'select access from ' . $table );

		$first = $result->fetch();
		$this->assertEquals( 'view', $first['access'] );

		$first = $result->fetch();
		$this->assertEquals( 'write', $first['access'] );

		$first = $result->fetch();
		$this->assertEquals( 'admin', $first['access'] );
	}

	public function test_query_can_insert() {
		$result = $this->insert_access( 'foobar', 'view' );
		$this->assertEquals( 1, $result->fetch() );
		$this->assertEquals( 4, $this->db->lastInsertId() );
	}

	public function test_fetch_all() {
		$table  = Common::prefixTable( 'access' );
		$result = $this->db->fetchAll( 'select * from ' . $table );
		$this->assertCount( 3, $result );
	}

	public function test_fetch_all_triggers_error_when_wrong_sql() {
		$this->expectException( '\Zend_Db_Statement_Exception' );
		$this->expectExceptionMessage( "foobarbaz' doesn't exist" );
		$this->db->fetchAll( 'select * from foobarbaz' );
	}

	public function test_fetch_all_works_with_bind_params() {
		$table  = Common::prefixTable( 'access' );
		$result = $this->db->fetchAll(
			'select * from ' . $table . ' where access = ? and idsite = ?',
			array(
				'view',
				1,
			)
		);
		$this->assertCount( 1, $result );
	}

	public function test_fetch_one_triggers_error_when_wrong_sql() {
		$this->expectException( '\Zend_Db_Statement_Exception' );
		$this->expectExceptionMessage( "foobarbaz' doesn't exist" );
		$this->db->fetchOne( 'select foo from foobarbaz' );
	}

	public function test_fetch_one() {
		$table  = Common::prefixTable( 'access' );
		$result = $this->db->fetchOne( 'select access from ' . $table . ' limit 1' );
		$this->assertEquals( 'view', $result );
	}

	public function test_fetch_row_triggers_error_when_wrong_sql() {
		$this->expectException( '\Zend_Db_Statement_Exception' );
		$this->expectExceptionMessage( "foobarbaz' doesn't exist" );
		$this->db->fetchRow( 'select * from foobarbaz limit 1' );
	}

	public function test_fetch_row() {
		$table  = Common::prefixTable( 'access' );
		$result = $this->db->fetchRow( 'select * from ' . $table . ' limit 1' );
		$this->assertEquals(
			array(
				'idaccess' => '1',
				'login'    => 'foo',
				'idsite'   => '1',
				'access'   => 'view',
			),
			$result
		);
	}

	public function test_exec_triggers_error_when_wrong_sql() {
		$this->expectException( '\Zend_Db_Statement_Exception' );
		$this->expectExceptionMessage( "foobarbaz' doesn't exist" );
		$this->db->exec( 'select * from foobarbaz' );
	}

	public function test_exec() {
		$table = Common::prefixTable( 'access' );

		$result = $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' );
		$this->assertEquals( 0, $result );

		$result = $this->db->exec( 'update ' . $table . ' set idsite = 2' );
		$this->assertEquals( 3, $result );

		$result = $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' );
		$this->assertEquals( 3, $result );
	}

	public function test_rollBack_discards_changes_made_in_the_transaction() {
		$table = Common::prefixTable( 'access' );

		$this->db->beginTransaction();
		$this->db->exec( 'update ' . $table . ' set idsite = 2' );
		$this->assertEquals( 3, $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' ) );
		$this->db->rollBack();

		$this->assertEquals( 0, $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' ) );
	}

	public function test_rollBack_discards_changes_made_before_a_nested_beginTransaction() {
		$table = Common::prefixTable( 'access' );

		$this->db->beginTransaction();
		$this->db->exec( 'update ' . $table . ' set idsite = 2' );
		$this->db->beginTransaction();
		$this->db->rollBack();

		$this->assertEquals( 0, $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' ) );
	}

	public function test_rollBack_discards_changes_after_a_nested_commit() {
		$table = Common::prefixTable( 'access' );

		$this->db->beginTransaction();
		$this->db->exec( 'update ' . $table . ' set idsite = 2' );
		$this->db->beginTransaction();
		$this->db->commit();
		$this->db->rollBack();

		$this->assertEquals( 0, $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' ) );
	}

	/**
	 * @dataProvider get_transaction_end_methods
	 */
	public function test_beginTransaction_starts_a_new_transaction_after_the_end_query_fails( $method, $end_query ) {
		$db = new class( $this->db->getConfig() ) extends WordPress {
			public $failing_query = null;
			public $sent_queries  = array();

			public function exec( $sql_query ) {
				$this->sent_queries[] = $sql_query;
				if ( $sql_query === $this->failing_query ) {
					throw new \Exception( 'query failed' );
				}
				return parent::exec( $sql_query );
			}
		};

		$db->beginTransaction();
		$db->failing_query = $end_query;
		$thrown            = null;
		try {
			$db->$method();
		} catch ( \Exception $e ) {
			$thrown = $e->getMessage();
		}
		$this->assertEquals( 'query failed', $thrown );

		$db->failing_query = null;
		$db->beginTransaction();
		$db->rollBack();

		$this->assertEquals( array( 'START TRANSACTION', $end_query, 'START TRANSACTION', 'ROLLBACK' ), $db->sent_queries );
	}

	public function get_transaction_end_methods() {
		return array(
			array( 'commit', 'COMMIT' ),
			array( 'rollBack', 'ROLLBACK' ),
		);
	}

	public function test_commit_keeps_changes_made_in_the_transaction() {
		$table = Common::prefixTable( 'access' );

		$this->db->beginTransaction();
		$this->db->exec( 'update ' . $table . ' set idsite = 2' );
		$this->db->commit();
		// sent directly, as rollBack() does nothing outside a transaction the adapter started
		$this->db->exec( 'ROLLBACK' );

		$this->assertEquals( 3, $this->db->fetchOne( 'select count(*) from ' . $table . ' where idsite = 2' ) );
	}

	public function test_update_sets_null_values_correctly() {
		$table = Common::prefixTable( 'logger_message' );

		$this->db->exec( "INSERT INTO $table (tag, timestamp, level, message) VALUES ('tag', CURRENT_TIMESTAMP, 'level', 'message')" );

		$row = $this->db->fetchRow( "SELECT * FROM $table" );
		$this->assertNotNull( $row['tag'] );
		$this->assertNotNull( $row['timestamp'] );
		$this->assertNotNull( $row['level'] );
		$this->assertNotNull( $row['message'] );

		$this->db->update(
			$table,
			[
				'tag'       => null,
				'timestamp' => null,
				'level'     => 'alevel',
				'message'   => null,
			],
			'idlogger_message = ' . (int) $row['idlogger_message']
		);

		$row = $this->db->fetchRow( "SELECT * FROM $table WHERE idlogger_message = " . (int) $row['idlogger_message'] );
		$this->assertNull( $row['tag'] );
		$this->assertNull( $row['timestamp'] );
		$this->assertEquals( 'alevel', $row['level'] );
		$this->assertNull( $row['message'] );
	}

	public function test_update_sets_null_values_correctly_when_all_params_are_null() {
		$table = Common::prefixTable( 'logger_message' );

		$this->db->exec( "INSERT INTO $table (tag, timestamp, level, message) VALUES ('tag', CURRENT_TIMESTAMP, 'level', 'message')" );

		$row = $this->db->fetchRow( "SELECT * FROM $table" );
		$this->assertNotNull( $row['tag'] );
		$this->assertNotNull( $row['timestamp'] );
		$this->assertNotNull( $row['level'] );
		$this->assertNotNull( $row['message'] );

		$this->db->update(
			$table,
			[
				'tag'       => null,
				'timestamp' => null,
				'level'     => null,
				'message'   => null,
			],
			'idlogger_message = ' . (int) $row['idlogger_message']
		);

		$row = $this->db->fetchRow( "SELECT * FROM $table WHERE idlogger_message = " . (int) $row['idlogger_message'] );
		$this->assertNull( $row['tag'] );
		$this->assertNull( $row['timestamp'] );
		$this->assertNull( $row['level'] );
		$this->assertNull( $row['message'] );
	}

	public function test_query_recognizes_mariadb_set_for_queries() {
		\Piwik\Config::getInstance()->database['schema'] = 'Mariadb';
		\Piwik\Db\Schema::unsetInstance();

		$params         = \Piwik\Access::doAsSuperUser(
			function () {
				return new \Piwik\ArchiveProcessor\Parameters(
					new \Piwik\Site( 1 ),
					\Piwik\Period\Factory::build( 'day', 'today' ),
					new \Piwik\Segment( '', [ 1 ] )
				);
			}
		);
		$log_aggregator = new \Piwik\DataAccess\LogAggregator( $params );

		$sql = $log_aggregator->getQueryByDimensionSql( [], false, [], false, false, false, 120, false );

		// make sure SQL we're testing has MariaDB specific SQL
		$this->assertStringContainsString( 'SET STATEMENT max_statement_time', $sql['sql'] );

		// test that the query works in MWP
		$statement = $log_aggregator->queryVisitsByDimension( [], false, [], false, false, false, 120, false );
		$row       = $statement->fetch();

		$this->assertIsArray( $row );
	}

	/**
	 * @dataProvider get_test_data_for_replace_placeholders
	 */
	public function test_replace_placeholders( $sql, $expected ) {
		$actual = $this->db->replace_placeholders( $sql );
		$this->assertEquals( $expected, $actual );
	}

	public function get_test_data_for_replace_placeholders() {
		return [
			[ '', '' ],

			[
				'SELECT ? FROM ? WHERE ? >= ?',
				'SELECT %s FROM %s WHERE %s >= %s',
			],
			[
				'SELECT mytable.col, SUBSTRING(mytable.col2, \'\') FROM mytable WHERE mytable.col3 = \'abc\'',
				'SELECT mytable.col, SUBSTRING(mytable.col2, \'\') FROM mytable WHERE mytable.col3 = \'abc\'',
			],
			[
				"SELECT mytable.col, SOME_FUN('?', ?) FROM mytable WHERE ?.? = 'de?f'''",
				"SELECT mytable.col, SOME_FUN('?', %s) FROM mytable WHERE %s.%s = 'de?f'''",
			],
			[
				"SELECT '?' FROM mytable WHERE val = ? AND '' = FUN('?', '''?', ?)",
				"SELECT '?' FROM mytable WHERE val = %s AND '' = FUN('?', '''?', %s)",
			],
			[
				'SELECT "?", "?.?", ? FROM mytable WHERE ? <> "?""" AND """?""" > ?',
				'SELECT "?", "?.?", %s FROM mytable WHERE %s <> "?""" AND """?""" > %s',
			],
			[
				'SELECT "?", "?.?", ? FROM mytable WHERE ? <> "?""" AND ? <> """?"""',
				'SELECT "?", "?.?", %s FROM mytable WHERE %s <> "?""" AND %s <> """?"""',
			],
		];
	}

	private function insert_many_values() {
		$this->insert_access( 'foo', 'view' );
		$this->insert_access( 'bar', 'write' );
		$this->insert_access( 'baz', 'admin' );
	}

	private function insert_access( $login, $permission ) {
		$table = Common::prefixTable( 'access' );

		return $this->db->query( sprintf( "insert into %s (login, idsite, access) values('%s', '1', '%s' )", $table, $login, $permission ) );
	}
}
