/**
 * Port of public/index.php — the front controller. Every request enters here:
 *   index.php?page=<page>[&action=<action>][&id=…]
 *
 * Static files (assets/app.css, assets/app.js) are served by Workers Static
 * Assets before this code runs; everything else is routed below exactly as in
 * the PHP app.
 */

import { $_GET, $_POST, $_SESSION, ctx, parsePhpForm, runWithContext, type RequestContext } from './context';
import { HttpExit, abort, redirect } from './http';
import { Actions } from './lib/Actions';
import { Audit } from './lib/Audit';
import { Auth } from './lib/Auth';
import { Csrf } from './lib/Csrf';
import { Database } from './lib/Database';
import { Flash } from './lib/Flash';
import type { Raw } from './lib/Html';
import { PatientRepository } from './lib/PatientRepository';
import { ucfirst } from './lib/Php';
import { sessionStart, sessionWriteClose } from './lib/Session';
import { Support } from './lib/Support';
import { View } from './lib/View';

const str = (v: unknown): string => (typeof v === 'string' ? v : '');

async function handle(): Promise<Raw> {
  const { method } = ctx();
  const get = $_GET();

  const page = str(get.page ?? 'overview');
  const action = str(get.action);
  const isPost = method === 'POST';

  // -------------------------------------------------------------- login/logout

  if (page === 'login') {
    if (Auth.check()) {
      redirect(Support.url('overview'));
    }

    let error: string | null = null;
    if (isPost) {
      Csrf.verify();
      error = await Auth.attempt(str($_POST().username).trim(), str($_POST().password));

      if (error === null) {
        redirect(Support.url('overview'));
      }
    }

    return View.renderBare('auth/login', {
      error,
      username: str($_POST().username),
      // Only offer the demo credentials hint while the seeded demo users exist.
      showDemoHint: Number(await Database.value("SELECT COUNT(*) FROM users WHERE username IN ('clinician','viewer')")) > 0,
    });
  }

  if (page === 'logout') {
    if (isPost) {
      Csrf.verify();
      await Audit.record('logout', 'user', Auth.user()?.id ?? null);
      Auth.logout();
    }
    redirect(Support.url('login'));
  }

  Auth.requireLogin();

  // ------------------------------------------------------------------ filters

  const filters: Record<string, string> = {};
  for (const key of ['q', 'year', 'site', 'stage', 'sort']) {
    const value = str(get[key]).trim();
    if (value !== '') {
      filters[key] = value;
    }
  }

  // Metrics only understand year/site/stage; the query and sort are list-only.
  const { q: _q, sort: _sort, ...metricFilters } = filters;

  // ------------------------------------------------------------- POST actions

  if (isPost) {
    Csrf.verify();
    Auth.requireEdit();

    switch (`${page}:${action}`) {
      case 'patients:save':         await Actions.savePatient(); break;
      case 'patients:delete':       await Actions.deletePatient(); break;
      case 'detection:save':        await Actions.savePhase('detection'); break;
      case 'diagnosis:save':        await Actions.savePhase('diagnosis'); break;
      case 'staging:save':          await Actions.savePhase('staging'); break;
      case 'treatment:save':        await Actions.savePhase('treatment_plan'); break;
      case 'surgery:save':          await Actions.savePhase('surgery'); break;
      case 'adjuvant:save':         await Actions.savePhase('adjuvant'); break;
      case 'outcomes:save':         await Actions.savePhase('outcomes'); break;
      case 'rehab:save':            await Actions.saveRehab(); break;
      case 'rehab:save-anthro':     await Actions.saveAnthropometry(); break;
      case 'survivorship:generate': await Actions.generateFollowups(); break;
      case 'survivorship:save':     await Actions.saveFollowup(); break;
      case 'recurrence:add':        await Actions.addRecurrence(); break;
      case 'recurrence:delete':     await Actions.deleteRecurrence(); break;
      case 'users:save':            await Actions.saveUser(); break;
      case 'users:delete':          await Actions.deleteUser(); break;
      default:                      abort(400, '400 — Unknown action.');
    }
  }

  // --------------------------------------------------------------- CSV export

  if (page === 'export') {
    await Actions.exportCsv(metricFilters);
  }

  /**
   * The Patient Care pages all operate on one selected patient. The selection
   * is made in the Patient Registry and remembered in the session, so moving
   * between phases keeps the same person without re-passing the id on every link.
   */
  const session = $_SESSION();
  const selectedId = Support.intOrNull(get.patient_id);
  if (selectedId !== null && (await PatientRepository.find(selectedId)) !== null) {
    session.active_patient_id = selectedId;
  }
  const activePatientId = (session.active_patient_id as number | undefined) ?? null;

  /**
   * Resolve the active patient for a Patient Care page. Returns null when none
   * has been selected yet — the page then prompts the user to pick one from the
   * registry rather than silently defaulting to an arbitrary record.
   */
  const resolvePatient = async () => (activePatientId === null ? null : PatientRepository.findFull(activePatientId));

  const shared = { filters, page };

  // ------------------------------------------------------------------ routing

  switch (page) {
    case 'overview':
      return View.render('overview', { ...shared, title: 'Overview Dashboard', metricFilters });

    case 'quality':
      return View.render('quality', { ...shared, title: 'MSQH Quality Board', metricFilters });

    case 'research':
      return View.render('research', { ...shared, title: 'Research & Forecasting', metricFilters });

    case 'patients': {
      if (action === 'new' || action === 'edit') {
        Auth.requireEdit();
        const patient = action === 'edit'
          ? await PatientRepository.findFull(Support.intOrNull(get.id) ?? 0)
          : null;

        if (action === 'edit' && patient === null) {
          Flash.error('Patient not found.');
          redirect(Support.url('patients'));
        }

        return View.render('patients/form', {
          ...shared,
          title: patient ? 'Edit Patient' : 'New Patient',
          patient,
        });
      }

      if (action === 'show') {
        // The patient summary now lives in Patient Care; keep old links working.
        redirect(Support.url('summary', { patient_id: Support.intOrNull(get.id) ?? 0 }));
      }

      const pageNumber = Math.max(1, Support.intOrNull(get.p) ?? 1);
      const [rows, total] = await PatientRepository.search(filters, pageNumber, 25);

      return View.render('patients/index', {
        ...shared,
        title: 'Patient Registry',
        rows,
        total,
        pageNumber,
        perPage: 25,
      });
    }

    case 'summary':
    case 'detection':
    case 'diagnosis':
    case 'staging':
    case 'treatment':
    case 'surgery':
    case 'adjuvant':
    case 'rehab':
    case 'survivorship':
    case 'recurrence':
    case 'outcomes': {
      const titles: Record<string, string> = { summary: 'Patient Summary' };
      return View.render(`phases/${page}`, {
        ...shared,
        title: titles[page] ?? ucfirst(page),
        patient: await resolvePatient(),
        patients: await PatientRepository.pickerList(),
        metricFilters,
      });
    }

    case 'users':
      Auth.requireAdmin();
      return View.render('admin/users', {
        ...shared,
        title: 'User Accounts',
        users: await Database.all('SELECT id, username, full_name, role, locked_until, created_at FROM users ORDER BY role, username'),
      });

    case 'audit':
      Auth.requireAdmin();
      return View.render('admin/audit', {
        ...shared,
        title: 'Audit Trail',
        entries: await Audit.recent(100),
      });

    default:
      ctx().cache.set('status', 404);
      return View.render('errors/404', { ...shared, title: 'Not Found' });
  }
}

const SECURITY_HEADERS: Record<string, string> = {
  'X-Content-Type-Options': 'nosniff',
  'X-Frame-Options': 'DENY',
  'Referrer-Policy': 'same-origin',
};

export default {
  async fetch(request: Request, env: Env): Promise<Response> {
    const url = new URL(request.url);

    // The PHP app lives at /index.php; treat the bare root the same way.
    if (url.pathname !== '/' && url.pathname !== '/index.php') {
      return new Response('404 — Not found.', { status: 404 });
    }

    const c: RequestContext = {
      env,
      request,
      url,
      method: request.method,
      get: parsePhpForm(url.searchParams.entries()),
      post: {},
      session: {},
      sessionId: null,
      sessionDestroyed: false,
      sessionRegenerated: false,
      remoteAddr: request.headers.get('CF-Connecting-IP'),
      headers: new Headers(SECURITY_HEADERS),
      cache: new Map(),
    };

    if (request.method === 'POST') {
      const type = request.headers.get('Content-Type') ?? '';
      if (type.includes('application/x-www-form-urlencoded') || type.includes('multipart/form-data')) {
        const form = await request.formData();
        const entries: Array<[string, string]> = [];
        form.forEach((value, key) => {
          if (typeof value === 'string') entries.push([key, value]);
        });
        c.post = parsePhpForm(entries);
      }
    }

    return runWithContext(c, async () => {
      await sessionStart(c);
      Auth.boot();

      let response: Response;
      try {
        const body = await handle();
        response = new Response(body.value, {
          status: (c.cache.get('status') as number | undefined) ?? 200,
          headers: { 'Content-Type': 'text/html; charset=utf-8' },
        });
      } catch (e) {
        if (e instanceof HttpExit) {
          response = e.response;
        } else {
          console.error(e);
          response = new Response('500 — Something went wrong. The error has been logged.', {
            status: 500,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' },
          });
        }
      }

      await sessionWriteClose(c);

      const out = new Response(response.body, response);
      c.headers.forEach((value, key) => {
        if (key.toLowerCase() !== 'set-cookie') {
          out.headers.set(key, value);
        }
      });
      for (const cookie of c.headers.getSetCookie()) {
        out.headers.append('Set-Cookie', cookie);
      }
      // Pages carry per-user data and CSRF tokens: never cache them.
      out.headers.set('Cache-Control', 'no-store');
      return out;
    });
  },
} satisfies ExportedHandler<Env>;
