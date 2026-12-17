import FormPanel from '../../shared/Form/FormPanel';
import {
  closeAddFormAtom,
  downtimeFormActionsAtom,
  isAddFormOpenAtom,
  isDiscardConfirmationOpenAtom,
  isDowntimeFormDirtyAtom
} from '../atoms';
import {
  labelDiscardChangesDescription,
  labelDiscardChangesTitle,
  labelNewDowntime,
  labelSchedule
} from '../translatedLabels';
import AddDowntimeForm from './AddDowntimeForm';

const atoms = {
  closeAtom: closeAddFormAtom,
  formActionsAtom: downtimeFormActionsAtom,
  isDirtyAtom: isDowntimeFormDirtyAtom,
  isDiscardConfirmationOpenAtom,
  isOpenAtom: isAddFormOpenAtom
};
const labels = {
  discardDescription: labelDiscardChangesDescription,
  discardTitle: labelDiscardChangesTitle,
  submit: labelSchedule,
  title: labelNewDowntime
};

const AddDowntimePanel = (): JSX.Element => (
  <FormPanel atoms={atoms} labels={labels} submitTestId="submit-downtime">
    <AddDowntimeForm />
  </FormPanel>
);

export default AddDowntimePanel;
