// Port of views/auth/login.php

/** @var error  string|null */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Csrf } from '../../lib/Csrf';
import { Flash } from '../../lib/Flash';
import { Form } from '../../lib/Form';
import { empty } from '../../lib/Php';
import { Support } from '../../lib/Support';

export default async function view(d: ViewData): Promise<Raw> {
  const { error, username, showDemoHint } = d;

  return html`<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#f4f7fb">
  <meta name="color-scheme" content="light">
  <title>Sign in — SASMEC @ IIUM Oral Cancer Registry</title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <div class="auth-shell">
    <div class="auth-card">
      <div class="logo">OC</div>
      <h1>Oral Cancer Registry</h1>
      <p class="sub">SASMEC @ IIUM · Care Continuum Dashboard</p>

      ${Flash.take().map((flash) => html`
        <div class="flash ${flash.type}" style="margin-bottom:14px">
          ${flash.message}
        </div>
      `)}

      ${!empty(error) ? html`
        <div class="flash error" role="alert" style="margin-bottom:14px">${error}</div>
      ` : ''}

      <form method="post" action="${Support.url('login')}">
        ${Csrf.field()}
        ${Form.text('username', 'Username', username ?? '', { required: true, autofocus: true, autocomplete: 'username' })}
        ${Form.password('password', 'Password', { required: true, autocomplete: 'current-password' })}
        <button type="submit" class="button primary">Sign in</button>
      </form>

      ${!empty(showDemoHint) ? html`
        <div class="auth-hint">
          <strong>Demo accounts</strong><br>
          <code>admin</code> — full access (password shown by <code>bin/migrate.php</code>)<br>
          <code>clinician</code> / <code>clinician123</code> — create and edit records<br>
          <code>viewer</code> / <code>viewer123</code> — read-only
        </div>
      ` : ''}
    </div>
  </div>
</body>
</html>
`;
}
