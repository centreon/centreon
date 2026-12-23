export interface ConnectedUser {
  id: number;
  // A session of the user has yet to load the new rights, at its next request.
  isReloadPending: boolean;
  lastActivity: string | null;
  name: string;
  sessionsCount: number;
}
