import FormButtons from '../../shared/Form/FormButtons';
import { labelCancel } from '../../shared/translatedLabels';
import {
  closeAddModalAtom,
  isDiscardConfirmationOpenAtom,
  isDowntimeFormDirtyAtom
} from '../atoms';
import { labelSchedule } from '../translatedLabels';

const atoms = {
  closeModalAtom: closeAddModalAtom,
  isDirtyAtom: isDowntimeFormDirtyAtom,
  isDiscardConfirmationOpenAtom
};
const labels = { cancel: labelCancel, submit: labelSchedule };
const testIds = { cancel: 'cancel-downtime-form', submit: 'submit-downtime' };

// The form opens filled in, and a deep link may name its resource already: it
// can be sent as it opens.
const Buttons = (): JSX.Element => (
  <FormButtons
    atoms={atoms}
    labels={labels}
    requiresChange={false}
    testIds={testIds}
  />
);

export default Buttons;
