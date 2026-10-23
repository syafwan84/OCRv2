/**
 * Port of src/View.php. A view is a module under src/views/ that mirrors the
 * PHP template at the same path (views/overview.php -> views/overview.ts) and
 * default-exports an async function from its data to Raw HTML.
 */

import { views } from '../views/registry';
import { Raw } from './Html';

export type ViewData = Record<string, any>;
export type ViewFn = (data: ViewData) => Promise<Raw> | Raw;

async function output(view: string, data: ViewData): Promise<Raw> {
  const fn = views[view];
  if (!fn) {
    throw new Error(`View not found: ${view}`);
  }
  return fn(data);
}

export const View = {
  /** Rendered inside the layout chrome (sidebar + topbar). */
  async render(view: string, data: ViewData = {}): Promise<Raw> {
    const content = await output(view, data);
    return output('layout', { ...data, content, page: data.page ?? view });
  },

  /** Rendered standalone — used by the login screen. */
  async renderBare(view: string, data: ViewData = {}): Promise<Raw> {
    return output(view, data);
  },

  /** Render a partial; interpolate the result: ${await View.partial(...)}. */
  async partial(view: string, data: ViewData = {}): Promise<Raw> {
    return output(view, data);
  },
};
