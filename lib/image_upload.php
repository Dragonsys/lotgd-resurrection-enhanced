<?php
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }
require_once __DIR__ . '/content_editor.php';
require_once __DIR__ . '/admin_table.php';
require_once __DIR__ . '/../src/Ui/UploadedImage.php';

/*
 * The grotto's picture uploads (maintenance task 153, issue #223): the form an editor shows for a thing's picture, and what
 * happens when it is sent. The editors that use it are the Creature Editor, the Masters editor, the Mount Editor and the
 * Village Editor of a module that declares the kinds it writes (`upload_kinds`, maintenance task 175, issue #281; the
 * Villages module's road monsters and villages' banners). The file's checks, its re-encoding and
 * its place on the disk are Resurrection\Ui\UploadedImage; the way Art shows it is in src/Ui/Art.php.
 *
 * A slot names what the picture is for. Build one with resurrection_image_slot() and give it to the panel (the form, on the
 * thing's edit page) and to resurrection_image_run() (on the page the form posts to). Every change is a POST with the
 * page's token and a one-use intent of its own, and the staff member must already have passed the editor's own check
 * (check_su_access()): this file adds no permission of its own. Anything that loses a picture asks first, on a page from the
 * server (resurrection_staff_question()): removing one, and replacing one, which shows the picture now in use beside the new
 * one. A thing's own delete removes its picture too (resurrection_image_forget()).
 *
 * The form is left out, and says why, where this PHP has no GD with WebP or where assets/uploads/ cannot be written.
 */

/** The reasons an editor gives for having no form. */
const RESURRECTION_IMAGE_NO_GD = 'Pictures cannot be uploaded here: this server\'s PHP has no GD with PNG and WebP support. The host guide says how to turn it on.';
const RESURRECTION_IMAGE_READ_ONLY = 'Pictures cannot be uploaded here: the web server cannot write to the game\'s assets/uploads folder. The host guide says how to make it writable.';

/**
 * What a picture is for.
 * @param string $kind the folder under assets/uploads/: creature, master or mount, or a kind a module that is on declares
 *        (`upload_kinds`, `<module>-<word>`); a kind nobody declares is refused (UploadedImage::validKind())
 * @param int $id the thing's number
 * @param string $shape Resurrection\Ui\UploadedImage::PORTRAIT or BANNER
 * @param array{upload: string, remove: string, back: string} $urls the address the upload form posts to, the one the remove form posts to, and the thing's edit page
 * @param string $title the editor's page title, for a refusal
 * @param string $page the editor in words ("the creature editor"), for a refusal
 * @param string $thing the thing, named for the questions ("Goblin (level 1, ID 5)")
 * @param string $alt the picture's alt text
 * @param string $without what players see while it has no picture of its own, said once (already translated)
 * @return array<string, mixed>
 */
function resurrection_image_slot(string $kind, int $id, string $shape, array $urls, string $title, string $page, string $thing, string $alt, string $without = ''): array {
    return ['kind' => $kind, 'id' => $id, 'shape' => $shape, 'urls' => $urls, 'title' => $title, 'page' => $page, 'thing' => $thing, 'alt' => $alt, 'without' => $without];
}

/** 'ok', or 'nogd' or 'readonly' for what stops a form. @param array<string, mixed> $slot */
function resurrection_image_state(array $slot): string {
    if (!\Resurrection\Ui\UploadedImage::available()) return 'nogd';
    return \Resurrection\Ui\UploadedImage::writable((string)$slot['kind']) ? 'ok' : 'readonly';
}

/**
 * The state an intent is bound to: the thing and the picture in use now, so a form shown for one picture cannot act on another.
 * @param array<string, mixed> $slot
 */
function resurrection_image_context(array $slot, string $action): string {
    $current = \Resurrection\Ui\UploadedImage::find((string)$slot['kind'], $slot['id']);
    return resurrection_content_context($action, ['kind' => $slot['kind'], 'id' => $slot['id'], 'now' => $current['src'] ?? '']);
}

/** The one-use intent's name for an action ('upload' or 'remove'). @param array<string, mixed> $slot */
function resurrection_image_scope(array $slot, string $action): string {
    return $slot['kind'] . ($action === 'remove' ? '-picturedel-' : '-picture-') . $slot['id'];
}

/** An image tag for a stored picture, shown at a fixed size in its own proportions. @param array<string, mixed> $slot @param array{src: string, width: int, height: int} $found */
function resurrection_image_tag(array $slot, array $found): string {
    $banner = $slot['shape'] === \Resurrection\Ui\UploadedImage::BANNER;
    return "<img src=\"" . resurrection_admin_text($found['src']) . "\" alt=\"" . resurrection_admin_text((string)$slot['alt']) . "\" width='" . ($banner ? 300 : 150) . "' height='" . ($banner ? 100 : 164) . "'>";
}

/**
 * The picture section of a thing's edit page: the picture staff uploaded, if there is one, and the forms to upload, replace or
 * remove it. Throws away the picture this staff member left waiting (they came back from the question without answering it)
 * and those that have waited too long.
 * @param array<string, mixed> $slot
 */
function resurrection_image_panel(array $slot): string {
    global $session;
    $h = static fn (string $text): string => resurrection_admin_text($text);
    $kind = (string)$slot['kind'];
    \Resurrection\Ui\UploadedImage::cleanup($kind);
    \Resurrection\Ui\UploadedImage::discard($kind, $slot['id'], (int)($session['user']['acctid'] ?? 0));
    $current = \Resurrection\Ui\UploadedImage::find($kind, $slot['id']);
    $state = resurrection_image_state($slot);
    $banner = $slot['shape'] === \Resurrection\Ui\UploadedImage::BANNER;
    $out = "<h3 class='rz-form-group' id='picture-" . $h($kind) . "'>" . $h(translate_inline($banner ? 'Banner' : 'Picture')) . "</h3>";
    if ($current !== null) {
        $out .= "<p>" . resurrection_image_tag($slot, $current) . "</p><p>" . $h(translate_inline('This is the picture staff uploaded. Players see it wherever the game shows this one.')) . "</p>";
    } else {
        $out .= "<p>" . $h(translate_inline('No picture has been uploaded.')) . ((string)$slot['without'] !== '' ? ' ' . $h((string)$slot['without']) : '') . "</p>";
    }
    if ($state === 'nogd') return $out . "<p class='rz-form-note'>" . $h(translate_inline(RESURRECTION_IMAGE_NO_GD)) . "</p>";
    if ($state === 'readonly') return $out . "<p class='rz-form-note'>" . $h(translate_inline(RESURRECTION_IMAGE_READ_ONLY)) . "</p>";
    $limits = \Resurrection\Ui\UploadedImage::SHAPES[$slot['shape']];
    $rule = $banner
        ? sprintf_translate("A PNG or WebP picture, at most 2 MB, %s to %s pixels wide and %s to %s high. The middle of it is kept, cut to 3 by 1 and scaled to %s by %s.",
            $limits['min_width'], $limits['max_width'], $limits['min_height'], $limits['max_height'], $limits['width'], $limits['height'])
        : sprintf_translate("A PNG or WebP picture, at most 2 MB, %s to %s pixels each way. The middle of it is kept, cut to the proportions %s by %s and scaled to that size.",
            $limits['min_width'], $limits['max_width'], $limits['width'], $limits['height']);
    $upload = (string)$slot['urls']['upload'];
    $out .= resurrection_content_form($upload, resurrection_image_scope($slot, 'upload'), resurrection_image_context($slot, 'upload'), " enctype='multipart/form-data'");
    $out .= "<p><label for='picture-file-" . $h($kind) . "'>" . $h(translate_inline($current === null ? 'Picture to upload' : 'New picture to replace it')) . "</label> "
        . "<input type='file' id='picture-file-" . $h($kind) . "' name='picture' accept='image/png,image/webp' required></p>"
        . "<p class='rz-form-note'>" . $h($rule) . "</p>"
        . "<p><label><input type='checkbox' name='rights' value='1' required> " . $h(translate_inline('I have the right to use this image in this game.')) . "</label></p>"
        . "<p><button type='submit' class='" . resurrection_button_class(true) . "'>" . $h(translate_inline($current === null ? 'Upload the picture' : 'Upload and replace')) . "</button></p>"
        . "<p class='rz-form-note'>" . $h(translate_inline('An uploaded picture is not part of the game\'s own art and is not under its license. No credit is shown for it.')) . "</p></form>";
    if ($current !== null) {
        $out .= resurrection_admin_post(translate_inline('Remove the picture'), (string)$slot['urls']['remove'],
            resurrection_action_fields(resurrection_image_scope($slot, 'remove'), resurrection_image_context($slot, 'remove')));
    }
    return $out;
}

/** A debug line for a staff change to a picture. @param array<string, mixed> $slot */
function resurrection_image_log(array $slot, string $what): void {
    if (function_exists('debuglog')) debuglog('Picture upload: ' . $what . ' the ' . $slot['kind'] . ' picture of number ' . $slot['id']);
}

/**
 * The page the upload and remove forms post to. A request that is not a POST with the page's token and intent is refused as the
 * editor's other changes are. Returns what to say on the thing's edit page, which the caller shows after it: the change was made,
 * or the file was refused and why. A change that loses a picture does not return until the staff member has answered the question.
 *
 * @param array<string, mixed> $slot
 * @param string $action 'upload' or 'remove'
 * @return array{ok: bool, message: string}
 */
function resurrection_image_run(array $slot, string $action): array {
    global $session;
    $page = (string)$slot['page'];
    $kind = (string)$slot['kind'];
    $id = (int)$slot['id'];
    $account = (int)($session['user']['acctid'] ?? 0);
    resurrection_content_require_form($page);
    // A file over the server's post_max_size arrives as an empty request: say so rather than call it an invalid form.
    if ($_POST === [] && $_FILES === [] && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $message = 'The file is bigger than this server accepts. Nothing was changed.';
        resurrection_refuse_page(413, $message, (string)$slot['title'], $message, [translate_inline('Go back'), (string)$slot['urls']['back']]);
    }
    try {
        resurrection_content_fields($action === 'remove' ? ['confirmed'] : ['rights', 'confirmed', 'MAX_FILE_SIZE']);
    } catch (Throwable $error) { resurrection_content_failure($error, $page); }
    resurrection_consume_action(resurrection_image_scope($slot, $action), resurrection_image_context($slot, $action));
    $fail = static fn (string $reason): array => ['ok' => false, 'message' => translate_inline($reason)];
    $current = \Resurrection\Ui\UploadedImage::find($kind, $id);
    $intent = [resurrection_image_scope($slot, $action), resurrection_image_context($slot, $action)];
    if ($action === 'remove') {
        if ($current === null) return $fail('There is no uploaded picture to remove.');
        if (resurrection_image_state($slot) !== 'ok') return $fail(resurrection_image_state($slot) === 'nogd' ? RESURRECTION_IMAGE_NO_GD : RESURRECTION_IMAGE_READ_ONLY);
        resurrection_staff_question((string)$slot['urls']['remove'], (string)$slot['title'], translate_inline('Remove this picture?'), (string)$slot['thing'],
            [translate_inline('The picture is deleted for good and cannot be brought back; to have it again, upload it again.'),
            translate_inline('Players see the picture the game has of its own for it, or its usual one, in its place.')],
            translate_inline('Remove the picture'), (string)$slot['urls']['back'], $intent);
        $removed = \Resurrection\Ui\UploadedImage::remove($kind, $id);
        resurrection_image_log($slot, 'removed');
        return $removed ? ['ok' => true, 'message' => translate_inline('The picture is removed.')] : $fail('The picture could not be removed.');
    }
    $ask = static function () use ($slot, $intent): void {
        resurrection_staff_question((string)$slot['urls']['upload'], (string)$slot['title'], translate_inline('Replace this picture?'), (string)$slot['thing'],
            [translate_inline('The picture now in use is deleted for good and cannot be brought back. The new one takes its place everywhere the game shows it.'),
            translate_inline('To keep the old one, go back, and nothing changes.')],
            translate_inline('Replace the picture'), (string)$slot['urls']['back'], $intent);
    };
    if (array_key_exists('confirmed', $_POST)) {
        // The answer to the question: the new picture waits beside the old one.
        $ask();
        if (\Resurrection\Ui\UploadedImage::pending($kind, $id, $account) === null) return $fail('The new picture is not waiting any more. Upload it again.');
        if (!\Resurrection\Ui\UploadedImage::promote($kind, $id, $account)) return $fail('The picture could not be replaced.');
        resurrection_image_log($slot, 'replaced');
        return ['ok' => true, 'message' => translate_inline('The picture is replaced.')];
    }
    if (($_POST['rights'] ?? '') !== '1') return $fail('Tick the box to say you have the right to use the image.');
    $state = resurrection_image_state($slot);
    if ($state !== 'ok') return $fail($state === 'nogd' ? RESURRECTION_IMAGE_NO_GD : RESURRECTION_IMAGE_READ_ONLY);
    $file = $_FILES['picture'] ?? null;
    if (!is_array($file)) return $fail('No file was chosen.');
    $result = \Resurrection\Ui\UploadedImage::receive($file, (string)$slot['shape']);
    if (!$result['ok']) return $fail($result['error']);
    if ($current === null) {
        if (!\Resurrection\Ui\UploadedImage::put($kind, $id, $result['data'])) return $fail('The picture could not be saved.');
        resurrection_image_log($slot, 'added');
        return ['ok' => true, 'message' => translate_inline('The picture is saved.')];
    }
    if (!\Resurrection\Ui\UploadedImage::putPending($kind, $id, $account, $result['data'])) return $fail('The picture could not be saved.');
    $waiting = \Resurrection\Ui\UploadedImage::pending($kind, $id, $account);
    if ($waiting !== null) {
        $show = static fn (string $label, array $found): string => "<figure><figcaption>" . resurrection_admin_text(translate_inline($label)) . "</figcaption>" . resurrection_image_tag($slot, $found) . "</figure>";
        rawoutput("<div>" . $show('In use now', $current) . $show('The new picture', $waiting) . "</div>");
    }
    $ask();
    return $fail('The picture could not be replaced.');
}

/** Says what resurrection_image_run() returned, on the edit page. @param array{ok: bool, message: string} $result */
function resurrection_image_say(array $result): void {
    output_notl($result['ok'] ? "`^%s`0`n" : "`\$%s`0`n", $result['message']);
}

/** The thing is deleted: so is its picture, and any waiting for it. */
function resurrection_image_forget(string $kind, int $id): void {
    \Resurrection\Ui\UploadedImage::remove($kind, $id);
}
