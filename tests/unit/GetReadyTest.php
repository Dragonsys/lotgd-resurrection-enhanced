<?php
declare(strict_types=1);
namespace Resurrection\Tests;
use PHPUnit\Framework\TestCase;

/**
 * Maintenance task 95 (issue #33): the get-ready page's choices and arithmetic. The database side (the real heal and
 * deposit, the token, the shops' reach) is tests/tooling/test_web_application.py::test_get_ready_http.
 */
final class GetReadyTest extends TestCase
{
    protected function setUp(): void
    {
        require_once 'lib/getready.php';
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = [];
    }

    public function testTheHealerIsPaidBeforeTheBankIsGivenWhatIsLeft(): void
    {
        // 138 gold in hand, a 138 gold heal: the deposit is what the potion left, nothing.
        self::assertSame(['refused'=>'', 'healed'=>50, 'paid'=>138, 'deposited'=>0, 'hand'=>0, 'bank'=>40],
            resurrection_getready_outcome(138, 40, 50, 100, 138, true, true, 0));
        // 1000 gold: the potion first, then all the rest.
        self::assertSame(['refused'=>'', 'healed'=>50, 'paid'=>138, 'deposited'=>862, 'hand'=>0, 'bank'=>902],
            resurrection_getready_outcome(1000, 40, 50, 100, 138, true, true, 0));
        // Depositing without the heal gives the bank the whole hand.
        self::assertSame(['refused'=>'', 'healed'=>0, 'paid'=>0, 'deposited'=>1000, 'hand'=>0, 'bank'=>1040],
            resurrection_getready_outcome(1000, 40, 50, 100, 138, false, true, 0));
    }

    public function testTheGoldToKeepStaysInHand(): void
    {
        self::assertSame(['refused'=>'', 'healed'=>50, 'paid'=>138, 'deposited'=>662, 'hand'=>200, 'bank'=>702],
            resurrection_getready_outcome(1000, 40, 50, 100, 138, true, true, 200));
        // Keeping more than is left deposits nothing; a negative keep is as none.
        self::assertSame(['refused'=>'', 'healed'=>0, 'paid'=>0, 'deposited'=>0, 'hand'=>500, 'bank'=>40],
            resurrection_getready_outcome(500, 40, 100, 100, 138, false, true, 900));
        self::assertSame(500, resurrection_getready_outcome(500, 40, 100, 100, 138, false, true, -5)['deposited']);
    }

    public function testADepositPaysADebtDown(): void
    {
        self::assertSame(['refused'=>'', 'healed'=>0, 'paid'=>0, 'deposited'=>300, 'hand'=>0, 'bank'=>-200],
            resurrection_getready_outcome(300, -500, 100, 100, 0, false, true, 0));
    }

    public function testAChoiceThatCannotBeCarriedOutChangesNothing(): void
    {
        // Short of the price: the whole run is refused, the deposit too (nothing is half done).
        self::assertSame(['refused'=>'short', 'healed'=>0, 'paid'=>0, 'deposited'=>0, 'hand'=>137, 'bank'=>40],
            resurrection_getready_outcome(137, 40, 50, 100, 138, true, true, 0));
        self::assertSame('full', resurrection_getready_outcome(500, 40, 100, 100, 138, true, true, 0)['refused']);
        // Nothing chosen: nothing moves.
        self::assertSame(['refused'=>'', 'healed'=>0, 'paid'=>0, 'deposited'=>0, 'hand'=>500, 'bank'=>40],
            resurrection_getready_outcome(500, 40, 50, 100, 138, false, false, 0));
        // A level 1 healer costs nothing.
        self::assertSame(50, resurrection_getready_outcome(0, 0, 50, 100, 0, true, true, 0)['healed']);
    }

    public function testTheRequestCarriesOnlyTheChoicesAndAnAmount(): void
    {
        self::assertSame(['heal'=>false, 'deposit'=>false, 'keep'=>0], resurrection_getready_request());
        $_POST = ['csrf_token'=>'x', 'action_token'=>'y', 'heal'=>'1', 'deposit'=>'1', 'keep'=>' 250 '];
        self::assertSame(['heal'=>true, 'deposit'=>true, 'keep'=>250], resurrection_getready_request());
        $_POST = ['deposit'=>'1', 'keep'=>''];
        self::assertSame(['heal'=>false, 'deposit'=>true, 'keep'=>0], resurrection_getready_request());
        foreach ([['extra'=>'1'], ['heal'=>'yes'], ['heal'=>['1']], ['deposit'=>'0'], ['keep'=>'-5'], ['keep'=>'12abc'], ['keep'=>['1']], ['pct'=>'100']] as $post) {
            $_POST = $post;
            try {
                resurrection_getready_request();
                self::fail('Accepted ' . json_encode($post));
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheNeededGoldIsThePriceLessTheTradeIn(): void
    {
        self::assertSame(600, resurrection_getready_needed(['value'=>1000], 400));
        self::assertSame(0, resurrection_getready_needed(['value'=>300], 400));
    }

    public function testThePageReusesTheHealersAndTheBanksCodeAndGuardsItsSpend(): void
    {
        $page = (string)file_get_contents(dirname(__DIR__, 2) . '/getready.php');
        $lib = (string)file_get_contents(dirname(__DIR__, 2) . '/lib/getready.php');
        // The one confirmation is a POST with a one-use intent, before anything moves.
        self::assertStringContainsString("resurrection_consume_action('getready', resurrection_getready_context(\$cost))", $page);
        self::assertLessThan(strpos($page, 'resurrection_player_mutation('), strpos($page, 'resurrection_consume_action('));
        // The price, the potion and the deposit are the healer's and the bank's own functions, not copies.
        self::assertStringContainsString('resurrection_healer_cost()', $page);
        self::assertStringContainsString('resurrection_healer_potion(100)', $lib);
        self::assertStringContainsString('resurrection_bank_deposit($amount)', $lib);
        self::assertStringNotContainsString('log(', $page . $lib);
        // The healer is paid before the bank is given the rest.
        self::assertLessThan(strpos($lib, 'resurrection_bank_deposit($amount)'), strpos($lib, 'resurrection_healer_potion(100)'));
        // The bank page deposits through the same function.
        self::assertStringContainsString('resurrection_bank_deposit($amount)', (string)file_get_contents(dirname(__DIR__, 2) . '/bank.php'));
    }
}
