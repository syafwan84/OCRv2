// Port of views/partials/topbar.php

/**
 * @var page
 * @var filters  Currently applied year/site/stage/q filters.
 */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Metrics } from '../../lib/Metrics';
import { empty } from '../../lib/Php';
import { Vocabulary } from '../../lib/Vocabulary';

export default async function view(d: ViewData): Promise<Raw> {
  const { page } = d;
  const filters: Record<string, string> = d.filters ?? {};

  const years = await Metrics.availableYears();

  // In PHP, availableYears() returns the years as integer array keys, so
  // `($filters['year'] ?? '') === $year` compares a string with an int and is
  // never true: the trunk never marks a year option as selected. Mirrored here.
  const yearSelected = (_year: string): boolean => false;

  return html`
<div class="topbar">
  <form class="searchbox" method="get" action="index.php" role="search">
    <input type="hidden" name="page" value="patients">
    <strong>Search</strong>
    <input type="search" name="q"
           value="${filters.q ?? ''}"
           placeholder="MRN, patient name, IC/passport, lesion site, stage, procedure…"
           aria-label="Search the registry">
  </form>

  <form class="filters" method="get" action="index.php" aria-label="Dashboard filters">
    <input type="hidden" name="page" value="${page}">
    ${!empty(filters.q) ? html`
      <input type="hidden" name="q" value="${filters.q}">
    ` : ''}

    <select class="select" name="year" aria-label="Year filter" onchange="this.form.submit()">
      <option value="">All years</option>
      ${years.map((year) => html`
        <option value="${year}" ${yearSelected(year) ? 'selected' : ''}>
          Year: ${year}
        </option>
      `)}
    </select>

    <select class="select" name="site" aria-label="Tumour site filter" onchange="this.form.submit()">
      <option value="">All tumour sites</option>
      ${Vocabulary.TUMOUR_SITES.map((site: string) => html`
        <option value="${site}" ${(filters.site ?? '') === site ? 'selected' : ''}>
          ${site}
        </option>
      `)}
    </select>

    <select class="select" name="stage" aria-label="Stage filter" onchange="this.form.submit()">
      <option value="">All stages</option>
      ${Vocabulary.STAGES.map((stage: string) => html`
        <option value="${stage}" ${(filters.stage ?? '') === stage ? 'selected' : ''}>
          Stage ${stage}
        </option>
      `)}
    </select>

    <noscript><button type="submit" class="button">Apply</button></noscript>
    <button type="button" class="button primary" onclick="window.print()">Print Board</button>
  </form>
</div>
`;
}
