// Port of views/admin/audit.php

/** @var entries */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { date, strtotime } from '../../lib/Php';
import { Support } from '../../lib/Support';

export default async function view(d: ViewData): Promise<Raw> {
  const entries: Array<Record<string, any>> = d.entries;

  const badgeFor = (action: unknown): string => {
    switch (action) {
      case 'create': return 'badge green';
      case 'update': return 'badge blue';
      case 'delete': return 'badge red';
      case 'login':  return 'badge teal';
      case 'logout': return 'badge';
      case 'export': return 'badge purple';
      default:       return 'badge yellow';
    }
  };

  return html`
<div class="page-title">
  <div>
    <h2>Audit Trail</h2>
    <p>Append-only record of every login, create, update, delete and export. Entries are never modified or removed.</p>
  </div>
  <span class="badge purple">Last ${entries.length} entries</span>
</div>

<div class="card">
  <div class="card-header"><div><h3>Recent Activity</h3><p>Most recent first.</p></div></div>

  ${entries.length === 0 ? html`
    <div class="empty-state"><strong>No activity recorded</strong>The audit trail is empty.</div>
  ` : html`
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
          ${entries.map((entry) => {
            const badge = badgeFor(entry.action);
            return html`
            <tr>
              <td style="white-space:nowrap">${date('d M Y H:i', strtotime(entry.created_at) ?? 0)}</td>
              <td>${Support.show(entry.username, 'system')}</td>
              <td><span class="${badge}">${entry.action}</span></td>
              <td>${entry.entity}</td>
              <td>${Support.show(entry.entity_id)}</td>
              <td>${Support.show(entry.details)}</td>
              <td>${Support.show(entry.ip_address)}</td>
            </tr>
          `;
          })}
        </tbody>
      </table>
    </div>
  `}
</div>
`;
}
