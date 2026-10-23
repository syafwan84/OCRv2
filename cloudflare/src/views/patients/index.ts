// Port of views/patients/index.php

/** @var rows @var total @var pageNumber @var perPage @var filters */

import type { ViewData } from '../../lib/View';
import { html, raw, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { PatientRepository } from '../../lib/PatientRepository';
import { elvis, empty, intval } from '../../lib/Php';
import { Support } from '../../lib/Support';

export default async function view(d: ViewData): Promise<Raw> {
  const rows: Array<Record<string, any>> = d.rows;
  const total: number = intval(d.total);
  const pageNumber: number = intval(d.pageNumber);
  const perPage: number = intval(d.perPage);
  const filters: Record<string, string> = d.filters ?? {};

  const sorts = PatientRepository.SORTS as Record<string, readonly [string, string]>;
  const hasFilters = Object.keys(filters).length > 0;

  const lastPage = Math.max(1, Math.ceil(total / perPage));
  const currentSort = Object.prototype.hasOwnProperty.call(sorts, filters.sort ?? '')
    ? filters.sort
    : PatientRepository.DEFAULT_SORT;

  // Filters to carry through the sort form (everything except sort itself).
  const carry = Object.fromEntries(Object.entries(filters).filter(([key]) => key !== 'sort'));

  const link = (target: number): string => Support.url('patients', { ...filters, p: target });

  const stageCell = (row: Record<string, any>): Raw => {
    const tnm = (String(row.ct_category ?? '') + String(row.cn_category ?? '') + String(row.cm_category ?? '')).trim();
    if (!empty(row.clinical_stage)) {
      return html`${tnm !== '' ? `${tnm} / ${row.clinical_stage}` : row.clinical_stage}`;
    }
    return raw('<span class="badge yellow">Pending</span>');
  };

  const pagination = (): Raw[] => {
    const out: Raw[] = [];
    for (let i = 1; i <= lastPage; i++) {
      if (i === 1 || i === lastPage || Math.abs(i - pageNumber) <= 2) {
        out.push(i === pageNumber
          ? html`
              <span class="current">${i}</span>
            `
          : html`
              <a href="${link(i)}">${i}</a>
            `);
      } else if (Math.abs(i - pageNumber) === 3) {
        out.push(html`
            <span class="gap">…</span>
          `);
      }
    }
    return out;
  };

  return html`
<div class="page-title">
  <div>
    <h2>Patient Registry</h2>
    <p>Master registry with demographics, risk factors, lesion details, stage, treatment status and outcome status.</p>
  </div>
  ${Auth.canEdit() ? html`
    <a class="button primary" href="${Support.url('patients', { action: 'new' })}">Add New Patient</a>
  ` : ''}
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h3>Registry List</h3>
      <p>
        ${hasFilters ? html`
          Filtered view — ${total} matching record${total === 1 ? '' : 's'}.
          <a class="linkish" href="${Support.url('patients')}">Clear filters</a>
        ` : html`
          Searchable patient table for clinical and research use.
        `}
      </p>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
      <form method="get" action="index.php" style="display:flex; align-items:center; gap:8px">
        <input type="hidden" name="page" value="patients">
        ${Object.entries(carry).map(([key, value]) => html`
          <input type="hidden" name="${key}" value="${value}">
        `)}
        <label for="sort" style="font-size:12px; font-weight:800; color:var(--muted); text-transform:uppercase; letter-spacing:0.06em">Sort</label>
        <select id="sort" name="sort" class="select" onchange="this.form.submit()">
          ${Object.entries(sorts).map(([key, [label]]) => html`
            <option value="${key}" ${currentSort === key ? 'selected' : ''}>
              ${label}
            </option>
          `)}
        </select>
        <noscript><button type="submit" class="button small">Apply</button></noscript>
      </form>
      <span class="badge blue">${total} total records</span>
    </div>
  </div>

  ${rows.length === 0 ? html`
    <div class="empty-state">
      <strong>No patients match this view</strong>
      ${hasFilters ? 'Try clearing the search or filters.' : 'Add the first patient to begin.'}
    </div>
  ` : html`
    <div class="card-body table-wrap" style="padding-bottom:0">
      <table>
        <thead>
          <tr>
            <th>MRN</th><th>Name</th><th>Age/Sex</th><th>IC/Passport</th>
            <th>Ethnicity</th><th>Risk factors</th><th>Primary site</th>
            <th>Stage</th><th>Status</th><th>Last seen</th><th></th>
          </tr>
        </thead>
        <tbody>
          ${rows.map((row) => html`
            <tr>
              <td>
                <a class="linkish" href="${Support.url('summary', { patient_id: row.id })}">
                  ${row.mrn}
                </a>
              </td>
              <td>${row.name}</td>
              <td>${Support.show(row.age, '?')}/${elvis(String(row.sex ?? '').slice(0, 1), '?')}</td>
              <td>${Support.show(row.ic_passport)}</td>
              <td>${Support.show(row.ethnicity)}</td>
              <td>${!empty(row.risk_factors) ? (row.risk_factors as string[]).join(', ') : '—'}</td>
              <td>${Support.show(row.lesion_site)}</td>
              <td>
                ${stageCell(row)}
              </td>
              <td><span class="badge ${Support.statusColour(row.care_status)}">${row.care_status}</span></td>
              <td>${Support.date(row.last_seen ?? null)}</td>
              <td>
                <div class="row-actions">
                  ${Auth.canEdit() ? html`
                    <a class="button small ghost" href="${Support.url('patients', { action: 'edit', id: row.id })}">Edit</a>
                  ` : ''}
                </div>
              </td>
            </tr>
          `)}
        </tbody>
      </table>
    </div>

    ${lastPage > 1 ? html`
      <div class="pagination">
        ${pageNumber > 1 ? html`
          <a href="${link(pageNumber - 1)}">Prev</a>
        ` : ''}

        ${pagination()}

        ${pageNumber < lastPage ? html`
          <a href="${link(pageNumber + 1)}">Next</a>
        ` : ''}
      </div>
    ` : ''}
  `}
</div>
`;
}
