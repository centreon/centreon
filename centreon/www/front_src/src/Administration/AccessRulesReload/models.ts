export interface ConnectedUser {
  id: number;
  // Their sessions have yet to load the new rights, at their next page.
  isReloadPending: boolean;
  lastActivity: string | null;
  name: string;
  sessionsCount: number;
}
