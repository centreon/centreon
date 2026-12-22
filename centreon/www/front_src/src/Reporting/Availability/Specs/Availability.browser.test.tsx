import Groups from './Availability.Groups';
import Hosts from './Availability.Hosts';
import Period from './Availability.Period';
import Services from './Availability.Services';
import Types from './Availability.Types';

describe('Reporting > Availability: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Types();
  Hosts();
  Services();
  Groups();
  Period();
});
