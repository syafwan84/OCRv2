// Port of views/partials/sidebar.php

/** @var page */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { $_SESSION } from '../../context';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Database } from '../../lib/Database';
import { intval } from '../../lib/Php';
import { Support } from '../../lib/Support';

export default async function view(d: ViewData): Promise<Raw> {
  const { page } = d;

  // The Patient Care pages act on the patient selected in the registry, remembered
  // in the session. Load their MRN so the nav can show who is in context and carry
  // the id through every Patient Care link.
  const activeId = $_SESSION().active_patient_id ?? null;
  const active = activeId !== null
    ? await Database.one('SELECT id, mrn, name FROM patients WHERE id = ?', [activeId])
    : null;

  // Care-page links carry the active patient id; other links never do.
  const careParams: Record<string, unknown> = active ? { patient_id: intval(active.id) } : {};

  // Only the ten care-continuum phases are numbered (01–10); Summary and the
  // Executive / Patient Registry / Administration entries carry a neutral dot.
  // Each item is [key, number, label].
  const groups: Record<string, Array<[string, string, string]>> = {
    'Executive': [
      ['overview', '', 'Overview Dashboard'],
      ['quality',  '', 'MSQH Quality Board'],
      ['research', '', 'Research & Forecasting'],
    ],
    'Patient Registry': [
      ['patients', '', 'Patient Registry'],
    ],
    'Patient Care': [
      ['summary',      '',   'Summary'],
      ['detection',    '01', 'Detection & Referral'],
      ['diagnosis',    '02', 'Diagnostic Pathway'],
      ['staging',      '03', 'Staging & MDT'],
      ['treatment',    '04', 'Treatment Planning'],
      ['surgery',      '05', 'Surgery'],
      ['adjuvant',     '06', 'Adjuvant Therapy'],
      ['rehab',        '07', 'Rehabilitation'],
      ['survivorship', '08', 'Survivorship'],
      ['recurrence',   '09', 'Recurrence'],
      ['outcomes',     '10', 'Outcomes & Research'],
    ],
  };

  if (Auth.isAdmin()) {
    groups['Administration'] = [
      ['users', '', 'User Accounts'],
      ['audit', '', 'Audit Trail'],
    ];
  }

  const user = Auth.user();

  return html`
<aside class="sidebar" aria-label="Registry navigation">
  <div class="brand-block">
    <div class="logo">OC</div>
    <div>
      <h1>SASMEC @ IIUM<br>Oral Cancer Registry</h1>
      <p>Care Continuum Dashboard</p>
    </div>
  </div>

  <nav class="nav-area">
    ${Object.entries(groups).map(([groupTitle, items]) => {
      // Patient Care links carry the selected patient; all other links do not.
      const params = groupTitle === 'Patient Care' ? careParams : {};
      return html`
      <div class="nav-title">${groupTitle}</div>

      ${groupTitle === 'Patient Care' ? html`
        <div class="nav-context">
          ${active ? html`
            <span class="nav-context-label">Selected patient</span>
            <strong>${active.mrn}</strong>
            <span>${active.name}</span>
          ` : html`
            <span class="nav-context-label">No patient selected</span>
            <span>Pick one from the Patient Registry.</span>
          `}
        </div>
      ` : ''}

      ${items.map(([key, number, label]) => html`
        <a class="nav-button ${page === key ? 'active' : ''}"
           href="${Support.url(key, params)}"
           ${page === key ? html`aria-current="page"` : ''}>
          ${number !== '' ? html`
            <span class="nav-icon">${number}</span>
          ` : html`
            <span class="nav-icon dot" aria-hidden="true"></span>
          `}
          ${label}
        </a>
      `)}
    `;
    })}
  </nav>

  <div class="sidebar-user">
    <span class="user-chip">
      ${user?.full_name ?? 'Guest'} · ${Auth.role()}
    </span>
    <form method="post" action="${Support.url('logout')}">
      ${Csrf.field()}
      <button type="submit" class="button">Sign out</button>
    </form>
  </div>

  <div class="sidebar-foot">
    Registry purpose: clinical governance, MDT coordination, quality monitoring,
    survivorship management, research, teaching, and future AI prediction modelling.
  </div>
</aside>
`;
}
