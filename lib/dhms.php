<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
// addnews ready
// translator ready
// mail ready
function dhms($secs,$dec=false){
	if ($dec===false) $secs=round($secs,0);
	// PHP 5 truncated both sides of `%` to integers; PHP 8 refuses a float with a fraction there, so the truncation is
	// written out. The output is 1.1.2's.
	$whole=(int)$secs;
	return (int)($secs/86400).translate_inline("d","datetime").((int)($secs/3600)%24).translate_inline("h","datetime").((int)($secs/60)%60).translate_inline("m","datetime").($whole%60).($dec?substr($secs-(int)$secs,1):"").translate_inline("s","datetime");
	//use multiple translate_inlines as this function is not called too often...if you deactive stats...
}

/*
 * Readable times and sizes for the staff's Records pages (maintenance task 17, docs/MAINT17-20261203.md): Stats' page
 * generation time and size, and Referring sites' ages. dhms() above stays 1.1.2's for anything else that calls it.
 */

/**
 * A length of time in words: under a second in milliseconds ("65 ms"), under a minute in seconds ("4.2 seconds"), then
 * the two largest units ("6 minutes 39 seconds", "3 days 4 hours").
 */
function resurrection_readable_duration(float $seconds): string {
	if ($seconds < 0) $seconds = 0.0;
	$unit = static fn (int $n, string $one): string => number_format($n) . ' ' . $one . ($n === 1 ? '' : 's');
	if ($seconds < 1) return number_format($seconds * 1000, $seconds < 0.01 ? 2 : 0) . ' ms';
	if ($seconds < 60) {
		$text = rtrim(rtrim(number_format($seconds, 1, '.', ''), '0'), '.');
		return $text . ' second' . ($text === '1' ? '' : 's');
	}
	$whole = (int)round($seconds);
	$parts = [];
	foreach ([['day', 86400], ['hour', 3600], ['minute', 60], ['second', 1]] as [$name, $length]) {
		if ($whole >= $length) {
			$parts[] = $unit(intdiv($whole, $length), $name);
			$whole %= $length;
		} elseif ($parts !== []) {
			$parts[] = '';
		}
		if (count($parts) === 2) break;
	}
	return implode(' ', array_filter($parts, static fn (string $p): bool => $p !== ''));
}

/**
 * How long ago something happened, in the same words as a duration, with "ago" ("2 days 7 hours ago"); under a second
 * "just now". Referring sites (since maintenance task 17) and the Game log (since maintenance task 18; 1.1.2 printed
 * reltime()'s "1d6h") both read ages this way. A time in the future (a clock set back) reads as just now.
 */
function resurrection_readable_age(float $seconds): string {
	if ($seconds < 1) return 'just now';
	return resurrection_readable_duration(floor($seconds)) . ' ago';
}

/** A size in bytes in words: "512 bytes", "6.4 KB", "6.1 MB", "1.2 GB" (1 KB = 1,024 bytes). */
function resurrection_readable_size(float $bytes): string {
	if ($bytes < 1024) return number_format($bytes) . ' byte' . ((int)$bytes === 1 ? '' : 's');
	foreach (['KB', 'MB', 'GB', 'TB'] as $i => $unit) {
		$value = $bytes / (1024 ** ($i + 1));
		if ($value < 1024 || $unit === 'TB') return number_format($value, $value < 10 ? 2 : 1) . ' ' . $unit;
	}
	return number_format($bytes) . ' bytes';
}
