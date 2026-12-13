import FormButtons from '../../shared/Form/FormButtons';
import { labelAdd, labelCancel } from '../../shared/translatedLabels';
import {
  closeAddModalAtom,
  isCommentFormDirtyAtom,
  isDiscardConfirmationOpenAtom
} from '../atoms';

const atoms = {
  closeModalAtom: closeAddModalAtom,
  isDirtyAtom: isCommentFormDirtyAtom,
  isDiscardConfirmationOpenAtom
};
const labels = { cancel: labelCancel, submit: labelAdd };
const testIds = { cancel: 'cancel-comment', submit: 'submit-comment' };

const Buttons = (): JSX.Element => (
  <FormButtons atoms={atoms} labels={labels} testIds={testIds} />
);

export default Buttons;
