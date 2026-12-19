import { atom } from 'jotai';

import type { SessionUser } from './models';

// The LDAP user whose synchronization waits for confirmation.
export const ldapSynchronizationUserAtom = atom<SessionUser | null>(null);

// The user whose logout waits for confirmation.
export const logoutUserAtom = atom<SessionUser | null>(null);
