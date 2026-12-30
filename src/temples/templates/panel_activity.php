<aside class="panel">
  <h2>Live Temple Activity</h2>
  <div id="activityFeed">
    <?php if (empty($activity)): ?>
      <p class="tile-meta">No rituals performed yet.</p>
    <?php else: foreach ($activity as $row): ?>
      <div class="feed-item">
        <div><div><?= htmlspecialchars($row['reason']) ?></div><div class="tile-meta"><?= htmlspecialchars($row['source']) ?> · <?= htmlspecialchars($row['created_at']) ?></div></div>
        <span class="<?= (int)$row['delta'] >= 0 ? 'delta-pos' : 'delta-neg' ?>"><?= (int)$row['delta'] >= 0 ? '+' : '' ?><?= (int)$row['delta'] ?></span>
      </div>
    <?php endforeach; endif; ?>
  </div>
</aside>
