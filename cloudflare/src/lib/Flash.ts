/**
 * Port of src/Flash.php — one-shot messages carried across a redirect.
 */

import { $_SESSION } from '../context';

export interface FlashMessage {
  type: string;
  message: string;
}

export const Flash = {
  add(type: string, message: string): void {
    const session = $_SESSION();
    const list = (session.flash as FlashMessage[] | undefined) ?? [];
    list.push({ type, message });
    session.flash = list;
  },

  success(message: string): void {
    Flash.add('success', message);
  },

  error(message: string): void {
    Flash.add('error', message);
  },

  take(): FlashMessage[] {
    const session = $_SESSION();
    const messages = (session.flash as FlashMessage[] | undefined) ?? [];
    delete session.flash;
    return messages;
  },
};
