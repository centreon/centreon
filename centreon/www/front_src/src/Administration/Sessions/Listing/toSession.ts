import type { Session } from '../models';

// The listing hands its rows back untyped: they are the sessions it was given.
export const toSession = (row: object): Session => row as unknown as Session;
