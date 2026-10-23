// Port of views/admin/users.php

/** @var users */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Form } from '../../lib/Form';
import { date, empty, intval, strtotime, time } from '../../lib/Php';
import { Support } from '../../lib/Support';

export default async function view(d: ViewData): Promise<Raw> {
  const users: Array<Record<string, any>> = d.users;

  const currentUserId = Auth.user()?.id ?? 0;

  const first = users[0] ?? { username: '', full_name: '', role: 'viewer' };

  return html`
<div class="page-title">
  <div>
    <h2>User Accounts</h2>
    <p>Three roles: <strong>admin</strong> manages users and may delete patients, <strong>clinician</strong> creates and edits clinical records, <strong>viewer</strong> has read-only access.</p>
  </div>
</div>

<div class="split">
  <div class="card">
    <div class="card-header"><div><h3>Accounts</h3><p>${users.length} user(s).</p></div></div>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Username</th><th>Full name</th><th>Role</th><th>Status</th><th>Created</th><th></th></tr></thead>
        <tbody>
          ${users.map((user) => {
            const locked = !empty(user.locked_until) && (strtotime(user.locked_until) ?? 0) > time();
            return html`
            <tr>
              <td><strong>${user.username}</strong></td>
              <td>${user.full_name}</td>
              <td>
                <span class="badge ${user.role === 'admin' ? 'purple' : (user.role === 'clinician' ? 'teal' : '')}">
                  ${user.role}
                </span>
              </td>
              <td>
                ${locked ? html`
                  <span class="badge red">Locked until ${date('H:i', strtotime(user.locked_until) ?? 0)}</span>
                ` : html`
                  <span class="badge green">Active</span>
                `}
              </td>
              <td>${Support.date(user.created_at)}</td>
              <td>
                ${intval(user.id) !== currentUserId ? html`
                  <form method="post" action="${Support.url('users', { action: 'delete' })}">
                    ${Csrf.field()}
                    <input type="hidden" name="id" value="${intval(user.id)}">
                    <button type="submit" class="button small danger"
                            data-confirm="Delete the account '${user.username}'?">Delete</button>
                  </form>
                ` : html`
                  <span class="badge blue">You</span>
                `}
              </td>
            </tr>
          `;
          })}
        </tbody>
      </table>
    </div>
  </div>

  <div class="card pad">
    <h3>Create Account</h3>
    <p>Passwords must be at least 8 characters and are stored as bcrypt hashes.</p>
    <div style="height:14px"></div>

    <form method="post" action="${Support.url('users', { action: 'save' })}">
      ${Csrf.field()}
      ${Form.text('username', 'Username *', '', { required: true, autocomplete: 'off' })}
      ${Form.text('full_name', 'Full name *', '', { required: true })}
      ${Form.select('role', 'Role *', Auth.ROLES, 'viewer', { required: true })}
      ${Form.password('password', 'Password *', { required: true, minlength: 8, autocomplete: 'new-password' })}
      <div class="form-actions"><button type="submit" class="button primary">Create user</button></div>
    </form>

    <div style="height:20px"></div>
    <h3>Reset a Password</h3>
    <p>Setting a new password also clears any active lockout.</p>
    <div style="height:14px"></div>

    <form method="post" action="${Support.url('users', { action: 'save' })}">
      ${Csrf.field()}
      <div class="field">
        <label for="reset_id">Account</label>
        <select id="reset_id" name="id" class="input" required
                onchange="const o = this.selectedOptions[0];
                          this.form.username.value = o.dataset.username;
                          this.form.full_name.value = o.dataset.fullname;
                          this.form.role.value = o.dataset.role;">
          ${users.map((user) => html`
            <option value="${intval(user.id)}"
                    data-username="${user.username}"
                    data-fullname="${user.full_name}"
                    data-role="${user.role}">
              ${user.username} — ${user.full_name}
            </option>
          `)}
        </select>
      </div>

      ${Form.text('username', 'Username', first.username, { required: true })}
      ${Form.text('full_name', 'Full name', first.full_name, { required: true })}
      ${Form.select('role', 'Role', Auth.ROLES, first.role, { required: true })}
      ${Form.password('password', 'New password (min 8 chars)', { minlength: 8, autocomplete: 'new-password' })}

      <div class="form-actions"><button type="submit" class="button">Update account</button></div>
    </form>
  </div>
</div>
`;
}
