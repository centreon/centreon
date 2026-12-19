import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { useCallback, useEffect, useState } from 'react';

import { dataEndpoint, statusHistoryEndpoint } from '../api/endpoints';
import { getNextAdmittedCount } from './models';

/** Waited for once every graph has answered, for the charts to measure their container and draw. */
const drawingDelayMs = 300;

/** The requests of the graphs: their series and their status bars. */
const graphQueries = {
  predicate: ({ queryKey }: { queryKey: ReadonlyArray<unknown> }): boolean =>
    queryKey[0] === dataEndpoint || queryKey[0] === statusHistoryEndpoint
};

interface PrintExport {
  /** How many graphs, in order, are let to draw while preparing: those further down wait for their turn. */
  admittedCount: number;
  cancel: () => void;
  /** How many of the graphs let in have answered, drawn or failed: the progress of the preparation. */
  drawnCount: number;
  /** From "Export" to the end of printing: every graph is to be drawn, at the width of a printed page. */
  isPreparing: boolean;
  start: () => void;
}

/**
 * "Export to PDF" through the browser's print dialog. Graphs are otherwise drawn as they scroll into view: preparing
 * lets every graph draw, printBatchSize at a time so that a host with dozens of services does not send all of its
 * requests at once, then prints once none is left to answer. Printing, or cancelling, ends the preparation.
 */
const usePrintExport = ({
  graphCount
}: {
  graphCount: number;
}): PrintExport => {
  const queryClient = useQueryClient();
  const [isPreparing, setIsPreparing] = useState(false);
  const [admittedCount, setAdmittedCount] = useState(0);
  const [drawnCount, setDrawnCount] = useState(0);
  // only read to run the effect again as the requests answer
  const fetchingCount = useIsFetching(graphQueries);

  const cancel = useCallback((): void => {
    setIsPreparing(false);
    setAdmittedCount(0);
    setDrawnCount(0);
  }, []);

  useEffect(() => {
    if (!isPreparing) {
      return undefined;
    }
    // The graphs just let in have sent their requests in effects run before this one, after the count above was
    // rendered: the client is asked for the current count.
    if (queryClient.isFetching(graphQueries) > 0) {
      return undefined;
    }
    setDrawnCount(admittedCount);
    if (admittedCount < graphCount) {
      setAdmittedCount(
        getNextAdmittedCount({ admitted: admittedCount, total: graphCount })
      );

      return undefined;
    }
    const timeout = window.setTimeout(() => window.print(), drawingDelayMs);

    return (): void => window.clearTimeout(timeout);
  }, [isPreparing, admittedCount, graphCount, fetchingCount, queryClient]);

  useEffect(() => {
    window.addEventListener('afterprint', cancel);

    return (): void => window.removeEventListener('afterprint', cancel);
  }, [cancel]);

  return {
    admittedCount,
    cancel,
    drawnCount,
    isPreparing,
    start: (): void => setIsPreparing(true)
  };
};

export default usePrintExport;
