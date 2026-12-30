<?php
define('RESURRECTION_ENTRY', true);
require_once __DIR__ . '/src/autoload.php';
// Keep the historical renderer and account/module boundaries.
define('ALLOW_ANONYMOUS', true);
require_once 'lib/common.php';
require_once 'lib/accounts.php';
require_once 'lib/checkban.php';
require_once 'lib/web_security.php';
require_once 'lib/account_verify.php';
require_once 'lib/account_recovery.php';
require_once 'lib/abuse_limits.php';

use Resurrection\Http\Input;

/**
 * The sign-up limit per requester was reached (Phase 6 task 13c, section 5; in every mode since Maintenance task 4): no
 * account was made. $wait is the seconds until the address may make one more.
 */
final class ResurrectionSignupLimited extends RuntimeException {
    public function __construct(public readonly int $wait) { parent::__construct('The sign-up limit was reached.'); }
}

/**
 * A sign-up refused for a reason the player can fix (maintenance task 77, issue #108): the page says which. Until then
 * every refusal showed one line naming the name, the email and the passwords, whatever the cause.
 */
final class ResurrectionSignupRefused extends InvalidArgumentException {}

checkban();
page_header('Create A Character');
try {
    // 1.1.2's password recovery (op=forgot) is removed: an unknown op is refused (400). Resets stay an admin action in
    // the user editor. op=val, the old email validation link, still answers 410.
    $op = Input::choice($_GET, 'op', ['', 'create', 'val'], '');
    if ($op === 'val') {
        http_response_code(410);
        output('Account recovery and the historical email login-link mechanism are disabled until secure recovery is available.');
    } elseif (!getsetting('allowcreation', 1)) {
        output('Account creation is unavailable.');
    } else {
        // Phase 6 task 13c (S11 section 4.1, decision 4): while requirevalidemail is on (it reads as on only while account
        // mail is), the address is required and must pass the account mail address rules, the account is made pending,
        // and the verify mail goes out after the page.
        $verify = (int)getsetting('requirevalidemail', 0) === 1;
        // Maintenance task 77 (issue #108): the form asks for an email only when the game does (requireemail, or
        // requirevalidemail), and then it is required. When it does not, there is no field and the account has no
        // address, whatever a stale form sends.
        $askemail = (int)getsetting('requireemail', 0) === 1 || $verify;
        if ($op === 'create') {
            resurrection_require_post('sign-up');
            $name = Input::string($_POST, 'name');
            $email = $askemail ? trim(Input::string($_POST, 'email')) : '';
            $password = Input::string($_POST, 'pass1');
            // Each refusal says what to fix, in the form's order (maintenance task 77).
            if (!preg_match('/\A[A-Za-z][A-Za-z0-9]{2,24}\z/', $name)) {
                throw new ResurrectionSignupRefused('Use 3 to 25 letters and digits for the character name, starting with a letter (no spaces).');
            }
            if (soap($name) !== $name) { throw new ResurrectionSignupRefused('That character name is not allowed. Choose another.'); }
            if (db_num_rows(db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE login=?', true, [$name]))) {
                // 1.1.2 said so too ("Someone is already known by that name"): the names are public in the game.
                throw new ResurrectionSignupRefused('Someone already has that character name. Choose another.');
            }
            if ($password !== Input::string($_POST, 'pass2')) { throw new ResurrectionSignupRefused('The two passwords do not match.'); }
            if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
                throw new ResurrectionSignupRefused('Use a password of 12 to 72 bytes.');
            }
            if ($askemail && $email === '') { throw new ResurrectionSignupRefused('Enter an email address: this game asks for one.'); }
            if ($email !== '' && (strlen($email) > 128 || !filter_var($email, FILTER_VALIDATE_EMAIL) || ($verify && !resurrection_mail_address_valid($email)))) {
                throw new ResurrectionSignupRefused('That email address is not valid.');
            }
            resurrection_validate_account($name, $email);
            if (getsetting('blockdupeemail', 0) && $email !== '') {
                $duplicate = db_query('SELECT acctid FROM ' . db_prefix('accounts') . ' WHERE emailaddress=?', true, [$email]);
                if (db_num_rows($duplicate)) { throw new ResurrectionSignupRefused('That email address cannot be used for a new account. Use another.'); }
            }
            $sex = (int)Input::choice($_POST, 'sex', ['0', '1'], '0');
            // Ironman mode (Maintenance task 151, issue #41): where players choose, the box says; where everyone is one, they all are.
            require_once 'lib/ironman.php';
            $ironman = \Resurrection\Game\IronmanState::newCharacterIronman(resurrection_ironman_mode(), ($_POST['ironman'] ?? '') === '1');
            $args = ['name' => $name, 'email' => $email, 'sex' => $sex];
            $checked = modulehook('check-create', $args);
            if ($checked['blockaccount'] ?? false) { throw new ResurrectionSignupRefused('This sign-up was declined.'); }
            // The sign-ups per requester (section 5), in every mode since Maintenance task 4 (Jim's decision J3; before it,
            // only while requirevalidemail was on): at most signup_hourly accounts an hour from one address, or the
            // account is not made (lib/abuse_limits.php).
            $wait = resurrection_signup_wait();
            if ($wait > 0) {
                resurrection_account_mail_log('signup', 'limited');
                unset($password, $_POST['pass1'], $_POST['pass2']);
                throw new ResurrectionSignupLimited($wait);
            }
            // The name was free above; a sign-up for the same name at the same moment is the one way the insert fails here.
            try { $id = resurrection_create_account($name, $password, $email, $sex, $verify, $ironman); }
            catch (RuntimeException $error) { throw new ResurrectionSignupRefused('Someone already has that character name. Choose another.'); }
            // Held for the sign-in below without leaving the password in a variable the modules' hooks can read.
            $signin = static fn(): ?int => resurrection_sign_in_new_account($name, $password);
            unset($password, $_POST['pass1'], $_POST['pass2']);
            $args['acctid'] = $id;
            modulehook('process-create', $args);
            savesetting('newestplayer', $id);
            invalidatedatacache('newest');
            resurrection_account_mail_log('signup', 'counted', $id);
            if ($verify) {
                $signin = null;
                $days = (int)getsetting('expiretrashacct', 1);
                rawoutput('<section class="rz-account" aria-labelledby="rz-create-title"><h2 id="rz-create-title">Check your inbox</h2>');
                rawoutput('<p>Check your inbox for a link to confirm your address. You can sign in once it is confirmed.'
                    . ($days > 0 ? ' Unconfirmed accounts are removed after ' . $days . ($days === 1 ? ' day.' : ' days.') : '') . ' Check your spam folder too.</p></section>');
                resurrection_account_send_then(static function () use ($id): void { resurrection_account_verify_send($id); }, 0.0);
            } else {
                // Maintenance task 89 (issue #105): the new player is signed in at once, by login.php's own path
                // (resurrection_sign_in_new_account()), and lands where a sign-in does. Over a sign-in limit the account
                // stands and the player signs in by hand. (A signed-in player never reaches this page: forced navigation
                // sends them back, so no one is switched to another account.)
                $held = $signin();
                $signin = null;
                if ($held === null) {
                    header('Location: village.php', true, 303);
                    exit();
                }
                output('Your account was created. Return to the login page to sign in.');
                if ($held > 0) {
                    output_notl(' ');
                    output_notl('%s', 'You were not signed in. ' . resurrection_signin_throttle_message($held));
                }
            }
        } else {
            rawoutput('<form action="create.php?op=create" method="POST">' . resurrection_csrf_field('sign-up'));
            rawoutput('<table class="rz-stack"><tr><td><label for="create-name">Character name:</label></td><td><input name="name" id="create-name" maxlength="25" required></td></tr>');
            rawoutput('<tr><td><label for="create-pass1">Password (12 to 72 bytes):</label></td><td><input type="password" name="pass1" id="create-pass1" autocomplete="new-password" required></td></tr>');
            rawoutput('<tr><td><label for="create-pass2">Confirm password:</label></td><td><input type="password" name="pass2" id="create-pass2" autocomplete="new-password" required></td></tr>');
            rawoutput(($askemail ? '<tr><td><label for="create-email">Email:</label></td><td><input type="email" name="email" id="create-email" maxlength="128" required></td></tr>' : '') . '</table>');
            if ($verify) rawoutput('<p>A link to confirm your address is mailed to it. You can sign in once it is confirmed.</p>');
            rawoutput('<label><input type="radio" name="sex" value="1">Female</label> <label><input type="radio" name="sex" value="0" checked>Male</label>');
            // Ironman mode (Maintenance task 151, issue #41): a box where players choose, and a plain line where everyone is one.
            require_once 'lib/ironman.php';
            $ironmanmode = resurrection_ironman_mode();
            $ironmanhelp = htmlspecialchars(sprintf_translate('An Ironman who dies stays dead %s. Ironman cannot be turned off later; the only way out is to start a new character.', resurrection_ironman_days_text(resurrection_ironman_return_days())), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($ironmanmode === \Resurrection\Game\IronmanState::CHOICE) {
                rawoutput('<p><label><input type="checkbox" name="ironman" value="1">' . htmlspecialchars(translate_inline('Play as an Ironman'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</label><span class="rz-form-help">' . $ironmanhelp . '</span></p>');
            } elseif ($ironmanmode === \Resurrection\Game\IronmanState::EVERYONE) {
                rawoutput('<p class="rz-form-help">' . htmlspecialchars(translate_inline('Every character in this realm is an Ironman.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ' ' . $ironmanhelp . '</p>');
            }
            modulehook('create-form');
            rawoutput('<input type="submit" class="' . resurrection_button_class(true) . '" value="Create your character"></form>');
        }
    }
} catch (ResurrectionSignupLimited $error) {
    http_response_code(429);
    resurrection_limit_retry_after($error->wait);
    output_notl('%s', resurrection_signup_limited_message($error->wait));
} catch (ResurrectionSignupRefused $error) {
    http_response_code(400);
    output('Your account was not created.');
    output_notl(' ');
    output($error->getMessage());
    rawoutput(' <a href="create.php">' . resurrection_plain_text(translate_inline('Back to the sign-up form')) . '</a>');
    addnav('', 'create.php');
} catch (InvalidArgumentException $error) {
    // A form the page did not send (a missing or malformed field).
    http_response_code(400);
    output('Invalid account details. Reload the sign-up form and try again.');
}
addnav('Login', 'index.php');
page_footer();
