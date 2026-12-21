<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
/**
 * The module's hooks. It makes no table: a player's contracts are kept in the module's user preferences, and it is
 * safe to run again (the upgrade command runs it when the module's version rises).
 */
function contracts_install_private(){
	// The new day draws the day's contracts; the village offers the board.
	module_addhook("newday");
	module_addhook("village");
	// The events that count: a forest fight won (with the search it came from), a forest event found, gold deposited in
	// the bank, a PvP fight won and a bounty collected at Dag Durnick's table (docs/MODULE-AUTHOR-GUIDE.md).
	module_addhook("forestwin");
	module_addhook("forestevent");
	module_addhook("bankdeposit");
	module_addhook("pvpwin");
	module_addhook("bountyclaimed");
	// What the board is and what it pays, for the F.A.Q. (maintenance task 121, issue #176); since task 126 (issue #192) on a
	// page of its own.
	module_addhook("faq-entries");
	return true;
}
