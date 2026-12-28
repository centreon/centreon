import { TabContext } from '@mui/lab';
import { Tabs as MuiTabs, Tab, type TabsProps } from '@mui/material';

import { type ReactElement, type SyntheticEvent, useState } from 'react';

interface Props {
  children: Array<ReactElement>;
  defaultTab: string;
  tabList?: TabsProps;
  tabs: Array<{
    ariaLabel?: string;
    label: string | ReactElement;
    value: string;
  }>;
}

const Tabs = ({ children, defaultTab, tabList, tabs }: Props): ReactElement => {
  const [selectedTab, setSelectedTab] = useState(defaultTab);

  const changeTab = (_: SyntheticEvent, newTab: string): void =>
    setSelectedTab(newTab);

  return (
    <TabContext value={selectedTab}>
      <MuiTabs
        classes={{ indicator: 'top-0 bottom-auto' }}
        className="w-full rounded-sm"
        onChange={changeTab}
        value={selectedTab}
        variant="fullWidth"
        {...tabList}
      >
        {tabs.map(({ value, label, ariaLabel }) => (
          <Tab
            aria-label={ariaLabel}
            className="min-h-11 font-bold text-text-primary aria-selected:bg-background-default"
            key={value}
            label={label}
            value={value}
          />
        ))}
      </MuiTabs>
      {children}
    </TabContext>
  );
};

export default Tabs;
