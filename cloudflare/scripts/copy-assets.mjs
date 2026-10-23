// Copy the PHP app's static assets so the stylesheet and script stay
// single-sourced in the trunk (public/assets). Run before dev and deploy.
import { cpSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const from = resolve(here, '../../public/assets');
const to   = resolve(here, '../public/assets');

rmSync(to, { recursive: true, force: true });
mkdirSync(to, { recursive: true });
cpSync(from, to, { recursive: true });
console.log(`Copied ${from} -> ${to}`);
