// One clock ticking every second, shared by every widget refresh indicator.
// It only runs while at least one component listens to it.
const tickInterval = 1_000;

const listeners = new Set<() => void>();
let now = Date.now();
let intervalId: ReturnType<typeof setInterval> | null = null;

const tick = (): void => {
  now = Date.now();
  listeners.forEach((listener) => {
    listener();
  });
};

export const subscribeToClock = (listener: () => void): (() => void) => {
  listeners.add(listener);

  if (!intervalId) {
    now = Date.now();
    intervalId = setInterval(tick, tickInterval);
  }

  return () => {
    listeners.delete(listener);

    if (listeners.size === 0 && intervalId) {
      clearInterval(intervalId);
      intervalId = null;
    }
  };
};

export const getClockTime = (): number => now;
