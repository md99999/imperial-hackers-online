<?php
/** @var object $p */
if (!defined('ABSPATH')) exit;
$inbox = IH_Messages::inbox($p->id);
$hackers = IH_Player::all_active($p->id);
$to = isset($_GET['to']) && is_scalar($_GET['to']) ? absint($_GET['to']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link or GET form; it changes nothing, and it is validated here.
$ih_to_crew = isset($_GET['to']) && $_GET['to'] === 'crew'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only view parameter from a link; it only preselects the crew in the form.
// Messages are highlighted as unread on this view, then marked read.
IH_Messages::mark_all_read($p->id);
?>
<div class="ih-panel">
    <h2>Encrypted Messages</h2>
    <?php if (!$inbox) : ?>
        <p class="ih-dim">Your inbox is empty.</p>
    <?php else : ?>
        <?php foreach ($inbox as $msg) : ?>
            <details class="ih-msg<?php echo (int) $msg->is_read ? '' : ' ih-unread'; ?>"<?php echo (int) $msg->is_read ? '' : ' open'; ?>>
                <summary>
                    <strong><?php echo esc_html($msg->subject); ?></strong>
                    <span class="ih-dim">from <?php echo esc_html(IH_Messages::sender_label($msg)); ?>, <?php echo esc_html(IH_UI::time_ago($msg->created_at)); ?></span>
                </summary>
                <div class="ih-msg-body"><?php echo nl2br(esc_html($msg->message_text)); ?></div>
                <p>
                    <?php if ((int) $msg->sender_player_id) : ?>
                        <a class="ih-btn ih-btn-small" href="<?php echo esc_url(IH_UI::url('messages', ['to' => $msg->sender_player_id])); ?>#ih-compose">Reply</a>
                    <?php endif; ?>
                    <?php echo wp_kses(IH_UI::button('delete_message', 'Delete', ['message_id' => $msg->id], 'ih-btn-small ih-btn-alt'), IH_UI::allowed_html()); ?>
                </p>
            </details>
        <?php endforeach; ?>
        <p><?php echo wp_kses(IH_UI::button('delete_read', 'Delete all read messages', [], 'ih-btn-alt', 'Delete every message you have read?'), IH_UI::allowed_html()); ?></p>
    <?php endif; ?>
</div>

<div class="ih-panel" id="ih-compose">
    <h3>Send a message</h3>
    <?php if (!$hackers) : ?>
        <p class="ih-dim">There are no other hackers yet.</p>
    <?php else : ?>
        <?php echo wp_kses(IH_UI::form_open('send_message', 'ih-stack'), IH_UI::allowed_html()); ?>
            <label>To
                <select name="recipient_id" required>
                    <?php $ih_crew = IH_Teams::name($p->team_id); if ($ih_crew !== '') : ?>
                        <option value="<?php echo (int) IH_Messages::TO_CREW; ?>" <?php selected($ih_to_crew); ?>>My crew: <?php echo esc_html($ih_crew); ?> (every member)</option>
                    <?php endif; ?>
                    <?php foreach ($hackers as $hacker) : ?>
                        <option value="<?php echo (int) $hacker->id; ?>" <?php selected($to, (int) $hacker->id); ?>><?php echo esc_html($hacker->alias_name); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Subject <input type="text" name="subject" maxlength="120"></label>
            <label>Message <textarea name="message" rows="5" maxlength="5000" required></textarea></label>
            <button type="submit" class="ih-btn">Send encrypted</button>
        </form>
        <?php if (!empty($ih_crew)) : ?><p class="ih-small ih-dim">"My crew" sends the message to each crewmate's inbox, marked [Crew]. For a running conversation, use the crew channel on the <a href="<?php echo esc_url(IH_UI::url('team')); ?>">Crew</a> page.</p><?php endif; ?>
    <?php endif; ?>
</div>

<?php if (current_user_can('manage_options')) : ?>
<div class="ih-panel" id="ih-broadcast">
    <h3>Admin: send a message to all hackers</h3>
    <p class="ih-small ih-dim">Only site administrators see this. The message goes to every hacker's inbox, including yours,
        from the Imperium Hackers Group, with "Sysop announcement:" in front of the subject.</p>
    <?php echo wp_kses(IH_UI::form_open('broadcast', 'ih-stack'), IH_UI::allowed_html()); ?>
        <label>Subject <input type="text" name="subject" maxlength="90"></label>
        <label>Message <textarea name="message" rows="5" maxlength="5000" required></textarea></label>
        <button type="submit" class="ih-btn" data-confirm="Send this message to every hacker?">Send to all hackers</button>
    </form>
</div>

<div class="ih-panel" id="ih-post-news">
    <h3>Admin: send an entry to the news</h3>
    <p class="ih-small ih-dim">Only site administrators see this. The entry appears in Imperial Hacker News, and in the news
        widget, straight away, marked Sysop. Everyone who reads the news sees it, signed in or not.</p>
    <?php echo wp_kses(IH_UI::form_open('post_news', 'ih-stack'), IH_UI::allowed_html()); ?>
        <label>News entry <textarea name="news" rows="3" maxlength="1000" required></textarea></label>
        <button type="submit" class="ih-btn" data-confirm="Post this to Imperial Hacker News?">Post to the news</button>
    </form>
</div>
<?php endif; ?>
