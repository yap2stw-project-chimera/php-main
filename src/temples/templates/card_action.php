<?php
$icons = ['timed_hass'=>'🕯️','mpd_audio'=>'🎵','mantra_check'=>'📜','void_ritual'=>'🌌'];
$icon = $icons[$action['action_type']] ?? '✨';
?>
<article class="tile <?= $is_active ? 'active' : '' ?>" data-action-id="<?= (int)$action['id'] ?>" data-ends-at="<?= htmlspecialchars($ends_at ?? '') ?>">
  <div>
    <div class="tile-head">
      <div class="tile-icon"><?= $icon ?></div>
      <span class="cost-chip"><?= (int)$action['karma_cost'] ?> ✦</span>
    </div>
    <h3 style="margin-top:.75rem;"><?= htmlspecialchars($action['display_name']) ?></h3>
    <div class="tile-meta">
      <?= htmlspecialchars(str_replace('_', ' ', $action['action_type'])) ?>
      <?php if (!empty($action['duration_minutes'])): ?> · <?= (int)$action['duration_minutes'] ?> min<?php endif; ?>
      <?php if (!empty($action['entity_id'])): ?><br><code><?= htmlspecialchars($action['entity_id']) ?></code><?php endif; ?>
    </div>
  </div>
  <div>
    <div class="tile-timer" id="timer-<?= (int)$action['id'] ?>">
      <?php if ($is_active && $action['action_type'] === 'mpd_audio'): ?><span class="eq-bars"><span></span><span></span><span></span></span> Playing<?php endif; ?>
    </div>
    <?php if ($action['action_type'] === 'mantra_check'): ?>
      <input type="text" class="mantra-input" id="mantra-<?= (int)$action['id'] ?>" placeholder="Type mantra..." style="margin-bottom:.5rem;">
    <?php endif; ?>
    <button class="btn-invoke" type="button" onclick="invokeAction(<?= (int)$action['id'] ?>, '<?= $action['action_type'] ?>')"><?= $is_active ? 'Active — Re-invoke' : 'Invoke' ?></button>
  </div>
</article>
