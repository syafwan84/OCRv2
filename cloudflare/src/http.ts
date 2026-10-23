/**
 * PHP ends a request with header('Location: …'); exit; or http_response_code()
 * followed by exit('message'). Here those become a thrown HttpExit carrying the
 * finished Response, caught by the front controller in index.ts.
 */

export class HttpExit extends Error {
  constructor(public readonly response: Response) {
    super('HttpExit');
  }
}

/** header('Location: …'); exit; */
export function redirect(location: string): never {
  throw new HttpExit(new Response(null, { status: 302, headers: { Location: location } }));
}

/** http_response_code($status); exit($message); */
export function abort(status: number, message: string): never {
  throw new HttpExit(
    new Response(message, { status, headers: { 'Content-Type': 'text/plain; charset=utf-8' } })
  );
}

/** Finish with an arbitrary response (CSV downloads, etc.). */
export function send(response: Response): never {
  throw new HttpExit(response);
}
