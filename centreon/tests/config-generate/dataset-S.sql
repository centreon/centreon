-- Dataset S of the configuration generation check (see README.md): 2,500 hosts x 10 services on poller 1, with every
-- object the generation links to a host or a service. Runs after the central poller configuration of the installer.
--
--   commands            90001 host check, 90002 service check with arguments, 90003 SNMP service check, 90004 notify
--   host templates      90001 cg-generic-host (check command, time periods, 5 attempts), 90002 cg-Servers-Linux -> 90001,
--                       90003 (-> 90002) and 90004 (-> 90001), 1 or 2 per host, 1 macro each (1 password)
--   hosts               ids 100001..102500, 2 macros each (1 password), parent chains of 10
--   host groups         1001..1050 leaf groups under 1051..1055, each host in 2 groups
--   host categories     2001..2020 categories + 2021..2023 severities, each host in 2 categories, 1 host in 5 with a
--                       severity
--   service templates   900001 cg-generic-service, 900011..900020 one per service type, 900021..900030 (3 levels)
--   services            1000001.., 10 per host, 1 macro on 5 of them, + 1900001..1900050 linked by host group
--   service groups      3001..3030, each host service in 1 group
--   service categories  4001..4020 categories + 4021..4023 severities, each service in 1 category, 1 in 10 with a
--                       severity
--   contacts            5001..5020 in contact groups 6001..6005, 1 contact + 1 group per host, on 1 service in 5
--   escalations         7001..7010, on 100 hosts and 100 services each
--   dependencies        8001..8100 host dependencies + 8101..8200 service dependencies
--
-- cg_seq and cg_tpl are real tables, dropped at the end: a temporary table cannot be read twice in one query.
SET SESSION foreign_key_checks = 0;
SET SESSION unique_checks = 0;

SET @hosts = 2500;
SET @poller = 1;
SET @tp = (SELECT tp_id FROM timeperiod ORDER BY tp_name = '24x7' DESC, tp_id LIMIT 1);

-- ---- Number tables (cross join of digits: portable to MySQL and MariaDB, no recursion limit) ----
CREATE TABLE cg_digit (d INT PRIMARY KEY);
INSERT INTO cg_digit VALUES (0), (1), (2), (3), (4), (5), (6), (7), (8), (9);
CREATE TABLE cg_seq (n INT PRIMARY KEY);
INSERT INTO cg_seq
SELECT 1 + a.d + 10 * b.d + 100 * c.d + 1000 * e.d + 10000 * f.d + 100000 * g.d
FROM cg_digit a, cg_digit b, cg_digit c, cg_digit e, cg_digit f, cg_digit g
WHERE 1 + a.d + 10 * b.d + 100 * c.d + 1000 * e.d + 10000 * f.d + 100000 * g.d <= @hosts;
DROP TABLE cg_digit;

CREATE TABLE cg_tpl (k INT PRIMARY KEY, label VARCHAR(64), command_id INT, args VARCHAR(255));
INSERT INTO cg_tpl VALUES
 (1, 'Ping', 90002, '!3!200,20%!400,50%'), (2, 'Disk-/', 90003, '!/!80!90'), (3, 'Disk-/var', 90003, '!/var!80!90'),
 (4, 'Disk-/usr', 90003, '!/usr!80!90'), (5, 'Disk-/home', 90003, '!/home!80!90'), (6, 'Disk-/opt', 90003, '!/opt!80!90'),
 (7, 'Load', 90003, '!load!4!6'), (8, 'Memory', 90003, '!memory!80!90'), (9, 'CPU', 90003, '!cpu!80!90'),
 (10, 'TCP-connections', 90003, '!tcp!500!1000');

-- ---- Commands ----
INSERT INTO command (command_id, command_name, command_line, command_type) VALUES
 (90001, 'cg-check-host-alive', '$USER1$/check_icmp -H $HOSTADDRESS$ -w 3000.0,80% -c 5000.0,100% -p 1', 2),
 (90002, 'cg-check-ping', '$USER1$/check_icmp -H $HOSTADDRESS$ -n $ARG1$ -w $ARG2$ -c $ARG3$', 2),
 (90003, 'cg-check-snmp', '$USER1$/check_snmp -H $HOSTADDRESS$ -m $ARG1$ -w $ARG2$ -c $ARG3$', 2),
 (90004, 'cg-notify', '/bin/true', 1);

-- ---- Host templates ----
INSERT INTO host (host_id, host_name, host_alias, command_command_id, timeperiod_tp_id, timeperiod_tp_id2,
                  host_max_check_attempts, host_active_checks_enabled, host_passive_checks_enabled,
                  host_notification_interval, host_notification_options, host_notifications_enabled,
                  host_snmp_community, host_snmp_version, host_register, host_activate)
VALUES (90001, 'cg-generic-host', 'cg-generic-host', 90001, @tp, @tp, 5, '1', '0', 0, 'd,r', '0',
        'public', '2c', '0', '1');
INSERT INTO host (host_id, host_name, host_alias, host_register, host_activate)
VALUES (90002, 'cg-Servers-Linux', 'cg Linux servers', '0', '1');
INSERT INTO extended_host_information (host_host_id) VALUES (90001), (90002);
INSERT INTO host_template_relation (host_host_id, host_tpl_id, `order`) VALUES (90002, 90001, 1);

-- ---- Service templates ----
INSERT INTO service (service_id, service_description, service_alias, command_command_id, timeperiod_tp_id,
                     timeperiod_tp_id2, service_max_check_attempts, service_normal_check_interval,
                     service_retry_check_interval, service_active_checks_enabled, service_passive_checks_enabled,
                     service_notification_interval, service_notification_options, service_notifications_enabled,
                     service_register, service_activate)
VALUES (900001, 'cg-generic-service', 'cg-generic-service', 90002, @tp, @tp, 3, 5, 1, '1', '0',
        0, 'w,u,c,r', '0', '0', '1');
INSERT INTO service (service_id, service_description, service_alias, service_template_model_stm_id,
                     command_command_id, command_command_id_arg, service_inherit_contacts_from_host,
                     service_use_only_contacts_from_host, service_register, service_activate)
SELECT 900010 + k, CONCAT('cg-', label), label, 900001, command_id, args, '1', '0', '0', '1' FROM cg_tpl;
INSERT INTO extended_service_information (service_service_id) VALUES (900001);
INSERT INTO extended_service_information (service_service_id) SELECT 900010 + k FROM cg_tpl;

-- ---- Host templates 90003 (-> 90002 -> 90001) and 90004 (-> 90001) ----
INSERT INTO host (host_id, host_name, host_alias, host_snmp_version, host_register, host_activate)
VALUES (90003, 'cg-htpl-1', 'cg host template 1', '2c', '0', '1'),
       (90004, 'cg-htpl-2', 'cg host template 2', NULL, '0', '1');
INSERT INTO extended_host_information (host_host_id) VALUES (90003), (90004);
INSERT INTO host_template_relation (host_host_id, host_tpl_id, `order`) VALUES (90003, 90002, 1), (90004, 90001, 1);
INSERT INTO on_demand_macro_host (host_macro_name, host_macro_value, is_password, host_host_id, macro_order)
VALUES ('$_HOSTSNMPVERSION$', '2c', 0, 90003, 0), ('$_HOSTTPLSECRET$', 'tpl-secret', 1, 90004, 0);

-- ---- Hosts ----
INSERT INTO host (host_id, host_name, host_alias, host_address, host_active_checks_enabled,
                  host_passive_checks_enabled, host_check_freshness, host_event_handler_enabled,
                  host_flap_detection_enabled, host_notifications_enabled, host_register, host_activate)
SELECT 100000 + n, CONCAT('cg-host-', LPAD(n, 6, '0')), CONCAT('cg host ', n),
       CONCAT('10.', n DIV 65536, '.', (n DIV 256) MOD 256, '.', n MOD 256), '2', '2', '2', '2', '2', '2', '1', '1'
FROM cg_seq;
INSERT INTO extended_host_information (host_host_id) SELECT 100000 + n FROM cg_seq;
INSERT INTO ns_host_relation (nagios_server_id, host_host_id) SELECT @poller, 100000 + n FROM cg_seq;
INSERT INTO host_template_relation (host_host_id, host_tpl_id, `order`) SELECT 100000 + n, 90003, 1 FROM cg_seq;
INSERT INTO host_template_relation (host_host_id, host_tpl_id, `order`)
SELECT 100000 + n, 90004, 2 FROM cg_seq WHERE n MOD 3 = 0;
INSERT INTO on_demand_macro_host (host_macro_name, host_macro_value, is_password, host_host_id, macro_order)
SELECT '$_HOSTSNMPCOMMUNITY$', CONCAT('community-', n), 0, 100000 + n, 0 FROM cg_seq
UNION ALL
SELECT '$_HOSTPASSWORD$', CONCAT('secret-', n), 1, 100000 + n, 1 FROM cg_seq;
-- Parent chains of 10 hosts. In the first half, each parent has a lower ID than its child; in the second half, a
-- higher one, so that both orders of generation are covered.
INSERT INTO host_hostparent_relation (host_parent_hp_id, host_host_id)
SELECT 100000 + n - 1, 100000 + n FROM cg_seq WHERE n <= @hosts DIV 2 AND n MOD 10 <> 1
UNION ALL
SELECT 100000 + n + 1, 100000 + n FROM cg_seq WHERE n > @hosts DIV 2 AND n MOD 10 <> 0;

-- ---- Host groups: 50 leaves (1001..1050) under 5 parents (1051..1055), 2 groups per host ----
INSERT INTO hostgroup (hg_id, hg_name, hg_alias, hg_activate)
SELECT 1000 + n, CONCAT('cg-hg-', n), CONCAT('cg host group ', n), '1' FROM cg_seq WHERE n <= 55;
INSERT INTO hostgroup_hg_relation (hg_parent_id, hg_child_id)
SELECT 1051 + ((n - 1) MOD 5), 1000 + n FROM cg_seq WHERE n <= 50;
INSERT INTO hostgroup_relation (hostgroup_hg_id, host_host_id)
SELECT 1001 + (n MOD 50), 100000 + n FROM cg_seq
UNION ALL
SELECT 1001 + ((n + 25) MOD 50), 100000 + n FROM cg_seq;

-- ---- Host categories 2001..2020 and severities 2021..2023 ----
INSERT INTO hostcategories (hc_id, hc_name, hc_alias, level, icon_id, hc_activate)
SELECT 2000 + n, CONCAT('cg-hc-', n), CONCAT('cg host category ', n), NULL, NULL, '1' FROM cg_seq WHERE n <= 20
UNION ALL
SELECT 2020 + n, CONCAT('cg-hsev-', n), CONCAT('cg host severity ', n), n, NULL, '1' FROM cg_seq WHERE n <= 3;
INSERT INTO hostcategories_relation (hostcategories_hc_id, host_host_id)
SELECT 2001 + (n MOD 20), 100000 + n FROM cg_seq
UNION ALL
SELECT 2001 + ((n + 10) MOD 20), 100000 + n FROM cg_seq
UNION ALL
SELECT 2021 + (n MOD 3), 100000 + n FROM cg_seq WHERE n MOD 5 = 0;

-- ---- Service templates 900021..900030, each inheriting from the template of its type ----
INSERT INTO service (service_id, service_description, service_alias, service_template_model_stm_id,
                     service_register, service_activate)
SELECT 900020 + k, CONCAT('cg-stpl-', label), label, 900010 + k, '0', '1' FROM cg_tpl;
INSERT INTO extended_service_information (service_service_id) SELECT 900020 + k FROM cg_tpl;
INSERT INTO on_demand_macro_service (svc_macro_name, svc_macro_value, is_password, svc_svc_id, macro_order)
SELECT '$_SERVICECRITICAL$', '90', 0, 900020 + k, 0 FROM cg_tpl;

-- ---- Services: 10 per host (1000001..) + 50 services by host group (1900001..1900050) ----
INSERT INTO service (service_id, service_description, service_template_model_stm_id,
                     service_active_checks_enabled, service_passive_checks_enabled, service_check_freshness,
                     service_event_handler_enabled, service_flap_detection_enabled, service_notifications_enabled,
                     service_inherit_contacts_from_host, service_use_only_contacts_from_host,
                     service_register, service_activate)
SELECT 1000000 + (s.n - 1) * 10 + t.k, t.label, 900020 + t.k, '2', '2', '2', '2', '2', '2', '1', '0', '1', '1'
FROM cg_seq s JOIN cg_tpl t
UNION ALL
SELECT 1900000 + n, CONCAT('HG-Check-', n), 900021, '2', '2', '2', '2', '2', '2', '1', '0', '1', '1'
FROM cg_seq WHERE n <= 50;
INSERT INTO extended_service_information (service_service_id)
SELECT 1000000 + (s.n - 1) * 10 + t.k FROM cg_seq s JOIN cg_tpl t
UNION ALL
SELECT 1900000 + n FROM cg_seq WHERE n <= 50;
INSERT INTO host_service_relation (host_host_id, service_service_id)
SELECT 100000 + s.n, 1000000 + (s.n - 1) * 10 + t.k FROM cg_seq s JOIN cg_tpl t;
INSERT INTO host_service_relation (hostgroup_hg_id, service_service_id)
SELECT 1000 + n, 1900000 + n FROM cg_seq WHERE n <= 50;
INSERT INTO on_demand_macro_service (svc_macro_name, svc_macro_value, is_password, svc_svc_id, macro_order)
SELECT '$_SERVICEWARNING$', '80', 0, 1000000 + (s.n - 1) * 10 + t.k, 0
FROM cg_seq s JOIN cg_tpl t WHERE t.k BETWEEN 2 AND 6;

-- ---- Service groups 3001..3030, each host service in 1 group ----
INSERT INTO servicegroup (sg_id, sg_name, sg_alias, sg_activate)
SELECT 3000 + n, CONCAT('cg-sg-', n), CONCAT('cg service group ', n), '1' FROM cg_seq WHERE n <= 30;
INSERT INTO servicegroup_relation (host_host_id, service_service_id, servicegroup_sg_id)
SELECT 100000 + s.n, 1000000 + (s.n - 1) * 10 + t.k, 3001 + ((s.n * 10 + t.k) MOD 30)
FROM cg_seq s JOIN cg_tpl t;

-- ---- Service categories 4001..4020 and severities 4021..4023 ----
INSERT INTO service_categories (sc_id, sc_name, sc_description, level, icon_id, sc_activate)
SELECT 4000 + n, CONCAT('cg-sc-', n), CONCAT('cg service category ', n), NULL, NULL, '1'
FROM cg_seq WHERE n <= 20
UNION ALL
SELECT 4020 + n, CONCAT('cg-ssev-', n), CONCAT('cg service severity ', n), n, NULL, '1'
FROM cg_seq WHERE n <= 3;
INSERT INTO service_categories_relation (service_service_id, sc_id)
SELECT 1000000 + (s.n - 1) * 10 + t.k, 4001 + ((s.n + t.k) MOD 20) FROM cg_seq s JOIN cg_tpl t
UNION ALL
SELECT 1000000 + (s.n - 1) * 10 + t.k, 4021 + (s.n MOD 3) FROM cg_seq s JOIN cg_tpl t WHERE t.k = 1;
-- Categories on the service templates too (inherited)
INSERT INTO service_categories_relation (service_service_id, sc_id) SELECT 900020 + k, 4001 + k FROM cg_tpl;

-- ---- Contacts 5001..5020 in contact groups 6001..6005 ----
INSERT INTO contact (contact_id, contact_name, contact_alias, contact_email, timeperiod_tp_id, timeperiod_tp_id2,
                     contact_host_notification_options, contact_service_notification_options, contact_lang,
                     contact_type_msg, contact_auth_type, contact_admin, contact_oreon, contact_activate,
                     contact_enable_notifications, contact_register)
SELECT 5000 + n, CONCAT('cg-contact-', n), CONCAT('cg-contact-', n), CONCAT('cg-contact-', n, '@localhost'),
       @tp, @tp, 'd,u,r', 'w,u,c,r', 'en_US.UTF-8', 'txt', 'local', '0', '0', '1', '1', 1
FROM cg_seq WHERE n <= 20;
INSERT INTO contact_hostcommands_relation (contact_contact_id, command_command_id)
SELECT 5000 + n, 90004 FROM cg_seq WHERE n <= 20;
INSERT INTO contact_servicecommands_relation (contact_contact_id, command_command_id)
SELECT 5000 + n, 90004 FROM cg_seq WHERE n <= 20;
INSERT INTO contactgroup (cg_id, cg_name, cg_alias, cg_activate, cg_type)
SELECT 6000 + n, CONCAT('cg-cg-', n), CONCAT('cg contact group ', n), '1', 'local' FROM cg_seq WHERE n <= 5;
INSERT INTO contactgroup_contact_relation (contact_contact_id, contactgroup_cg_id)
SELECT 5000 + n, 6001 + ((n - 1) MOD 5) FROM cg_seq WHERE n <= 20;
INSERT INTO contact_host_relation (host_host_id, contact_id) SELECT 100000 + n, 5001 + (n MOD 20) FROM cg_seq;
INSERT INTO contactgroup_host_relation (host_host_id, contactgroup_cg_id)
SELECT 100000 + n, 6001 + (n MOD 5) FROM cg_seq;
INSERT INTO contact_service_relation (service_service_id, contact_id)
SELECT 1000000 + (s.n - 1) * 10 + t.k, 5001 + (s.n MOD 20) FROM cg_seq s JOIN cg_tpl t WHERE t.k IN (1, 6);
INSERT INTO contactgroup_service_relation (contactgroup_cg_id, service_service_id)
SELECT 6001 + (s.n MOD 5), 1000000 + (s.n - 1) * 10 + t.k FROM cg_seq s JOIN cg_tpl t WHERE t.k IN (1, 6);

-- ---- Escalations 7001..7010 on 100 hosts and 100 services each ----
INSERT INTO escalation (esc_id, esc_name, esc_alias, first_notification, last_notification, notification_interval,
                        escalation_period, escalation_options1, escalation_options2)
SELECT 7000 + n, CONCAT('cg-esc-', n), CONCAT('cg escalation ', n), 2, 5, 10, @tp, 'd,u,r', 'w,u,c,r'
FROM cg_seq WHERE n <= 10;
INSERT INTO escalation_contactgroup_relation (escalation_esc_id, contactgroup_cg_id)
SELECT 7000 + n, 6001 + ((n - 1) MOD 5) FROM cg_seq WHERE n <= 10;
INSERT INTO escalation_host_relation (escalation_esc_id, host_host_id)
SELECT 7001 + ((n - 1) DIV 100), 100000 + n FROM cg_seq WHERE n <= 1000;
INSERT INTO escalation_service_relation (escalation_esc_id, service_service_id, host_host_id)
SELECT 7001 + ((n - 1) DIV 100), 1000000 + (n - 1) * 10 + 1, 100000 + n FROM cg_seq WHERE n <= 1000;

-- ---- Dependencies: 100 host dependencies (8001..8100) and 100 service dependencies (8101..8200) ----
INSERT INTO dependency (dep_id, dep_name, dep_description, inherits_parent, execution_failure_criteria,
                        notification_failure_criteria)
SELECT 8000 + n, CONCAT('cg-dep-', n), CONCAT('cg dependency ', n), '0', 'n', IF(n <= 100, 'd,u', 'w,c')
FROM cg_seq WHERE n <= 200;
INSERT INTO dependency_hostParent_relation (dependency_dep_id, host_host_id)
SELECT 8000 + n, 100000 + n FROM cg_seq WHERE n <= 100;
INSERT INTO dependency_hostChild_relation (dependency_dep_id, host_host_id)
SELECT 8000 + n, 100100 + n FROM cg_seq WHERE n <= 100;
INSERT INTO dependency_serviceParent_relation (dependency_dep_id, service_service_id, host_host_id)
SELECT 8100 + n, 1000000 + (n - 1) * 10 + 1, 100000 + n FROM cg_seq WHERE n <= 100;
INSERT INTO dependency_serviceChild_relation (dependency_dep_id, service_service_id, host_host_id)
SELECT 8100 + n, 1000000 + (n - 1) * 10 + 7, 100000 + n FROM cg_seq WHERE n <= 100;

DROP TABLE cg_seq, cg_tpl;
