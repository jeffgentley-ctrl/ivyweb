<?php
/**
 * Core comparison logic. No WordPress dependencies.
 * Read-only: only SELECT / information_schema queries are run. The SQL script
 * it generates is downloaded and run by a person, never executed here.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'IVYDBC_TESTING' ) ) {
	exit;
}

class IvyDBC_Comparer {

	const MAX_ROWS   = 1000; // max rows per category in the row-detail view
	const BATCH      = 500;  // keys per IN (...) lookup
	const INSERT_ROWS = 200; // rows per multi-row INSERT in the script
	const MAX_VALUE  = 1000; // truncate long cell values for display

	private $cfg    = array();
	private $conn   = array();
	private $schema = array();

	public function __construct( array $a, array $b ) {
		$this->cfg = array( 'a' => $a, 'b' => $b );
	}

	public function __destruct() {
		foreach ( $this->conn as $c ) {
			$c->close();
		}
	}

	/* ------------------------------------------------------------------ */
	/* Connection helpers                                                  */
	/* ------------------------------------------------------------------ */

	private function db( $side ) {
		if ( isset( $this->conn[ $side ] ) ) {
			return $this->conn[ $side ];
		}
		$c     = $this->cfg[ $side ];
		$label = 'Database ' . strtoupper( $side );
		if ( '' === $c['host'] || '' === $c['user'] || '' === $c['database'] ) {
			throw new Exception( "$label: host, user and database are required." );
		}
		mysqli_report( MYSQLI_REPORT_OFF );
		$m = mysqli_init();
		$m->options( MYSQLI_OPT_CONNECT_TIMEOUT, 10 );
		if ( ! @$m->real_connect( $c['host'], $c['user'], $c['password'], $c['database'], $c['port'] ? $c['port'] : 3306 ) ) {
			throw new Exception( "$label: could not connect - " . mysqli_connect_error() );
		}
		$m->set_charset( 'utf8mb4' );
		$this->conn[ $side ] = $m;
		return $m;
	}

	private function q( $side, $sql ) {
		$m = $this->db( $side );
		$r = $m->query( $sql );
		if ( false === $r ) {
			throw new Exception( 'Database ' . strtoupper( $side ) . ': ' . $m->error );
		}
		return true === $r ? array() : $r->fetch_all( MYSQLI_NUM );
	}

	/** Stream rows (unbuffered) to a callback - keeps memory low on big tables. */
	private function stream( $side, $sql, $fn ) {
		$m = $this->db( $side );
		$r = $m->query( $sql, MYSQLI_USE_RESULT );
		if ( false === $r ) {
			throw new Exception( 'Database ' . strtoupper( $side ) . ': ' . $m->error );
		}
		while ( $row = $r->fetch_row() ) {
			$fn( $row );
		}
		$r->free();
	}

	private function esc( $side, $v ) {
		return "'" . $this->db( $side )->real_escape_string( (string) $v ) . "'";
	}

	private static function qi( $name ) {
		return '`' . str_replace( '`', '``', $name ) . '`';
	}

	private static function qi_list( $cols ) {
		return implode( ', ', array_map( array( __CLASS__, 'qi' ), $cols ) );
	}

	/* ------------------------------------------------------------------ */
	/* Schema                                                              */
	/* ------------------------------------------------------------------ */

	private function schema( $side, $table = null ) {
		$cache_key = $side . '|' . ( null === $table ? '*' : $table );
		if ( isset( $this->schema[ $cache_key ] ) ) {
			return $this->schema[ $cache_key ];
		}
		$w = 'TABLE_SCHEMA=' . $this->esc( $side, $this->cfg[ $side ]['database'] );
		if ( null !== $table ) {
			$w .= ' AND TABLE_NAME=' . $this->esc( $side, $table );
		}
		$s = array( 'tables' => array(), 'cols' => array(), 'pks' => array(), 'auto' => array(), 'binary' => array() );
		foreach ( $this->q( $side, "SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE $w" ) as $r ) {
			$s['tables'][ $r[0] ] = $r[1];
		}
		foreach ( $this->q( $side, "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM information_schema.COLUMNS WHERE $w ORDER BY TABLE_NAME, ORDINAL_POSITION" ) as $r ) {
			$s['cols'][ $r[0] ][ $r[1] ] = array( $r[2], $r[3], $r[4] );
			if ( false !== stripos( (string) $r[5], 'auto_increment' ) ) {
				$s['auto'][ $r[0] ] = $r[1];
			}
			if ( preg_match( '/blob|binary|^bit/i', $r[2] ) ) {
				$s['binary'][ $r[0] ][ $r[1] ] = true;
			}
		}
		foreach ( $this->q( $side, "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE $w AND CONSTRAINT_NAME='PRIMARY' ORDER BY TABLE_NAME, ORDINAL_POSITION" ) as $r ) {
			$s['pks'][ $r[0] ][] = $r[1];
		}
		$this->schema[ $cache_key ] = $s;
		return $s;
	}

	private static function fmt_col( $c ) {
		$s = $c[0] . ( 'YES' === $c[1] ? ' NULL' : ' NOT NULL' );
		if ( null !== $c[2] ) {
			$s .= ' DEFAULT ' . $c[2];
		}
		return $s;
	}

	private static function common_cols( $sa, $sb, $t ) {
		$ca = isset( $sa['cols'][ $t ] ) ? $sa['cols'][ $t ] : array();
		$cb = isset( $sb['cols'][ $t ] ) ? $sb['cols'][ $t ] : array();
		return array_values( array_filter( array_keys( $ca ), function ( $c ) use ( $cb ) {
			return isset( $cb[ $c ] );
		} ) );
	}

	/** Step 1: schema differences + list of shared base tables. */
	public function schema_step() {
		$sa = $this->schema( 'a' );
		$sb = $this->schema( 'b' );
		$ta = $sa['tables'];
		$tb = $sb['tables'];
		$all = array_unique( array_merge( array_keys( $ta ), array_keys( $tb ) ) );
		usort( $all, 'strcasecmp' );

		$diffs  = array();
		$shared = array();
		foreach ( $all as $t ) {
			if ( ! isset( $tb[ $t ] ) ) {
				$diffs[] = array( 'Table only in A', $t, '', $ta[ $t ], '' );
				continue;
			}
			if ( ! isset( $ta[ $t ] ) ) {
				$diffs[] = array( 'Table only in B', $t, '', '', $tb[ $t ] );
				continue;
			}
			if ( 'BASE TABLE' === $ta[ $t ] && 'BASE TABLE' === $tb[ $t ] ) {
				$shared[] = $t;
			}
			$ca    = isset( $sa['cols'][ $t ] ) ? $sa['cols'][ $t ] : array();
			$cb    = isset( $sb['cols'][ $t ] ) ? $sb['cols'][ $t ] : array();
			$names = array_keys( $ca );
			foreach ( array_keys( $cb ) as $c ) {
				if ( ! isset( $ca[ $c ] ) ) {
					$names[] = $c;
				}
			}
			foreach ( $names as $c ) {
				if ( ! isset( $ca[ $c ] ) ) {
					$diffs[] = array( 'Column only in B', $t, $c, '', self::fmt_col( $cb[ $c ] ) );
				} elseif ( ! isset( $cb[ $c ] ) ) {
					$diffs[] = array( 'Column only in A', $t, $c, self::fmt_col( $ca[ $c ] ), '' );
				} elseif ( $ca[ $c ] !== $cb[ $c ] ) {
					$diffs[] = array( 'Column differs', $t, $c, self::fmt_col( $ca[ $c ] ), self::fmt_col( $cb[ $c ] ) );
				}
			}
			$pa = isset( $sa['pks'][ $t ] ) ? $sa['pks'][ $t ] : array();
			$pb = isset( $sb['pks'][ $t ] ) ? $sb['pks'][ $t ] : array();
			if ( $pa !== $pb ) {
				$diffs[] = array( 'Primary key differs', $t, '', $pa ? implode( ', ', $pa ) : '(none)', $pb ? implode( ', ', $pb ) : '(none)' );
			}
		}
		return array( 'schema' => $diffs, 'tables' => $shared );
	}

	/* ------------------------------------------------------------------ */
	/* Data                                                                */
	/* ------------------------------------------------------------------ */

	private static function row_expr( $cols ) {
		$parts = array();
		foreach ( $cols as $c ) {
			$parts[] = 'COALESCE(CAST(' . self::qi( $c ) . ' AS CHAR), CHAR(0))';
		}
		return 'CONCAT_WS(CHAR(31), ' . implode( ', ', $parts ) . ')';
	}

	private function fingerprint( $side, $t, $cols ) {
		$e   = self::row_expr( $cols );
		$sql = "SELECT COUNT(*), COALESCE(SUM(CRC32($e)), 0), "
			. "COALESCE(BIT_XOR(CAST(CONV(LEFT(MD5($e), 16), 16, 10) AS UNSIGNED)), 0) "
			. 'FROM ' . self::qi( $t );
		$r = $this->q( $side, $sql );
		return $r[0];
	}

	/** Table meta shared by the analysis, detail and SQL steps. */
	private function table_meta( $t ) {
		$sa   = $this->schema( 'a', $t );
		$sb   = $this->schema( 'b', $t );
		if ( ! isset( $sa['tables'][ $t ] ) || ! isset( $sb['tables'][ $t ] ) ) {
			throw new Exception( "Table $t is not in both databases." );
		}
		$cols = self::common_cols( $sa, $sb, $t );
		if ( ! $cols ) {
			throw new Exception( 'No columns in common.' );
		}
		$pk  = isset( $sa['pks'][ $t ] ) ? $sa['pks'][ $t ] : array();
		$pkb = isset( $sb['pks'][ $t ] ) ? $sb['pks'][ $t ] : array();
		if ( $pk !== $pkb || ! $pk || array_diff( $pk, $cols ) ) {
			$pk = array();
		}
		$auto_a = isset( $sa['auto'][ $t ] ) ? $sa['auto'][ $t ] : null;
		$auto_b = isset( $sb['auto'][ $t ] ) ? $sb['auto'][ $t ] : null;
		return array(
			'sa'          => $sa,
			'sb'          => $sb,
			'cols'        => $cols,
			'pk'          => $pk,
			// New IDs only possible for a single auto-increment primary key.
			'auto'        => array(
				'a' => ( 1 === count( $pk ) && $auto_a === $pk[0] ),
				'b' => ( 1 === count( $pk ) && $auto_b === $pk[0] ),
			),
			'cols_differ' => count( $cols ) !== count( $sa['cols'][ $t ] ) || count( $cols ) !== count( $sb['cols'][ $t ] ),
		);
	}

	/**
	 * Line up the rows of one table.
	 *
	 * With a primary key, rows are matched by key and ordered by key:
	 *  - matched : same key, identical row
	 *  - only_a / only_b : key on one side only
	 *  - changed rows (same key, different content) are split at the last
	 *    matching key: changed rows BEFORE it are "edited" (rows after them
	 *    still match, so it's the same record changed); changed rows AFTER it
	 *    are "clash" (both sides added new rows after they split and reused IDs).
	 *  - separate: keys overlap but no row matches, or no keys overlap at all
	 *    while both sides have rows -> these are not copies of one database.
	 */
	private function analyze( $t ) {
		$m    = $this->table_meta( $t );
		$cols = $m['cols'];
		$pk   = $m['pk'];
		$e    = self::row_expr( $cols );
		$res  = array( 'meta' => $m, 'pk' => $pk );

		if ( $pk ) {
			$pk_sql = self::qi_list( $pk );
			$ha     = array();
			$i      = 0;
			// Compact storage (16-byte hash + 4-byte position per row) so big tables fit in memory.
			$this->stream( 'a', "SELECT $pk_sql, UNHEX(MD5($e)) FROM " . self::qi( $t ) . " ORDER BY $pk_sql", function ( $r ) use ( &$ha, &$i ) {
				$h = array_pop( $r );
				$ha[ self::key( $r ) ] = $h . pack( 'N', $i++ );
			} );
			$n_a       = $i;
			$matched   = 0;
			$max_pos   = -1;
			$changed   = array(); // key => position in A
			$only_b    = array();
			$n_b       = 0;
			$last_key  = null;
			$this->stream( 'b', "SELECT $pk_sql, UNHEX(MD5($e)) FROM " . self::qi( $t ), function ( $r ) use ( &$ha, &$matched, &$max_pos, &$last_key, &$changed, &$only_b, &$n_b ) {
				$n_b++;
				$h = array_pop( $r );
				$k = self::key( $r );
				if ( ! isset( $ha[ $k ] ) ) {
					$only_b[] = $k;
					return;
				}
				$pos = unpack( 'N', substr( $ha[ $k ], 16, 4 ) )[1];
				if ( substr( $ha[ $k ], 0, 16 ) === $h ) {
					$matched++;
					if ( $pos > $max_pos ) {
						$max_pos  = $pos;
						$last_key = $k;
					}
				} else {
					$changed[ $k ] = $pos;
				}
				unset( $ha[ $k ] );
			} );
			$edited = array();
			$clash  = array();
			foreach ( $changed as $k => $pos ) {
				if ( $pos <= $max_pos ) {
					$edited[] = $k;
				} else {
					$clash[] = $k;
				}
			}
			$shared = $matched + count( $changed );

			// Changed rows whose other-side version already exists in a table
			// under a different ID were copied earlier with a new ID: don't copy again.
			$copied = array( 'a' => array(), 'b' => array() );
			if ( $changed ) {
				$np = array_values( array_diff( $cols, $pk ) );
				if ( $np ) {
					$ne    = self::row_expr( $np );
					$keys  = array_keys( $changed );
					$h     = array( 'a' => array(), 'b' => array() );
					$all   = array( 'a' => array(), 'b' => array() );
					foreach ( array( 'a', 'b' ) as $side ) {
						foreach ( $this->hash_by_pk( $side, $t, $pk, $ne, $keys ) as $k => $hh ) {
							$h[ $side ][ $k ] = $hh;
						}
						$this->stream( $side, "SELECT UNHEX(MD5($ne)) FROM " . self::qi( $t ), function ( $r ) use ( &$all, $side ) {
							$all[ $side ][ $r[0] ] = true;
						} );
					}
					foreach ( $keys as $k ) {
						if ( isset( $h['b'][ $k ] ) && isset( $all['a'][ $h['b'][ $k ] ] ) ) {
							$copied['a'][ $k ] = true; // B's version is already in A
						}
						if ( isset( $h['a'][ $k ] ) && isset( $all['b'][ $h['a'][ $k ] ] ) ) {
							$copied['b'][ $k ] = true;
						}
					}
				}
			}
			$res += array(
				'last_match' => null === $last_key ? null : implode( ', ', self::vals( $last_key ) ),
				'copied'  => $copied,
				'rows_a'  => $n_a,
				'rows_b'  => $n_b,
				'matched' => $matched,
				'shared'  => $shared,
				'only_a'  => array_keys( $ha ),
				'only_b'  => $only_b,
				'edited'  => $edited,
				'clash'   => $clash,
				'separate' => ( $shared > 0 && 0 === $matched ) || ( 0 === $shared && $n_a > 0 && $n_b > 0 ),
			);
		} else {
			// No usable primary key: compare whole rows as a multiset.
			$count = array();
			$n_a   = 0;
			$n_b   = 0;
			$sql   = "SELECT MD5($e) FROM " . self::qi( $t );
			$this->stream( 'a', $sql, function ( $r ) use ( &$count, &$n_a ) {
				$n_a++;
				$count[ $r[0] ] = ( isset( $count[ $r[0] ] ) ? $count[ $r[0] ] : 0 ) + 1;
			} );
			$this->stream( 'b', $sql, function ( $r ) use ( &$count, &$n_b ) {
				$n_b++;
				$count[ $r[0] ] = ( isset( $count[ $r[0] ] ) ? $count[ $r[0] ] : 0 ) - 1;
			} );
			$extra_a = array();
			$extra_b = array();
			foreach ( $count as $h => $n ) {
				if ( $n > 0 ) {
					$extra_a[ $h ] = $n;
				} elseif ( $n < 0 ) {
					$extra_b[ $h ] = -$n;
				}
			}
			$x_a     = array_sum( $extra_a );
			$x_b     = array_sum( $extra_b );
			$matched = $n_a - $x_a;
			$res += array(
				'rows_a'   => $n_a,
				'rows_b'   => $n_b,
				'matched'  => $matched,
				'shared'   => $matched,
				'only_a'   => $extra_a, // hash => copies
				'only_b'   => $extra_b,
				'edited'   => array(),
				'clash'    => array(),
				'copied'   => array( 'a' => array(), 'b' => array() ),
				'last_match' => null,
				'separate' => 0 === $matched && $n_a > 0 && $n_b > 0,
			);
		}
		return $res;
	}

	/** Array key for a primary-key value list (single key: the value itself). */
	private static function key( $vals ) {
		return 1 === count( $vals ) ? (string) $vals[0] : implode( "\0", $vals );
	}

	private static function vals( $key ) {
		return explode( "\0", (string) $key );
	}

	/** Binary MD5 of an expression for the given primary keys. Returns key => hash. */
	private function hash_by_pk( $side, $t, $pk, $expr, $keys ) {
		$out = array();
		$lhs = count( $pk ) > 1 ? '(' . self::qi_list( $pk ) . ')' : self::qi( $pk[0] );
		foreach ( array_chunk( $keys, self::BATCH ) as $batch ) {
			$tuples = array();
			foreach ( $batch as $k ) {
				$vals = array();
				foreach ( self::vals( $k ) as $v ) {
					$vals[] = $this->esc( $side, $v );
				}
				$tuples[] = count( $vals ) > 1 ? '(' . implode( ', ', $vals ) . ')' : $vals[0];
			}
			foreach ( $this->q( $side, 'SELECT ' . self::qi_list( $pk ) . ", UNHEX(MD5($expr)) FROM " . self::qi( $t ) . " WHERE $lhs IN (" . implode( ', ', $tuples ) . ')' ) as $r ) {
				$hh = array_pop( $r );
				$out[ self::key( $r ) ] = $hh;
			}
		}
		return $out;
	}

	/** Clash / edited keys still to deal with when copying INTO $tgt. */
	private static function pending( $an, $kind, $tgt ) {
		return array_values( array_filter( $an[ $kind ], function ( $k ) use ( $an, $tgt ) {
			return ! isset( $an['copied'][ $tgt ][ $k ] );
		} ) );
	}

	/** Step 2: is the data in one shared table the same? If not, how? */
	public function table_step( $t ) {
		$m  = $this->table_meta( $t );
		$fa = $this->fingerprint( 'a', $t, $m['cols'] );
		$fb = $this->fingerprint( 'b', $t, $m['cols'] );
		if ( $fa === $fb ) {
			return array( 'table' => $t, 'rows_a' => (int) $fa[0], 'rows_b' => (int) $fb[0], 'status' => 'Same' );
		}
		$an = $this->analyze( $t );
		return array(
			'table'       => $t,
			'rows_a'      => $an['rows_a'],
			'rows_b'      => $an['rows_b'],
			'status'      => 'Different',
			'matched'     => $an['matched'],
			'shared'      => $an['shared'],
			'only_a'      => $an['pk'] ? count( $an['only_a'] ) : array_sum( $an['only_a'] ),
			'only_b'      => $an['pk'] ? count( $an['only_b'] ) : array_sum( $an['only_b'] ),
			// per direction: rows needing attention when copying INTO a / INTO b
			'edited_a'    => count( self::pending( $an, 'edited', 'a' ) ),
			'edited_b'    => count( self::pending( $an, 'edited', 'b' ) ),
			'clash_a'     => count( self::pending( $an, 'clash', 'a' ) ),
			'clash_b'     => count( self::pending( $an, 'clash', 'b' ) ),
			'copied_a'    => count( $an['copied']['a'] ),
			'copied_b'    => count( $an['copied']['b'] ),
			'separate'    => $an['separate'],
			'last_match'  => $an['last_match'],
			'pk_name'     => implode( ', ', $an['pk'] ),
			'has_pk'      => (bool) $an['pk'],
			'new_ids_a'   => $an['meta']['auto']['a'], // can give new IDs when inserting INTO a
			'new_ids_b'   => $an['meta']['auto']['b'],
			'cols_differ' => $an['meta']['cols_differ'],
		);
	}

	private static function clean( $v ) {
		if ( null === $v ) {
			return null;
		}
		if ( ! mb_check_encoding( $v, 'UTF-8' ) ) {
			$v = '0x' . bin2hex( substr( $v, 0, 64 ) ) . ( strlen( $v ) > 64 ? '...' : '' );
		}
		if ( mb_strlen( $v ) > self::MAX_VALUE ) {
			$v = mb_substr( $v, 0, self::MAX_VALUE ) . '...';
		}
		return $v;
	}

	/** Fetch full rows by primary key values. Returns key => row, in key order. */
	private function fetch_by_pk( $side, $t, $cols, $pk, $keys ) {
		$out    = array();
		$pk_idx = array();
		foreach ( $pk as $c ) {
			$pk_idx[] = array_search( $c, $cols, true );
		}
		$lhs = count( $pk ) > 1 ? '(' . self::qi_list( $pk ) . ')' : self::qi( $pk[0] );
		foreach ( array_chunk( $keys, self::BATCH ) as $batch ) {
			$tuples = array();
			foreach ( $batch as $k ) {
				$vals = array();
				foreach ( self::vals( $k ) as $v ) {
					$vals[] = $this->esc( $side, $v );
				}
				$tuples[] = count( $vals ) > 1 ? '(' . implode( ', ', $vals ) . ')' : $vals[0];
			}
			$sql = 'SELECT ' . self::qi_list( $cols ) . ' FROM ' . self::qi( $t )
				. " WHERE $lhs IN (" . implode( ', ', $tuples ) . ') ORDER BY ' . self::qi_list( $pk );
			foreach ( $this->q( $side, $sql ) as $r ) {
				$kv = array();
				foreach ( $pk_idx as $i ) {
					$kv[] = $r[ $i ];
				}
				$out[ self::key( $kv ) ] = $r;
			}
		}
		return $out;
	}

	/** Fetch rows by whole-row hash (tables without a primary key). */
	private function fetch_by_hash( $side, $t, $cols, $extra, $limit = null ) {
		$e    = self::row_expr( $cols );
		$left = $extra;
		$rows = array();
		foreach ( array_chunk( array_keys( $left ), self::BATCH ) as $batch ) {
			$in = implode( ', ', array_map( function ( $h ) use ( $side ) {
				return $this->esc( $side, $h );
			}, $batch ) );
			foreach ( $this->q( $side, "SELECT MD5($e), " . self::qi_list( $cols ) . ' FROM ' . self::qi( $t ) . " WHERE MD5($e) IN ($in)" ) as $r ) {
				$h = array_shift( $r );
				if ( ! empty( $left[ $h ] ) ) {
					$left[ $h ]--;
					$rows[] = $r;
					if ( null !== $limit && count( $rows ) >= $limit ) {
						return $rows;
					}
				}
			}
		}
		return $rows;
	}

	/** Step 3: the actual rows that differ in one table (for viewing). */
	public function rows_step( $t ) {
		$an   = $this->analyze( $t );
		$cols = $an['meta']['cols'];
		$pk   = $an['pk'];
		$rows = array();

		if ( $pk ) {
			$only_a = array_slice( $an['only_a'], 0, self::MAX_ROWS );
			$only_b = array_slice( $an['only_b'], 0, self::MAX_ROWS );
			$clash  = array_slice( $an['clash'], 0, self::MAX_ROWS );
			$edited = array_slice( $an['edited'], 0, self::MAX_ROWS );
			$ra     = $this->fetch_by_pk( 'a', $t, $cols, $pk, array_merge( $only_a, $clash, $edited ) );
			$rb     = $this->fetch_by_pk( 'b', $t, $cols, $pk, array_merge( $only_b, $clash, $edited ) );
			foreach ( $only_a as $k ) {
				if ( isset( $ra[ $k ] ) ) {
					$rows[] = array( 'Only in A', '', $ra[ $k ] );
				}
			}
			foreach ( $only_b as $k ) {
				if ( isset( $rb[ $k ] ) ) {
					$rows[] = array( 'Only in B', '', $rb[ $k ] );
				}
			}
			foreach ( array( 'ID clash' => $clash, 'Edited' => $edited ) as $label => $keys ) {
				foreach ( $keys as $k ) {
					if ( isset( $ra[ $k ], $rb[ $k ] ) ) {
						$diff = array();
						foreach ( $cols as $i => $c ) {
							if ( $ra[ $k ][ $i ] !== $rb[ $k ][ $i ] ) {
								$diff[] = $c;
							}
						}
						$rows[] = array( "$label (A)", implode( ', ', $diff ), $ra[ $k ] );
						$rows[] = array( "$label (B)", implode( ', ', $diff ), $rb[ $k ] );
					}
				}
			}
			$note = 'Matched on primary key: ' . implode( ', ', $pk );
		} else {
			foreach ( $this->fetch_by_hash( 'a', $t, $cols, $an['only_a'], self::MAX_ROWS ) as $r ) {
				$rows[] = array( 'Only in A', '', $r );
			}
			foreach ( $this->fetch_by_hash( 'b', $t, $cols, $an['only_b'], self::MAX_ROWS ) as $r ) {
				$rows[] = array( 'Only in B', '', $r );
			}
			$note = 'No primary key - rows compared as whole rows.';
		}

		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'status'  => $r[0],
				'changed' => $r[1],
				'values'  => array_map( array( __CLASS__, 'clean' ), $r[2] ),
			);
		}
		return array(
			'table'  => $t,
			'cols'   => $cols,
			'rows'   => $out,
			'max'    => self::MAX_ROWS,
			'note'   => $note,
		);
	}

	/* ------------------------------------------------------------------ */
	/* SQL script                                                          */
	/* ------------------------------------------------------------------ */

	private function literal( $side, $v, $binary ) {
		if ( null === $v ) {
			return 'NULL';
		}
		if ( $binary ) {
			return '' === $v ? "''" : '0x' . bin2hex( $v );
		}
		return $this->esc( $side, $v );
	}

	private function insert_sql( $src, $t, $cols, $rows, $binary ) {
		$vals = array();
		foreach ( $rows as $r ) {
			$lits = array();
			foreach ( $cols as $i => $c ) {
				$lits[] = $this->literal( $src, $r[ $i ], ! empty( $binary[ $c ] ) );
			}
			$vals[] = '(' . implode( ', ', $lits ) . ')';
		}
		return 'INSERT INTO ' . self::qi( $t ) . ' (' . self::qi_list( $cols ) . ") VALUES\n  " . implode( ",\n  ", $vals ) . ";\n";
	}

	/**
	 * Write a SQL script that copies missing rows from one database into the
	 * other. $dir = 'b2a' (copy from B into A) or 'a2b'. $out receives text.
	 * Returns a summary array.
	 */
	public function write_sql( array $tables, $dir, $out ) {
		$src  = 'a2b' === $dir ? 'a' : 'b';
		$tgt  = 'a2b' === $dir ? 'b' : 'a';
		$S    = strtoupper( $src );
		$T    = strtoupper( $tgt );
		$tcfg = $this->cfg[ $tgt ];
		$scfg = $this->cfg[ $src ];

		$out( "-- Ivy DB Compare: copy missing rows\n" );
		$out( '-- Generated: ' . gmdate( 'Y-m-d H:i:s' ) . " UTC\n" );
		$out( "-- FROM ($S): {$scfg['host']} / {$scfg['database']}\n" );
		$out( "-- INTO ($T): {$tcfg['host']} / {$tcfg['database']}\n" );
		$out( "--\n-- Review before running. Run this against the INTO database only.\n" );
		$out( "-- Rows marked NEW ID got a new auto-increment ID; anything in other\n" );
		$out( "-- tables that pointed to their old ID will need to be updated.\n\n" );
		$out( 'USE ' . self::qi( $tcfg['database'] ) . ";\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n" );

		$summary = array( 'tables' => 0, 'rows' => 0, 'new_ids' => 0 );
		foreach ( $tables as $t ) {
			try {
				$an     = $this->analyze( $t );
				$cols   = $an['meta']['cols'];
				$pk     = $an['pk'];
				$binary = isset( $an['meta']['s' . $src]['binary'][ $t ] ) ? $an['meta']['s' . $src]['binary'][ $t ] : array();
				$out( '-- ' . str_repeat( '-', 66 ) . "\n-- Table: $t\n" );

				if ( $an['separate'] ) {
					$out( "-- SKIPPED: no rows match between the two databases (separate data).\n\n" );
					continue;
				}
				if ( $an['meta']['cols_differ'] ) {
					$out( "-- NOTE: the two tables have different columns. Only the columns both have are copied.\n" );
				}
				$written = 0;

				if ( $pk ) {
					$missing = $an[ 'only_' . $src ];
					$out( '-- Missing in ' . $T . ' (same IDs): ' . count( $missing ) . "\n" );
					foreach ( array_chunk( $missing, self::INSERT_ROWS ) as $chunk ) {
						$rows = $this->fetch_by_pk( $src, $t, $cols, $pk, $chunk );
						if ( $rows ) {
							$out( $this->insert_sql( $src, $t, $cols, array_values( $rows ), $binary ) );
							$written += count( $rows );
						}
					}

					$clash  = self::pending( $an, 'clash', $tgt );
					$edited = self::pending( $an, 'edited', $tgt );
					if ( $an['copied'][ $tgt ] ) {
						$out( '-- Already copied earlier with new IDs (skipped): ' . count( $an['copied'][ $tgt ] ) . "\n" );
					}
					if ( $clash ) {
						if ( $an['meta']['auto'][ $tgt ] ) {
							$out( '-- ID clashes - inserted with NEW IDs: ' . count( $clash ) . "\n" );
							$pkcol    = $pk[0];
							$pk_i     = array_search( $pkcol, $cols, true );
							$ins_cols = array_values( array_diff( $cols, array( $pkcol ) ) );
							foreach ( array_chunk( $clash, self::BATCH ) as $chunk ) {
								foreach ( $this->fetch_by_pk( $src, $t, $cols, $pk, $chunk ) as $r ) {
									$old = $r[ $pk_i ];
									unset( $r[ $pk_i ] );
									$out( "-- NEW ID: was $pkcol = $old in $S\n" );
									$out( $this->insert_sql( $src, $t, $ins_cols, array( array_values( $r ) ), $binary ) );
									$written++;
									$summary['new_ids']++;
								}
							}
						} else {
							$out( '-- NOT COPIED: ' . count( $clash ) . " ID clash(es). This table's key is not a single auto-increment ID, so new IDs can't be assigned. Fix by hand.\n" );
						}
					}
					if ( $edited ) {
						$out( '-- NOT COPIED: ' . count( $edited ) . " edited row(s) - same ID in both, different content, with matching rows after them.\n" );
					}
				} else {
					$extra = $an[ 'only_' . $src ];
					$out( '-- No primary key. Rows missing in ' . $T . ': ' . array_sum( $extra ) . "\n" );
					foreach ( array_chunk( $this->fetch_by_hash( $src, $t, $cols, $extra ), self::INSERT_ROWS ) as $chunk ) {
						$out( $this->insert_sql( $src, $t, $cols, $chunk, $binary ) );
						$written += count( $chunk );
					}
				}
				$out( "\n" );
				if ( $written ) {
					$summary['tables']++;
					$summary['rows'] += $written;
				}
			} catch ( Throwable $e ) {
				$out( "-- ERROR on table $t: " . str_replace( "\n", ' ', $e->getMessage() ) . "\n\n" );
			}
		}
		$out( "SET FOREIGN_KEY_CHECKS = 1;\n" );
		$out( "-- Done: {$summary['rows']} row(s) in {$summary['tables']} table(s), {$summary['new_ids']} with new IDs.\n" );
		return $summary;
	}
}
