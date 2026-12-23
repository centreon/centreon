export interface ConnectedUser {
  id: number;
  // A reload was requested that no session of the user took into account yet.
  isReloadPending: boolean;
  lastActivity: string | null;
  name: string;
  sessionsCount: number;
}
