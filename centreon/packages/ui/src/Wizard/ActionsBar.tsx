import { CircularProgress, Grid } from '@mui/material';

import { makeStyles } from 'tss-react/mui';

import { Button } from '../components/Button';
import type { ActionsBarProps } from './models';

const useStyles = makeStyles()((theme) => ({
  container: {
    bottom: 0,
    gap: theme.spacing(2),
    padding: theme.spacing(0.5, 3, 2),
    position: 'sticky'
  }
}));

const ActionsBar = ({
  isFirstStep,
  goToPreviousStep,
  goToNextStep,
  submit,
  disableActionButtons,
  isLastStep,
  isSubmitting,
  actionsBarLabels
}: ActionsBarProps): JSX.Element => {
  const { classes } = useStyles();

  const preventEnterKey = (keyEvent: React.KeyboardEvent): void => {
    if ((keyEvent.charCode || keyEvent.keyCode) === 13) {
      keyEvent.preventDefault();
    }
  };

  const { labelFinish, labelNext, labelPrevious } = actionsBarLabels;

  const labelNextFinish = isLastStep ? labelFinish : labelNext;

  return (
    <Grid
      alignItems="center"
      className={classes.container}
      container
      direction="row"
      justifyContent="flex-end"
    >
      <Grid>
        {!isFirstStep && (
          <Button
            aria-label={labelPrevious}
            onClick={goToPreviousStep}
            onKeyPress={preventEnterKey}
            size="small"
            variant="secondary"
          >
            {labelPrevious}
          </Button>
        )}
      </Grid>
      <Grid>
        <Button
          aria-label={labelNextFinish}
          disabled={disableActionButtons}
          icon={isSubmitting && <CircularProgress color="inherit" size={16} />}
          iconVariant={isSubmitting ? 'end' : 'none'}
          onClick={(): void => (isLastStep ? submit() : goToNextStep())}
          onKeyPress={preventEnterKey}
          size="small"
        >
          {labelNextFinish}
        </Button>
      </Grid>
    </Grid>
  );
};

export default ActionsBar;
