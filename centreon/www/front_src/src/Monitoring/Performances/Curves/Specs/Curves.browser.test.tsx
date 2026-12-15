import Actions from './Curves.Actions';
import Form from './Curves.Form';
import Listing from './Curves.Listing';
import Permissions from './Curves.Permissions';

describe('Curves: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Form();
  Actions();
  Permissions();
});
