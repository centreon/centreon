import { atom } from 'jotai';

// "Now" for the relative times, ticking while one is shown: refetching a
// listing does not move it, so the ages would freeze without it.
const nowRefreshMs = 30_000;
export const nowAtom = atom(Date.now());
nowAtom.onMount = (setNow) => {
  setNow(Date.now());
  const timer = window.setInterval(() => setNow(Date.now()), nowRefreshMs);

  return () => window.clearInterval(timer);
};
