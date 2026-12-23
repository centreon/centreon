import type { ConnectedUser } from '../models';

// The listing hands its rows back untyped: they are the users it was given.
export const toConnectedUser = (row: object): ConnectedUser =>
  row as unknown as ConnectedUser;
