import { useSearchParams } from 'react-router';

interface PollerOfUrl {
  // null for all of them
  pollerId: number | null;
  selectPoller: (id: number | null) => void;
}

// The poller to show the detail of. The browser goes back to all of them.
export const usePollerOfUrl = (): PollerOfUrl => {
  const [parameters, setParameters] = useSearchParams();
  const id = Number(parameters.get('poller'));

  return {
    pollerId: Number.isInteger(id) && id > 0 ? id : null,
    selectPoller: (newId) =>
      setParameters(newId === null ? {} : { poller: String(newId) })
  };
};
