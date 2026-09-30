<?php

/** @var array|null $patient  @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$d        = $patient['detection'] ?? [];
$readonly = !Auth::canEdit();
?>
<div class="page-title">
  <div>
    <h2>Detection &amp; Referral</h2>
    <p>Captures the first point of suspicion, the referral source and how quickly the patient reached specialist care.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state">
    <strong>No patients in the registry yet</strong>
    Add a patient before recording detection and referral details.
  </div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<div class="grid two">
  <form class="card pad" method="post" action="<?= Support::e(Support::url('detection', ['action' => 'save'])) ?>"<?= Form::lockable(!empty($patient['detection'])) ?>>
    <?= Csrf::field() ?>
    <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

    <h3>Initial Detection</h3>
    <p>Lesion tracking from community, primary care, dental or self-detection.</p>
    <div style="height:14px"></div>

    <div class="form-grid">
      <?= Form::date('date_detected', 'Date lesion first detected', $d['date_detected'] ?? '', $readonly ? ['disabled' => true] : []) ?>
      <?= Form::select('detected_by', 'Detected by', Vocabulary::DETECTED_BY, $d['detected_by'] ?? '', $readonly ? ['disabled' => true] : []) ?>
      <?= Form::select('referral_source', 'Referral source', Vocabulary::REFERRAL_SOURCE, $d['referral_source'] ?? '', $readonly ? ['disabled' => true] : []) ?>
      <?= Form::date('referral_date', 'Referral date', $d['referral_date'] ?? '', $readonly ? ['disabled' => true] : []) ?>
      <?= Form::date('referral_received_date', 'Referral received date', $d['referral_received_date'] ?? '', $readonly ? ['disabled' => true] : []) ?>
      <?= Form::date('first_appointment_date', 'First specialist appointment', $d['first_appointment_date'] ?? '', $readonly ? ['disabled' => true] : []) ?>
    </div>

    <div style="height:12px"></div>
    <?= Form::textarea('notes', 'Notes', $d['notes'] ?? '', $readonly ? ['disabled' => true] : []) ?>

    <?php if (!$readonly): ?>
      <div class="form-actions">
        <button type="submit" class="button primary">Save detection record</button>
      </div>
    <?php endif; ?>
  </form>

  <?php
  // Timeline is anchored on the detection date; each step shows elapsed days.
  $anchor = $d['date_detected'] ?? null;
  $steps  = [
      ['1', 'Lesion first detected', 'Patient or provider identifies a suspicious oral lesion', $d['date_detected'] ?? null],
      ['2', 'Referral generated', Support::show($d['referral_source'] ?? null, 'Source not recorded'), $d['referral_date'] ?? null],
      ['3', 'Referral received', 'Registry opens the diagnostic pathway', $d['referral_received_date'] ?? null],
      ['4', 'First specialist appointment', 'Clinical assessment and biopsy decision', $d['first_appointment_date'] ?? null],
  ];

  $waitDays = Support::daysBetween($d['referral_received_date'] ?? null, $d['first_appointment_date'] ?? null);
  $target   = Vocabulary::QUALITY_TARGETS['referral_to_consult'][1];
  ?>
  <div class="card">
    <div class="card-header">
      <div><h3>Access Timeline</h3><p>Days elapsed from first detection.</p></div>
      <span class="<?= Support::e(Support::intervalBadge($waitDays === null ? null : (float) $waitDays, (float) $target)) ?>">
        <?= $waitDays === null ? 'Incomplete' : "Referral → consult: {$waitDays}d" ?>
      </span>
    </div>
    <div class="card-body timeline">
      <?php foreach ($steps as [$number, $heading, $subtitle, $date]): ?>
        <div class="timeline-item">
          <div class="dot"><?= Support::e($number) ?></div>
          <div>
            <h4><?= Support::e($heading) ?></h4>
            <span><?= Support::show($subtitle) ?> · <?= Support::date($date, 'date not recorded') ?></span>
          </div>
          <strong>
            <?php
            $elapsed = Support::daysBetween($anchor, $date);
            echo $elapsed === null ? '—' : 'Day ' . $elapsed;
            ?>
          </strong>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php endif; ?>
