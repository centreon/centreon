import FormModal from '../../shared/Form/FormModal';
import {
  closeAddModalAtom,
  isAddModalOpenAtom,
  isDiscardConfirmationOpenAtom,
  isDowntimeFormDirtyAtom
} from '../atoms';
import {
  labelDiscardChangesDescription,
  labelDiscardChangesTitle,
  labelNewDowntime
} from '../translatedLabels';
import AddDowntimeForm from './AddDowntimeForm';

const atoms = {
  closeModalAtom: closeAddModalAtom,
  isDirtyAtom: isDowntimeFormDirtyAtom,
  isDiscardConfirmationOpenAtom,
  isOpenAtom: isAddModalOpenAtom
};
const labels = {
  discardDescription: labelDiscardChangesDescription,
  discardTitle: labelDiscardChangesTitle,
  title: labelNewDowntime
};

// The large modal size of the design system: the form has three sections.
const AddDowntimeModal = (): JSX.Element => (
  <FormModal atoms={atoms} labels={labels} size="large">
    <AddDowntimeForm />
  </FormModal>
);

export default AddDowntimeModal;
