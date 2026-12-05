<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/../src/Compatibility/array_cursor.php';
require_once __DIR__ . '/sanitize.php';
// translator ready
// addnews ready
// mail ready
//
//functions to pay attention to in this script:
// synctable() ensures that a table in the database matches the
// descriptor it's passed.
// table_create_descriptor() creates a descriptor from an existing table
// in the database.
// table_create_from_descriptor() writes SQL to create the table described
// by the descriptor.
//
// There's no support for foreign keys that INNODB offers.  Sorry.

function synctable($tablename,$descriptor,$nodrop=false){
	//table names should be db_prefix'd before they get in to
	//this function.
	if (!db_table_exists($tablename)){
		//the table doesn't exist, so we create it and are done.
		reset($descriptor);
		$sql = table_create_from_descriptor($tablename,$descriptor);
		// The SQL's backticks quote its names (db_identifier()); since debug() turns codes into markup (maintenance task
		// 22d), prevent_colors() keeps each one a backtick, as 1.1.2's debug line showed it.
		debug(prevent_colors($sql));
		if(!db_query($sql)) {
			output("`\$Error:`^ %s`n", db_error());
			rawoutput("<pre>".htmlentities($sql, ENT_COMPAT, getsetting("charset", "ISO-8859-1"))."</pre>");
		} else {
			output("`^Table `#%s`^ created.`n", $tablename);
		}
	}else{
		//the table exists, so we need to compare it against the descriptor.
		$existing = table_create_descriptor($tablename);
		reset($descriptor);
		$changes = array();
		while (list($key,$val)=resurrection_array_next($descriptor)){
			if ($key == "RequireMyISAM") continue;
			$val['type'] = descriptor_sanitize_type($val['type']);
			if (!isset($val['name'])) {
				if (($val['type']=="key" ||
							$val['type']=="unique key" ||
							$val['type']=="primary key")){
					if (substr($key,0,4)=="key-"){
						$val['name']=substr($key,4);
					}else{
						debug("<b>Warning</b>: the descriptor for <b>$tablename</b> includes a {$val['type']} which isn't named correctly.  It should be named key-$key. In your code, it should look something like this (the important change is bolded):<br> \"<b>key-$key</b>\"=>array(\"type\"=>\"{$val['type']}\",\"columns\"=>\"{$val['columns']}\")<br> The consequence of this is that your keys will be destroyed and recreated each time the table is synchronized until this is addressed.");
						$val['name']=$key;
					}
				}else{
					$val['name']=$key;
				}
			}else{
				if ($val['type']=="key" ||
						$val['type']=="unique key" ||
						$val['type']=="primary key"){
					$key = "key-".$val['name'];
				}else{
					$key = $val['name'];
				}
			}
			$newsql = descriptor_createsql($val);
			if (!isset($existing[$key])){
				//this is a new column.
				array_push($changes,"ADD $newsql");
			}else{
				//this is an existing column, let's make sure the
				//descriptors match.
				$oldsql = descriptor_createsql($existing[$key]);
				// What the server reports against the descriptor, read as the server writes it (maintenance task 22e):
				// 1.1.2 compared the two lines of SQL, and every column the descriptor made NOT NULL, an integer's display
				// width MySQL 8.4 does not report and a default the server writes its own way differed on every call.
				if (!descriptor_matches($existing[$key], $val)){
					//this descriptor line has changed.  Change the
					//table to suit.
					debug("Old: " . prevent_colors($oldsql) . "<br>New:" . prevent_colors($newsql));
					// Each name in backticks (maintenance task 22e), as table_create_from_descriptor() writes them: a column
					// named with a reserved word (`rank` on MySQL 8.4) was created and then could not be changed.
					if ($existing[$key]['type']=="key" ||
							$existing[$key]['type']=="unique key"){
						array_push($changes,
								"DROP KEY " . db_identifier($existing[$key]['name']));
						array_push($changes,"ADD $newsql");
					}elseif ($existing[$key]['type']=="primary key"){
						array_push($changes,"DROP PRIMARY KEY");
						array_push($changes,"ADD $newsql");
					}else{
						array_push($changes,
								"CHANGE " . db_identifier($existing[$key]['name']) . " $newsql");
					}
				}//end if
			}//end if
			unset($existing[$key]);
		}//end while
		//drop no longer needed columns
		if (!$nodrop){
			reset($existing);
			while (list($key,$val)=resurrection_array_next($existing)){
				//This column no longer exists.
				if ($val['type']=="key" || $val['type']=="unique key"){
					$sql = "DROP KEY " . db_identifier($val['name']);
				}elseif ($val['type']=="primary key"){
					$sql = "DROP PRIMARY KEY";
				}else{
					$sql = "DROP " . db_identifier($val['name']);
				}
				array_push($changes,$sql);
			}//end while
		}
		if (count($changes)>0) {
			//we have changes to do!  Woohoo!
			$sql = "ALTER TABLE " . db_identifier($tablename) . " \n".join(",\n",$changes);
			debug(nl2br(prevent_colors($sql)));
			db_query($sql);
			return count($changes);
		}
	}//end if
}//end function

function table_create_from_descriptor($tablename,$descriptor){
	$sql = "CREATE TABLE " . db_identifier($tablename) . " (\n";
	$type = "INNODB";
	reset($descriptor);
	$i=0;
	while (list($key,$val)=resurrection_array_next($descriptor)){
		if ($key === "RequireMyISAM" && $val == 1) {
			// Let's hope that we don't run into badly formatted strings
			// but you know what, if we do, tough
			if (db_get_server_version() < "4.0.14") {
				$type = "MyISAM";
			}
			continue;
		} elseif ($key === "RequireMyISAM") {
			continue;
		}
		if (!isset($val['name'])) {
			if (($val['type']=="key" ||
						$val['type']=="unique key" ||
						$val['type']=="primary key")){
				if (substr($key,0,4)=="key-"){
					$val['name']=substr($key,4);
				}else{
					debug("<b>Warning</b>: the descriptor for <b>$tablename</b> includes a {$val['type']} which isn't named correctly.  It should be named key-$key.  In your code, it should look something like this (the important change is bolded):<br> \"<b>key-$key</b>\"=>array(\"type\"=>\"{$val['type']}\",\"columns\"=>\"{$val['columns']}\")<br> The consequence of this is that your keys will be destroyed and recreated each time the table is synchronized until this is addressed.");
					$val['name']=$key;
				}
			}else{
				$val['name']=$key;
			}
		}else{
			if ($val['type']=="key" ||
					$val['type']=="unique key" ||
					$val['type']=="primary key"){
				$key = "key-".$val['name'];
			}else{
				$key = $val['name'];
			}
		}
		if ($i>0) $sql.=",\n";
		$sql .= descriptor_createsql($val);
		$i++;
	}
	$sql .= ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
	return $sql;
}

function table_create_descriptor($tablename){
	//this function assumes that $tablename is already passed
	//through db_prefix.
	$descriptor = array();

	//fetch column desc's
	$sql = "DESCRIBE $tablename";
	$result = db_query($sql);
	while ($row = db_fetch_assoc($result)){
		$item = array();
		$item['name']=$row['Field'];
		$item['type']=$row['Type'];
		// DESCRIBE's Null is "YES" or "NO" (maintenance task 22e): 1.1.2 read any value as nullable, so every column
		// declared NOT NULL differed from its descriptor on every call.
		if ($row['Null'] === 'YES') $item['null'] = true;
		// A default is the value the server reports, an empty one included; NULL is none (maintenance task 22e: 1.1.2
		// dropped an empty default, and PHP 8 deprecates its trim(null), maintenance task 22d).
		$default = descriptor_reported_default($row);
		if ($default !== null) $item['default'] = $default;
		if (trim((string)$row['Extra'])!=="") $item['extra']=$row['Extra'];
		$descriptor[$item['name']] = $item;
	}

	$sql = "SHOW KEYS FROM $tablename";
	$result = db_query($sql);
	while ($row = db_fetch_assoc($result)){
		if ($row['Seq_in_index']>1){
			//this is a secondary+ column on some previous key;
			//add this to that column's keys.
			$str = $row['Column_name'];
			if ($row['Sub_part'])
				$str .= "(" . $row['Sub_part'] . ")";
			$descriptor['key-'.$row['Key_name']]['columns'] .=
				",".$str;
		}else{
			$item = array();
			$item['name'] = $row['Key_name'];
			if ($row['Key_name']=="PRIMARY")
				$item['type'] = "primary key";
			else
				$item['type'] = "key";
			if ($row['Non_unique']==0)
				$item['unique'] = true;
			$str = $row['Column_name'];
			if ($row['Sub_part'])
				$str .= "(" . $row['Sub_part'] . ")";
			$item['columns'] = $str;
			$descriptor['key-'.$item['name']] = $item;
		}//end if
	}//end while

	return $descriptor;
}

function descriptor_createsql($input){
    if (isset($input['columns'])) {
        $columns = is_array($input['columns']) ? $input['columns'] : explode(',', $input['columns']);
        $quoted = [];
        foreach ($columns as $column) {
            if (!preg_match('/\\A([A-Za-z0-9_]+)(\\([1-9][0-9]*\\))?\\z/', trim($column), $parts)) {
                throw new InvalidArgumentException('Invalid index column.');
            }
            $quoted[] = db_identifier($parts[1]) . ($parts[2] ?? '');
        }
        $input['columns'] = implode(',', $quoted);
    }

	$input['type'] = descriptor_sanitize_type($input['type']);
	if ($input['type']=="key" || $input['type']=='unique key'){
		//this is a standard index
		if (is_array($input['columns']))
			$input['columns'] = join(",",$input['columns']);
		if (!isset($input['name'])) {
			//if the user didn't define a name we should give it one
			if (strpos($input['columns'],",")!==false){
				//if there are multiple columns, the name is just the
				//first column
				$input['name'] =
					substr($input['columns'],strpos($input['columns'],","));
			}else{
				//if there is only one column, the key name is the same
				//as the column name.
				$input['name'] = $input['columns'];
			}
		}
		if (substr($input['type'],0,7)=="unique ") $input['unique'] = true;
		$return = (isset($input['unique']) && $input['unique']?"UNIQUE ":"")
			."KEY " . db_identifier($input['name']) . " "
			."({$input['columns']})";
	}elseif ($input['type']=="primary key"){
		//this is a primary key
		if (is_array($input['columns']))
			$input['columns'] = join(",",$input['columns']);
		$return = "PRIMARY KEY ({$input['columns']})";
	}else{
		//this is a standard column
		if (!array_key_exists('extra', $input)) $input['extra']="";
		$return = db_identifier($input['name'])." "
			.$input['type']
			.(isset($input['null']) && $input['null']?"":" NOT NULL")
			.(array_key_exists('default', $input)
                ? " DEFAULT " . (preg_match('/text|blob/', $input['type']) ? "(" : "")
                    . "'" . str_replace("'", "''", (string)$input['default']) . "'"
                    . (preg_match('/text|blob/', $input['type']) ? ")" : "") : "")
			." ".$input['extra'];
	}
	return $return;
}

/**
 * A column's default as DESCRIBE reports it, read back to its value (maintenance task 22e), or null for none. A text or
 * blob column's default is the one descriptor_createsql() writes as an expression, ('...'): MySQL 8.4 reports it as
 * the expression, a charset and the quoted string, each quote and backslash escaped, with DEFAULT_GENERATED in Extra
 * (_utf8mb4\'it\\\'s\'); MariaDB reports it quoted ('it\'s'). Any other default is reported as its value.
 *
 * @param array<string, mixed> $row A row of DESCRIBE.
 */
function descriptor_reported_default(array $row): ?string {
	if ($row['Default'] === null) return null;
	$default = (string)$row['Default'];
	if (stripos((string)$row['Extra'], 'DEFAULT_GENERATED') !== false) {
		$default = (string)preg_replace('/\\\\(.)/s', '$1', $default);
		if (preg_match("/\\A(?:_[A-Za-z0-9]+)?'(.*)'\\z/s", $default, $quoted)) return descriptor_unquote($quoted[1]);
		return $default;
	}
	if (preg_match('/text|blob/', strtolower((string)$row['Type'])) && preg_match("/\\A'(.*)'\\z/s", $default, $quoted)) {
		return descriptor_unquote($quoted[1]);
	}
	return $default;
}

/** The value of a string literal's text, its escapes read as the server reads them: \' and '' a quote, \\ a backslash. */
function descriptor_unquote(string $quoted): string {
	$escapes = ['0' => "\0", 'b' => "\x08", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1a"];
	$quoted = str_replace("''", "'", $quoted);
	return (string)preg_replace_callback('/\\\\(.)/s', static fn (array $escape): string => $escapes[$escape[1]] ?? $escape[1], $quoted);
}

/**
 * Whether the column or key the server reports ($reported, from table_create_descriptor()) is the one the descriptor
 * describes ($wanted), each read as the server writes it (maintenance task 22e). A key is compared by its SQL, as
 * before. A column is the same when its type, its nullability, its default and its extra are:
 *
 * - The type without the case of its words, spaces or a display width either side leaves out: MySQL 8.4 reports no
 *   display width for an integer (int(11) is int) but tinyint(1)'s, MariaDB reports one for every integer, int for
 *   int(11). `integer` is int and `bool` or `boolean` is tinyint(1), as the server writes them. An enum's or a set's
 *   values with their case (maintenance task 22f): the game writes them as the descriptor does, so a table it made in
 *   lower case before then, as 1.1.2 did, is changed once to the descriptor's values, and the server reads each stored
 *   value as the member it matches, without case ('mage' becomes 'Mage').
 * - A NOT NULL column is one the descriptor does not mark null.
 * - A default is there on both sides or on neither, the same value: a number's as a number (a decimal(10,2)'s 0 is
 *   reported 0.00), an enum's or a set's without case (the server stores the value it matches), any other exactly.
 * - The extra without case or MySQL 8.4's DEFAULT_GENERATED, current_timestamp() as current_timestamp.
 *
 * @param array<string, mixed> $reported
 * @param array<string, mixed> $wanted
 */
function descriptor_matches(array $reported, array $wanted): bool {
	$keys = ['key', 'unique key', 'primary key'];
	$type = descriptor_sanitize_type((string)$wanted['type']);
	if (in_array($type, $keys, true) || in_array(descriptor_sanitize_type((string)$reported['type']), $keys, true)) {
		return descriptor_createsql($reported) === descriptor_createsql($wanted);
	}
	$reportedType = descriptor_type_words((string)$reported['type']);
	$wantedType = descriptor_type_words($type);
	$integer = '/\A(tinyint|smallint|mediumint|int|bigint)(?:\(([0-9]+)\))?(.*)\z/s';
	if (preg_match($integer, $reportedType, $r) && preg_match($integer, $wantedType, $w)) {
		if ($r[1] !== $w[1] || $r[3] !== $w[3] || ($r[2] !== '' && $w[2] !== '' && (int)$r[2] !== (int)$w[2])) return false;
	} elseif ($reportedType !== $wantedType) {
		// Each word in lower case already, and an enum's or a set's values compared with their case (maintenance task
		// 22f): the server keeps them as written, and so does the game since then.
		return false;
	}
	if (!empty($reported['null']) !== !empty($wanted['null'])) return false;
	if (array_key_exists('default', $reported) !== array_key_exists('default', $wanted)) return false;
	if (array_key_exists('default', $wanted)) {
		$was = (string)$reported['default'];
		$will = (string)$wanted['default'];
		if (preg_match('/\A(tinyint|smallint|mediumint|int|bigint|decimal|numeric|float|double|real)\b/', $wantedType)
				&& is_numeric($was) && is_numeric($will)) {
			if (descriptor_number($was) !== descriptor_number($will)) return false;
		} elseif (preg_match('/\A(enum|set)\(/', $wantedType)) {
			if (mb_strtolower($was) !== mb_strtolower($will)) return false;
		} elseif ($was !== $will) {
			return false;
		}
	}
	return descriptor_extra_words((string)($reported['extra'] ?? '')) === descriptor_extra_words((string)($wanted['extra'] ?? ''));
}

/** A type with its words in lower case and its quoted values, an enum's or a set's, as written (maintenance task 22f). */
function descriptor_lower_outside_quotes(string $type): string {
	$parts = preg_split("/('(?:[^'\\\\]|\\\\.|'')*')/s", $type, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$type];
	$lowered = '';
	foreach ($parts as $index => $part) {
		$lowered .= $index % 2 === 1 ? $part : strtolower($part);
	}
	return $lowered;
}

/**
 * A column type as the server writes it: outside quotes in lower case, with single spaces, none inside the brackets or
 * beside a comma, one after a closing bracket that a word follows.
 */
function descriptor_type_words(string $type): string {
	$parts = preg_split("/('(?:[^'\\\\]|\\\\.|'')*')/s", $type, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$type];
	$words = '';
	foreach ($parts as $index => $part) {
		if ($index % 2 === 1) {
			$words .= $part;
			continue;
		}
		$part = strtolower((string)preg_replace('/\s+/', ' ', $part));
		$part = (string)preg_replace(['/\s*([(,])\s*/', '/\s*\)/', '/\)(?=[a-z])/'], ['$1', ')', ') '], $part);
		$words .= $part;
	}
	$words = trim($words);
	$words = (string)preg_replace('/\A(?:bool|boolean)\b/', 'tinyint(1)', $words);
	return (string)preg_replace('/\Ainteger\b/', 'int', $words);
}

/** A column's extra as compared: lower case, single spaces, without DEFAULT_GENERATED. */
function descriptor_extra_words(string $extra): string {
	$extra = strtolower(trim((string)preg_replace('/\s+/', ' ', $extra)));
	$extra = trim((string)preg_replace('/\bdefault_generated\b/', '', $extra));
	return (string)preg_replace(['/current_timestamp\(\)/', '/\s+/'], ['current_timestamp', ' '], $extra);
}

/** A number written one way: no sign for zero, no leading zeros, no trailing zeros after the point. */
function descriptor_number(string $number): string {
	$number = trim($number);
	$negative = str_starts_with($number, '-');
	$number = ltrim($number, '+-');
	if (stripos($number, 'e') !== false) return (string)(float)(($negative ? '-' : '') . $number);
	[$whole, $fraction] = array_pad(explode('.', $number, 2), 2, '');
	$whole = ltrim($whole, '0');
	$fraction = rtrim($fraction, '0');
	$number = ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);
	return ($negative && $number !== '0' ? '-' : '') . $number;
}

function descriptor_sanitize_type($type){
	// Lower case outside quotes only (maintenance task 22f): 1.1.2 lowered the whole type, so an enum's or a set's
	// values were written in lower case, enum('Warrior','Mage') made as enum('warrior','mage'), and a stored "Mage"
	// read back as "mage".
	$type = descriptor_lower_outside_quotes((string)$type);
	$changes = array(
		"primary index"=>"primary key",
		"primary"=>"primary key",
		"index"=>"key",
		"unique index"=>"unique key",
	);
	if (isset($changes[$type]))
		return $changes[$type];
	else
		return $type;
}
?>
