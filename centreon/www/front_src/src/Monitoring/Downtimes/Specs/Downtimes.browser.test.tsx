import Cancel from './Downtimes.Cancel';
import Form from './Downtimes.Form';
import Listing from './Downtimes.Listing';
import Permissions from './Downtimes.Permissions';

describe('Downtimes: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Listing();
  Permissions();
  Form();
  Cancel();
});
