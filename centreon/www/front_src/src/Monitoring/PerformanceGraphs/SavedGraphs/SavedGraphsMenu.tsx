import BookmarksOutlinedIcon from '@mui/icons-material/BookmarksOutlined';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import {
  IconButton,
  List,
  ListItem,
  ListItemButton,
  ListItemText,
  Popover,
  Typography
} from '@mui/material';

import { Method, useMutationQuery, useSnackbar } from '@centreon/ui';
import { Button, Modal } from '@centreon/ui/components';

import { useAtom, useSetAtom } from 'jotai';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getSavedGraphEndpoint,
  performanceBaseEndpoint
} from '../api/endpoints';
import { currentSavedGraphAtom, isSavedGraphCompleteAtom } from '../atoms';
import type { SavedGraph } from '../models';
import { findRelativePeriod } from '../period';
import {
  labelCancel,
  labelCustomPeriod,
  labelDelete,
  labelDeleteSavedGraph,
  labelDeleteSavedGraphDescription,
  labelMetricCount,
  labelNoSavedGraph,
  labelSavedGraphDeleted,
  labelSavedGraphs
} from '../translatedLabels';
import useOpenSavedGraph from './useOpenSavedGraph';
import useSavedGraphs from './useSavedGraphs';

/**
 * The "Saved graphs" button of the page header and its popover listing the user's graphs, to open or delete them
 * (after a confirmation). A popover with a list rather than a menu: each graph has two actions, both reachable with
 * the keyboard. Deleting the graph on display detaches the chart from it, so that "Save" creates a new one.
 */
const SavedGraphsMenu = (): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const { savedGraphs, refresh } = useSavedGraphs();
  const openSavedGraph = useOpenSavedGraph();
  const [currentSavedGraph, setCurrentSavedGraph] = useAtom(
    currentSavedGraphAtom
  );
  const setIsSavedGraphComplete = useSetAtom(isSavedGraphCompleteAtom);
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const [graphToDelete, setGraphToDelete] = useState<SavedGraph | null>(null);

  const remove = useMutationQuery<object, { id: number }>({
    baseEndpoint: performanceBaseEndpoint,
    getEndpoint: (meta) => getSavedGraphEndpoint(meta.id),
    method: Method.DELETE,
    onSuccess: (_data, variables) => {
      if (currentSavedGraph?.id === variables._meta?.id) {
        setCurrentSavedGraph(null);
        setIsSavedGraphComplete(true);
      }
      refresh();
      showSuccessMessage(t(labelSavedGraphDeleted));
    }
  });

  // the second line of a graph: how many metrics, and over which period
  const describe = ({ metricIds, period: saved }: SavedGraph): string => {
    const period = findRelativePeriod(
      saved?.kind === 'relative' ? saved.id : null
    );
    const count = t(labelMetricCount, { count: metricIds.length });

    if (saved?.kind === 'range') {
      return `${count} · ${t(labelCustomPeriod)}`;
    }

    return period ? `${count} · ${t(period.largeName)}` : count;
  };

  return (
    <>
      <Button
        aria-expanded={Boolean(anchor)}
        aria-haspopup="dialog"
        icon={<BookmarksOutlinedIcon />}
        iconVariant="start"
        onClick={(event): void => setAnchor(event.currentTarget)}
        size="small"
        variant="secondary"
      >
        {`${t(labelSavedGraphs)} (${savedGraphs.length})`}
      </Button>
      <Popover
        anchorEl={anchor}
        anchorOrigin={{ horizontal: 'right', vertical: 'bottom' }}
        onClose={(): void => setAnchor(null)}
        open={Boolean(anchor)}
        slotProps={{ paper: { className: 'mt-1 w-[380px] max-h-[60vh]' } }}
        transformOrigin={{ horizontal: 'right', vertical: 'top' }}
      >
        {savedGraphs.length === 0 ? (
          <Typography className="p-4" color="text.secondary" variant="body2">
            {t(labelNoSavedGraph)}
          </Typography>
        ) : (
          <List aria-label={t(labelSavedGraphs)} dense>
            {savedGraphs.map((graph) => (
              <ListItem
                disablePadding
                key={graph.id}
                secondaryAction={
                  <IconButton
                    aria-label={`${t(labelDelete)} ${graph.name}`}
                    edge="end"
                    onClick={(): void => {
                      setAnchor(null);
                      setGraphToDelete(graph);
                    }}
                    size="small"
                  >
                    <DeleteOutlineIcon fontSize="small" />
                  </IconButton>
                }
              >
                <ListItemButton
                  onClick={(): void => {
                    setAnchor(null);
                    openSavedGraph(graph);
                  }}
                  selected={currentSavedGraph?.id === graph.id}
                >
                  <ListItemText
                    primary={graph.name}
                    secondary={describe(graph)}
                    slotProps={{
                      primary: { noWrap: true, variant: 'body2' },
                      secondary: { variant: 'caption' }
                    }}
                  />
                </ListItemButton>
              </ListItem>
            ))}
          </List>
        )}
      </Popover>
      <Modal
        onClose={(): void => setGraphToDelete(null)}
        open={Boolean(graphToDelete)}
        size="small"
      >
        <Modal.Header>{t(labelDeleteSavedGraph)}</Modal.Header>
        <Modal.Body>
          <Typography variant="body1">
            {t(labelDeleteSavedGraphDescription, {
              interpolation: { escapeValue: false },
              name: graphToDelete?.name
            })}
          </Typography>
        </Modal.Body>
        <Modal.Actions
          isDanger
          labels={{ cancel: t(labelCancel), confirm: t(labelDelete) }}
          onCancel={(): void => setGraphToDelete(null)}
          onConfirm={(): void => {
            if (graphToDelete) {
              remove.mutateAsync({ _meta: { id: graphToDelete.id } });
            }
            setGraphToDelete(null);
          }}
        />
      </Modal>
    </>
  );
};

export default SavedGraphsMenu;
