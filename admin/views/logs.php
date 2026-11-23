<?php
if (!defined('ABSPATH')) exit;
global $wpdb;
$ih_security_like = $wpdb->esc_like(IH_Log::SECURITY_PREFIX) . '%';
$log = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . IH_DB::t('admin_log') . ' WHERE event_type NOT LIKE %s ORDER BY id DESC LIMIT 200', $ih_security_like));
$security = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . IH_DB::t('admin_log') . ' WHERE event_type LIKE %s ORDER BY id DESC LIMIT 200', $ih_security_like));
$news = IH_Messages::news(100);
?>
<h2>Security events</h2>
<p class="description">Refused or suspicious requests: forms without a valid security token, wrong crew passwords, hackers who hit the crew join or mail limits, and players or users trying sysop-only actions.
    No passwords or posted values are recorded. Kept for <?php echo (int) IH_Log::SECURITY_KEEP_DAYS; ?> days; the newest 200 are shown.</p>
<table class="widefat striped">
    <thead><tr><th>When</th><th>Event</th><th>User</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($security as $row) :
        $user = $row->user_id ? get_userdata($row->user_id) : null; ?>
        <tr>
            <td><?php echo esc_html($row->created_at); ?></td>
            <td><?php echo esc_html(ucfirst(str_replace('_', ' ', substr($row->event_type, strlen(IH_Log::SECURITY_PREFIX))))); ?></td>
            <td><?php echo $user ? esc_html($user->user_login) : '&mdash;'; ?></td>
            <td><?php echo esc_html($row->message); ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$security) : ?><tr><td colspan="4">No security events.</td></tr><?php endif; ?>
    </tbody>
</table>

<h2>Admin audit log</h2>
<table class="widefat striped">
    <thead><tr><th>When</th><th>Type</th><th>User</th><th>Message</th></tr></thead>
    <tbody>
    <?php foreach ($log as $row) :
        $user = $row->user_id ? get_userdata($row->user_id) : null; ?>
        <tr>
            <td><?php echo esc_html($row->created_at); ?></td>
            <td><?php echo esc_html($row->event_type); ?></td>
            <td><?php echo $user ? esc_html($user->user_login) : '&mdash;'; ?></td>
            <td><?php echo esc_html($row->message); ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$log) : ?><tr><td colspan="4">No entries.</td></tr><?php endif; ?>
    </tbody>
</table>

<h2><?php echo esc_html(IH_GAZETTE_NAME); ?></h2>
<table class="widefat striped">
    <thead><tr><th>When</th><th>Type</th><th>Message</th></tr></thead>
    <tbody>
    <?php foreach ($news as $row) : ?>
        <tr><td><?php echo esc_html($row->created_at); ?></td><td><?php echo esc_html($row->event_type); ?></td><td><?php echo esc_html($row->message); ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$news) : ?><tr><td colspan="3">No news.</td></tr><?php endif; ?>
    </tbody>
</table>
