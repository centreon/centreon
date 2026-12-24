
INSERT INTO `acl_groups` (`acl_group_id`, `acl_group_name`, `acl_group_alias`, `acl_group_changed`, `acl_group_activate`) VALUES (1, 'ALL', 'ALL', 0, '1');
INSERT INTO `acl_group_contactgroups_relations` (`cg_cg_id`, `acl_group_id`) VALUES (3, 1);

INSERT INTO `acl_actions` (`acl_action_id`, `acl_action_name`, `acl_action_description`, `acl_action_activate`) VALUES (1, 'Simple User', 'Simple User', '1');
INSERT INTO `acl_actions_rules` (`aar_id`, `acl_action_rule_id`, `acl_action_name`) VALUES (1, 1, 'poller_stats'), (2, 1, 'top_counter'), (3, 1, 'service_acknowledgement'), (4, 1, 'service_schedule_check'), (5, 1, 'service_schedule_forced_check'), (6, 1, 'service_schedule_downtime'), (7, 1, 'service_comment'), (8, 1, 'host_acknowledgement'), (9, 1, 'host_schedule_check'), (10, 1, 'host_schedule_forced_check'), (11, 1, 'host_schedule_downtime'), (12, 1, 'host_comment'), (13, 1, 'see_check_commands'), (14, 1, 'manage_check_commands'), (15, 1, 'see_notification_commands'), (16, 1, 'manage_notification_commands'), (17, 1, 'see_discovery_commands'), (18, 1, 'manage_discovery_commands'), (19, 1, 'see_miscellaneous_commands'), (20, 1, 'manage_miscellaneous_commands');
INSERT INTO `acl_group_actions_relations` (`acl_action_id`, `acl_group_id`) VALUES (1, 1);

INSERT INTO `acl_resources` (`acl_res_id`, `acl_res_name`, `acl_res_alias`, `all_hosts`, `all_hostgroups`, `all_servicegroups`, `acl_res_activate`, `acl_res_comment`, `acl_res_status`, `changed`) VALUES (1, 'All Resources', 'All Resources', '1', '1', '1', '1', NULL, NULL, 0);
INSERT INTO `acl_res_group_relations` (`acl_res_id`, `acl_group_id`) VALUES (1, 1);

-- Menu accesses to start from: linked to no access group, they grant nothing until an administrator uses them.
INSERT INTO `acl_topology` (`acl_topo_id`, `acl_topo_name`, `acl_topo_alias`, `acl_comments`, `acl_topo_activate`) VALUES
(1, 'Basic Access', 'For every user', 'Custom views, dashboards as a viewer, and the account of the user.', '1'),
(2, 'Home Menu', 'Custom views and dashboards', 'Read and write on the whole Home menu, as an administrator of the dashboards.', '1'),
(3, 'Monitoring Menu', 'Everyday monitoring', 'Read and write on the whole Monitoring menu.', '1'),
(4, 'Reporting Menu', 'Availability reports', 'Read and write on the whole Reporting menu.', '1'),
(5, 'Hosts and Services', 'Configuration: everyday objects', 'Hosts, services, their templates, groups and categories. Exporting the changes also needs an action access.', '1'),
(6, 'Users and Notifications', 'Configuration: users and escalations', 'For trusted users: contacts, their passwords and access groups, contact groups, time periods, escalations and dependencies.', '1'),
(7, 'Commands Management', 'Configuration: commands', 'For trusted users: commands and engine connectors, which the pollers run. The action access defines which types of commands.', '1'),
(8, 'Pollers Management', 'Configuration: pollers', 'For trusted users: pollers, engine and broker configuration, macros and agents. Editing pollers and exporting also need an action access.', '1'),
(9, 'Connectors Management', 'Configuration: connectors', 'Additional connector configurations.', '1'),
(10, 'SNMP Traps Management', 'Configuration: SNMP traps', 'For trusted users: traps, the commands they run, manufacturers, groups and MIBs. Generating them also needs an action access.', '1'),
(11, 'Knowledge Base', 'Configuration: knowledge base', 'Knowledge base of the hosts, the services and their templates.', '1'),
(12, 'Images Management', 'Administration: images', 'Image library only.', '1'),
(13, 'Audit Access', 'Administration: logs', 'Log of the configuration changes only.', '1'),
(14, 'Platform Parameters', 'Administration: parameters', 'For trusted users: parameters of the platform, LDAP included, without the image library. The vault also needs an administrator.', '1'),
(15, 'Access Rights Management', 'Administration: access rights', 'For trusted users: these pages let them grant any right, to themselves included.', '1'),
(16, 'Authentication and Sessions', 'Administration: sign-in', 'For trusted users: authentication methods, which decide who signs in, tokens and open sessions.', '1'),
(17, 'Platform Health', 'Administration: platform status', 'Statistics of the broker, the engine and the databases.', '1'),
(18, 'Extensions Management', 'Administration: extensions', 'For trusted users: installation, update and removal of the modules and widgets.', '1'),
(19, 'Configuration Read-Only', 'Configuration: read-only', 'Pages of the Configuration menu that can be opened read-only. The commands are not part of them.', '1'),
(20, 'Full Access', 'Every page', 'Every page of a new platform, access rights included. Pages of the modules installed later must be added manually.', '1');

-- The menus above a page are needed to reach it. Access right: 1 to read and write, 2 to only read, for the pages that tell them apart.
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 1, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (1, 103, 10301, 10302, 10303, 10304, 10305, 10306, 10307, 10308, 104, 10401, 5, 501, 50104);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 2, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (1, 103, 10301, 10302, 10303, 10304, 10305, 10306, 10307, 10308, 104, 10401, 10402, 10403);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 3, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (2, 200, 202, 20201, 20202, 20203, 20204, 20209, 20212, 203, 20301, 20302, 204, 20401, 2040101, 2040102, 20404, 20405, 20408, 210, 21001, 21002, 21003);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 4, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (3, 307, 30701, 30702, 30703, 30704);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 5, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 601, 60101, 60102, 60103, 60104, 602, 60201, 60202, 60203, 60204, 60206, 60209, 609, 60902);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 6, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 603, 60301, 60302, 60304, 60306, 604, 60401, 60407, 60408, 60409, 60410, 60411, 60413);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 7, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 608, 60806, 60808);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 8, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 609, 60901, 60902, 60903, 60904, 60905, 60909);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 9, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 620, 62002);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 10, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 617, 61701, 61702, 61703, 61704, 61705);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 11, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (6, 610, 61001, 61002, 61003, 61004);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 12, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 501, 50102);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 13, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 508);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 14, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 501, 50104, 50110, 50111, 50112, 50113, 50114, 50115, 50117, 50118, 50119, 50120, 50133, 50165);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 15, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 502, 50201, 50202, 50203, 50204, 50205, 50206);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 16, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 504, 509, 515);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 17, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 505, 50501, 50502, 50503);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 18, `topology_id`, 1 FROM `topology` WHERE `topology_page` IN (5, 507, 50709);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 19, `topology_id`, IF(`readonly` = '0', 2, 1) FROM `topology` WHERE `topology_page` IN (6, 601, 60101, 60102, 60103, 60104, 602, 60201, 60202, 60203, 60204, 60206, 60209, 603, 60301, 60302, 60304, 60306, 604, 60401, 60407, 60408, 60409, 60410, 60411, 609, 60903, 617, 61701, 61702, 61705);
INSERT INTO `acl_topology_relations` (`acl_topo_id`, `topology_topology_id`, `access_right`) SELECT 20, `topology_id`, 1 FROM `topology` WHERE `topology_page` IS NOT NULL;
