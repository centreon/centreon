// The initials a user is pictured by: those of the first two words of the
// name, the first two letters of a one-word name, `?` for no name.
export const getUserInitials = (name?: string | null): string => {
  const words = (name ?? '')
    .trim()
    .split(/[\s_]+/)
    .filter(Boolean);

  if (words.length === 0) {
    return '?';
  }

  const initials =
    words.length === 1 ? words[0].slice(0, 2) : `${words[0][0]}${words[1][0]}`;

  return initials.toLocaleUpperCase();
};
