<?php
/** The Crew page. @var object $p */
if (!defined('ABSPATH')) exit;
$team = (int) $p->team_id ? IH_Teams::get($p->team_id) : null;
$max = IH_Teams::size_limit();
$min_active = (int) IH_Settings::get('team_min_active');
$unlocked = IH_Teams::unlocked();
?>
<?php if (!$team) :
    $teams = IH_Teams::all(); ?>
    <div class="ih-grid">
        <div class="ih-panel">
            <h2>Form a crew</h2>
            <p>Crewmates share buildings and honeypot fields, cannot attack each other, talk on a private crew channel and climb the crew rankings together.<?php if ($max) : ?> A crew holds up to <?php echo (int) $max; ?> hackers right now.<?php endif; ?></p>
            <?php if (!$unlocked) : ?>
                <p class="ih-special">Crews open once <?php echo (int) $min_active; ?> hackers are active on the net, so there is always another crew to compete with.
                    <?php echo esc_html(IH_Teams::active_count()); ?> have played in the last <?php echo (int) max(1, (int) IH_Settings::get('team_active_days')); ?> days.</p>
            <?php else : ?>
            <?php echo wp_kses(IH_UI::form_open('team_create', 'ih-stack'), IH_UI::allowed_html()); ?>
                <label>Crew name <input type="text" name="team_name" maxlength="41" required></label>
                <label>Crew password <input type="password" name="password" minlength="<?php echo (int) IH_Teams::PASSWORD_MIN; ?>" maxlength="<?php echo (int) IH_Teams::PASSWORD_MAX; ?>" required autocomplete="new-password"></label>
                <p class="ih-small ih-dim"><?php echo (int) IH_Teams::PASSWORD_MIN; ?> to <?php echo (int) IH_Teams::PASSWORD_MAX; ?> characters. A short phrase you can say out loud works well; it should not contain the crew name or your hacker name.</p>
                <button type="submit" class="ih-btn">Form crew</button>
            </form>
            <?php endif; ?>
            <?php if ($min_active > 0) : ?><p class="ih-small ih-dim">While the net is small, a crew can hold no more than a third of the active hackers.</p><?php endif; ?>
        </div>
        <div class="ih-panel">
            <h2>Join a crew</h2>
            <?php if (!$teams) : ?>
                <p class="ih-dim">No crews have formed yet. Be the first!</p>
            <?php else : ?>
                <?php echo wp_kses(IH_UI::form_open('team_join', 'ih-stack'), IH_UI::allowed_html()); ?>
                    <label>Crew
                        <select name="team_id">
                            <?php foreach ($teams as $t) : ?>
                                <option value="<?php echo (int) $t->id; ?>"><?php echo esc_html($t->team_name); ?> (<?php echo (int) $t->members; ?> member<?php echo (int) $t->members === 1 ? '' : 's'; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Password <input type="password" name="password" maxlength="<?php echo (int) IH_Teams::PASSWORD_MAX; ?>" required autocomplete="off"></label>
                    <button type="submit" class="ih-btn">Join</button>
                </form>
                <p class="ih-small ih-dim">Ask the crew's leader for the password.</p>
            <?php endif; ?>
        </div>
    </div>

<?php else :
    $members = IH_Teams::members($team->id);
    $captain = IH_Teams::is_captain($p);
    $planets = IH_Planets::team_planets($team->id);
    $board = IH_Teams::board($team->id); ?>
    <div class="ih-panel">
        <h2><?php echo esc_html($team->team_name); ?></h2>
        <p class="ih-dim">Pwns: <?php echo (int) $team->combat_medals; ?> &middot; Net worth: <?php echo esc_html(IH_Game::fmt(IH_Teams::net_worth($team->id))); ?>
            &middot; <?php echo count($members); ?><?php echo $max ? ' of ' . (int) $max : ''; ?> members</p>
        <div class="ih-table-wrap">
        <table class="ih-table">
            <thead><tr><th>Hacker</th><th>Rank</th><th>Subnet</th><th>Computer</th><th>Defence</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($members as $m) :
                $m_pots = IH_Player::honeypots($m); ?>
                <tr<?php echo (int) $m->id === (int) $p->id ? ' class="ih-current"' : ''; ?>>
                    <td><?php echo esc_html($m->alias_name); ?>
                        <?php if ((int) $m->id === (int) $team->captain_player_id) : ?> <span class="ih-special ih-small">Leader</span><?php endif; ?></td>
                    <td><?php echo esc_html(IH_Game::rank_title($m->experience)); ?></td>
                    <td><a href="<?php echo esc_url(IH_UI::url('computer', ['target' => $m->sector_id])); ?>"><?php echo esc_html(IH_Game::subnet($m->sector_id)); ?></a></td>
                    <td><?php echo esc_html(IH_Ships::get($m->ship_type)['name']); ?></td>
                    <td><?php echo wp_kses(IH_UI::rating_badge(IH_Combat::defence_rating($m_pots), sprintf('%s honeypots on board', IH_Game::fmt($m_pots))), IH_UI::allowed_html()); ?></td>
                    <td>
                        <?php if ((int) $m->id !== (int) $p->id) : ?>
                            <a class="ih-btn ih-btn-alt ih-btn-small" href="<?php echo esc_url(IH_UI::url('messages', ['to' => $m->id])); ?>">Message</a>
                        <?php endif; ?>
                        <?php if ($captain && (int) $m->id !== (int) $p->id) : ?>
                            <?php echo wp_kses(IH_UI::button('team_captain', 'Make leader', ['member_id' => $m->id], 'ih-btn-small ih-btn-alt', 'Hand the lead to ' . $m->alias_name . '?'), IH_UI::allowed_html()); ?>
                            <?php echo wp_kses(IH_UI::button('team_kick', 'Remove', ['member_id' => $m->id], 'ih-btn-small ih-btn-danger', 'Remove ' . $m->alias_name . ' from the crew?'), IH_UI::allowed_html()); ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <p>
            <?php echo wp_kses(IH_UI::button('team_leave', 'Leave crew', [], 'ih-btn-alt', 'Leave ' . $team->team_name . '?'), IH_UI::allowed_html()); ?>
            <?php if ($captain) echo wp_kses(IH_UI::button('team_disband', 'Disband crew', [], 'ih-btn-danger', 'Disband the crew permanently?'), IH_UI::allowed_html()); ?>
        </p>
        <?php if ($captain) : ?>
            <details class="ih-help">
                <summary>Change the crew password</summary>
                <?php echo wp_kses(IH_UI::form_open('team_password', 'ih-stack'), IH_UI::allowed_html()); ?>
                    <label>Current password <input type="password" name="current_password" maxlength="<?php echo (int) IH_Teams::PASSWORD_MAX; ?>" required autocomplete="current-password"></label>
                    <label>New password <input type="password" name="new_password" minlength="<?php echo (int) IH_Teams::PASSWORD_MIN; ?>" maxlength="<?php echo (int) IH_Teams::PASSWORD_MAX; ?>" required autocomplete="new-password"></label>
                    <p class="ih-small ih-dim"><?php echo (int) IH_Teams::PASSWORD_MIN; ?> to <?php echo (int) IH_Teams::PASSWORD_MAX; ?> characters. Members stay in the crew; the new password is for hackers joining from now on.</p>
                    <button type="submit" class="ih-btn">Change password</button>
                </form>
            </details>
        <?php endif; ?>
    </div>

    <div class="ih-panel">
        <h3>Crew buildings</h3>
        <?php if (!$planets) : ?><p class="ih-dim">Your crew has no buildings yet.</p><?php else : ?>
            <p class="ih-small">Any crewmate can enter these buildings and add to them: assign scammers, security bots and honeypots, upload data and deposit credits. Only a building's owner can remove, download or withdraw.</p>
            <div class="ih-table-wrap">
            <table class="ih-table">
                <thead><tr><th>Building</th><th>Subnet</th><th>Owner</th><th>Scammers</th><th>Security</th><th>Honeypots</th><th>Defence</th><th>Security Stack</th></tr></thead>
                <tbody>
                <?php foreach ($planets as $pl) : ?>
                    <tr>
                        <td><?php echo esc_html($pl->planet_name); ?>
                            <?php if (IH_Planets::siege_active($pl)) : ?><br><span class="ih-bad ih-small">Under siege</span><?php endif; ?></td>
                        <td><a href="<?php echo esc_url(IH_UI::url('computer', ['target' => $pl->sector_id])); ?>"><?php echo esc_html(IH_Game::subnet($pl->sector_id)); ?></a></td>
                        <td><?php echo esc_html(IH_Player::name($pl->owner_player_id)); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->colonists)); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->fighters)); ?></td>
                        <td><?php echo esc_html(IH_Game::fmt($pl->shield_points)); ?></td>
                        <td><?php echo wp_kses(IH_UI::rating_badge(IH_Combat::building_rating($pl), sprintf('Holds off an attack of up to %s', IH_Game::fmt(IH_Combat::building_holds($pl)))), IH_UI::allowed_html()); ?></td>
                        <td><?php echo (int) $pl->bastion_level; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="ih-panel">
        <h3>Crew channel</h3>
        <p class="ih-small ih-dim">To send something to every crewmate's inbox instead, choose "My crew" on the <a href="<?php echo esc_url(IH_UI::url('messages', ['to' => 'crew'])); ?>#ih-compose">Messages</a> page.</p>
        <?php echo wp_kses(IH_UI::form_open('team_post', 'ih-stack'), IH_UI::allowed_html()); ?>
            <textarea name="message" rows="3" maxlength="<?php echo (int) IH_Messages::MAX_LENGTH; ?>" required aria-label="Crew message"></textarea>
            <button type="submit" class="ih-btn">Send to crew</button>
        </form>
        <?php if (!$board) : ?><p class="ih-dim">No messages yet.</p><?php endif; ?>
        <ul class="ih-news">
            <?php foreach ($board as $msg) : ?>
                <li><span class="ih-dim"><?php echo esc_html(IH_UI::time_ago($msg->created_at)); ?></span>
                    <strong><?php echo esc_html((int) $msg->sender_player_id ? IH_Player::name($msg->sender_player_id) : 'Crew'); ?>:</strong>
                    <?php echo nl2br(esc_html($msg->message_text)); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
