<?php

/**
 * @var array  $patient
 * @var string $section   Selected section, '' for all.
 * @var array  $versions  From History::versions(), newest first.
 * @var array  $counts    section => number of versions.
 */

use Registry\Auth;
use Registry\Csrf;
use Registry\History;
use Registry\Support;

$pid     = (int) $patient['id'];
$canEdit = Auth::canEdit();

$show = static function (mixed $value): string {
    if ($value === null || $value === '') {
        return '<span class="hist-empty">empty</span>';
    }
    $text = (string) $value;
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
        $text = date('d M Y', strtotime($text));
    }

    return Support::e($text);
};
?>
<div class="page-title">
  <div>
    <h2>Change History</h2>
    <p>
      Every saved version of <strong><?= Support::e($patient['mrn']) ?></strong> — <?= Support::e($patient['name']) ?>.
      Restoring a version keeps the current values as a new version, so nothing is lost.
    </p>
  </div>
  <a class="button ghost" href="<?= Support::e(Support::url('summary', ['patient_id' => $pid])) ?>">Back to summary</a>
</div>

<div class="hist-tabs" role="navigation" aria-label="Sections">
  <a class="hist-tab <?= $section === '' ? 'active' : '' ?>"
     href="<?= Support::e(Support::url('history', ['patient_id' => $pid])) ?>">
    All sections <span><?= array_sum($counts) ?></span>
  </a>
  <?php foreach (History::SECTIONS as $key => $meta): ?>
    <?php if (($counts[$key] ?? 0) === 0 && $section !== $key) continue; ?>
    <a class="hist-tab <?= $section === $key ? 'active' : '' ?>"
       href="<?= Support::e(Support::url('history', ['patient_id' => $pid, 'section' => $key])) ?>">
      <?= Support::e($meta['label']) ?> <span><?= (int) ($counts[$key] ?? 0) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($versions === []): ?>
  <div class="card">
    <div class="empty-state">
      <strong>No changes recorded yet</strong>
      Versions appear here from the first time <?= $section === '' ? 'this record' : Support::e(History::label($section)) ?> is saved.
    </div>
  </div>
<?php else: ?>
  <div class="hist-list">
    <?php foreach ($versions as $v): ?>
      <article class="card hist-item <?= $v['current'] ? 'is-current' : '' ?>">
        <header class="hist-head">
          <span class="hist-version">v<?= (int) $v['version'] ?></span>
          <div class="hist-meta">
            <h3><?= Support::e(History::label($v['section'])) ?></h3>
            <p>
              <?= Support::e(date('d M Y, H:i', strtotime($v['created_at']))) ?>
              · <?= Support::show($v['username'], 'system') ?>
              <?php if ($v['note']): ?> · <?= Support::e($v['note']) ?><?php endif; ?>
            </p>
          </div>
          <?php if ($v['current']): ?>
            <span class="badge green">Current</span>
          <?php elseif ($canEdit): ?>
            <form method="post" action="<?= Support::e(Support::url('history', ['action' => 'restore'])) ?>">
              <?= Csrf::field() ?>
              <input type="hidden" name="version_id" value="<?= (int) $v['id'] ?>">
              <button type="submit" class="button small ghost"
                      data-confirm="Restore <?= Support::e(History::label($v['section'])) ?> to version <?= (int) $v['version'] ?>? The current values will be kept as a new version.">
                Restore this version
              </button>
            </form>
          <?php endif; ?>
        </header>

        <?php if ($v['changes'] === []): ?>
          <p class="hist-none">No field differences from the version before.</p>
        <?php else: ?>
          <details class="hist-changes" <?= count($v['changes']) <= 8 ? 'open' : '' ?>>
            <summary>
              <?= $v['first'] ? 'Recorded values' : count($v['changes']) . ' field' . (count($v['changes']) === 1 ? '' : 's') . ' changed' ?>
            </summary>
            <table>
              <thead><tr><th>Field</th><?php if (!$v['first']): ?><th>Before</th><?php endif; ?><th><?= $v['first'] ? 'Value' : 'After' ?></th></tr></thead>
              <tbody>
                <?php foreach ($v['changes'] as $c): ?>
                  <tr>
                    <td><?= Support::e($c['field']) ?></td>
                    <?php if (!$v['first']): ?><td class="hist-from"><?= $show($c['from']) ?></td><?php endif; ?>
                    <td class="hist-to"><?= $show($c['to']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </details>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
