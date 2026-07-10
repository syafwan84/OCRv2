<?php

/** @var array $users */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;

$currentUserId = Auth::user()['id'] ?? 0;
?>
<div class="page-title">
  <div>
    <h2>User Accounts</h2>
    <p>Three roles: <strong>admin</strong> manages users and may delete patients, <strong>clinician</strong> creates and edits clinical records, <strong>viewer</strong> has read-only access.</p>
  </div>
</div>

<div class="split">
  <div class="card">
    <div class="card-header"><div><h3>Accounts</h3><p><?= count($users) ?> user(s).</p></div></div>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Username</th><th>Full name</th><th>Role</th><th>Status</th><th>Created</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($users as $user):
              $locked = !empty($user['locked_until']) && strtotime($user['locked_until']) > time();
          ?>
            <tr>
              <td><strong><?= Support::e($user['username']) ?></strong></td>
              <td><?= Support::e($user['full_name']) ?></td>
              <td>
                <span class="badge <?= $user['role'] === 'admin' ? 'purple' : ($user['role'] === 'clinician' ? 'teal' : '') ?>">
                  <?= Support::e($user['role']) ?>
                </span>
              </td>
              <td>
                <?php if ($locked): ?>
                  <span class="badge red">Locked until <?= Support::e(date('H:i', strtotime($user['locked_until']))) ?></span>
                <?php else: ?>
                  <span class="badge green">Active</span>
                <?php endif; ?>
              </td>
              <td><?= Support::date($user['created_at']) ?></td>
              <td>
                <?php if ((int) $user['id'] !== $currentUserId): ?>
                  <form method="post" action="<?= Support::e(Support::url('users', ['action' => 'delete'])) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                    <button type="submit" class="button small danger"
                            data-confirm="Delete the account '<?= Support::e($user['username']) ?>'?">Delete</button>
                  </form>
                <?php else: ?>
                  <span class="badge blue">You</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card pad">
    <h3>Create Account</h3>
    <p>Passwords must be at least 8 characters and are stored as bcrypt hashes.</p>
    <div style="height:14px"></div>

    <form method="post" action="<?= Support::e(Support::url('users', ['action' => 'save'])) ?>">
      <?= Csrf::field() ?>
      <?= Form::text('username', 'Username *', '', ['required' => true, 'autocomplete' => 'off']) ?>
      <?= Form::text('full_name', 'Full name *', '', ['required' => true]) ?>
      <?= Form::select('role', 'Role *', Auth::ROLES, 'viewer', ['required' => true]) ?>
      <?= Form::password('password', 'Password *', ['required' => true, 'minlength' => 8, 'autocomplete' => 'new-password']) ?>
      <div class="form-actions"><button type="submit" class="button primary">Create user</button></div>
    </form>

    <div style="height:20px"></div>
    <h3>Reset a Password</h3>
    <p>Setting a new password also clears any active lockout.</p>
    <div style="height:14px"></div>

    <form method="post" action="<?= Support::e(Support::url('users', ['action' => 'save'])) ?>">
      <?= Csrf::field() ?>
      <div class="field">
        <label for="reset_id">Account</label>
        <select id="reset_id" name="id" class="input" required
                onchange="const o = this.selectedOptions[0];
                          this.form.username.value = o.dataset.username;
                          this.form.full_name.value = o.dataset.fullname;
                          this.form.role.value = o.dataset.role;">
          <?php foreach ($users as $user): ?>
            <option value="<?= (int) $user['id'] ?>"
                    data-username="<?= Support::e($user['username']) ?>"
                    data-fullname="<?= Support::e($user['full_name']) ?>"
                    data-role="<?= Support::e($user['role']) ?>">
              <?= Support::e($user['username']) ?> — <?= Support::e($user['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <?php $first = $users[0] ?? ['username' => '', 'full_name' => '', 'role' => 'viewer']; ?>
      <?= Form::text('username', 'Username', $first['username'], ['required' => true]) ?>
      <?= Form::text('full_name', 'Full name', $first['full_name'], ['required' => true]) ?>
      <?= Form::select('role', 'Role', Auth::ROLES, $first['role'], ['required' => true]) ?>
      <?= Form::password('password', 'New password (min 8 chars)', ['minlength' => 8, 'autocomplete' => 'new-password']) ?>

      <div class="form-actions"><button type="submit" class="button">Update account</button></div>
    </form>
  </div>
</div>
